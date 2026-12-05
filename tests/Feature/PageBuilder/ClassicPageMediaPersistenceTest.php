<?php

declare(strict_types=1);

namespace Tests\Feature\PageBuilder;

use App\Domain\PageBuilder\Actions\CreatePageAction;
use App\Domain\PageBuilder\Actions\UpdatePageAction;
use App\Domain\PageBuilder\Data\CreatePageData;
use App\Domain\PageBuilder\Data\UpdatePageData;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\PageLayout;
use App\Domain\PageBuilder\Enums\PageStatus;
use App\Domain\PageBuilder\Enums\PageType;
use App\Models\Admin;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use MicroWeb\TiptapEditor\Support\TemporaryMediaOwner;
use RuntimeException;
use Tests\TestCase;

final class ClassicPageMediaPersistenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'tiptap-editor.image_upload.enabled' => false,
            'tiptap-editor.image_upload.disk' => 'public',
            'tiptap-editor.image_upload.temporary_directory' => 'editor/tmp',
            'tiptap-editor.image_upload.permanent_directory' => 'editor/images',
        ]);
        Storage::fake('public');
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_create_copies_uploaded_image_and_rewrites_both_references(): void
    {
        $temporary = $this->upload();
        $page = $this->createPage($this->image($temporary));
        $permanent = $this->destination($page, $temporary);
        $this->assertStored($page, $temporary, $permanent);
    }

    public function test_update_preserves_existing_media_and_adds_new_image(): void
    {
        $first = $this->upload();
        $page = $this->createPage($this->image($first));
        $second = $this->upload();
        $previous = $page->content;
        $page = $this->updatePage($page, $previous.$this->image($second));
        $this->assertStored($page, $first, $this->destination($page, $first));
        $this->assertStored($page, $second, $this->destination($page, $second));
    }

    public function test_duplicate_references_copy_only_once(): void
    {
        $temporary = $this->upload();
        $page = $this->createPage($this->image($temporary).$this->image($temporary));
        $permanent = $this->destination($page, $temporary);
        $this->assertStored($page, $temporary, $permanent);
        $this->assertSame([$permanent], Storage::disk('public')->allFiles(dirname($permanent)));
        $this->assertSame(2, substr_count((string) $page->content, 'data-mw-path="'.$permanent.'"'));
    }

    public function test_another_admin_temporary_image_is_rejected(): void
    {
        $temporary = $this->upload();
        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->assertRejectedCreate($this->image($temporary));
        Storage::disk('public')->assertExists($temporary);
    }

    public function test_product_temporary_image_is_rejected(): void
    {
        $temporary = TemporaryMediaOwner::directory('admin').'/'.Str::uuid()->toString().'.jpg';
        Storage::disk('public')->put($temporary, 'product fixture');
        $this->assertRejectedCreate($this->image($temporary));
        Storage::disk('public')->assertExists($temporary);
    }

    public function test_mismatched_source_is_rejected(): void
    {
        $temporary = $this->upload();
        $this->assertRejectedCreate($this->image($temporary, '/storage/other.jpg'));
        Storage::disk('public')->assertExists($temporary);
    }

    public function test_missing_temporary_image_is_rejected(): void
    {
        $temporary = $this->upload();
        Storage::disk('public')->delete($temporary);
        $this->assertRejectedCreate($this->image($temporary));
    }

    public function test_unmarked_temporary_image_is_rejected(): void
    {
        $temporary = $this->upload();
        $this->assertRejectedCreate('<img src="/storage/'.$temporary.'" alt="image">');
        Storage::disk('public')->assertExists($temporary);
    }

    public function test_cross_page_permanent_reference_is_rejected(): void
    {
        $temporary = $this->upload();
        $page = $this->createPage($this->image($temporary));
        $permanent = $this->destination($page, $temporary);
        $this->assertRejectedCreate($this->image($permanent));
        Storage::disk('public')->assertExists($permanent);
    }

    public function test_outer_transaction_rollback_preserves_upload_and_retry_succeeds(): void
    {
        $page = $this->createPage('<p>Original</p>');
        $temporary = $this->upload();
        $permanent = $this->destination($page, $temporary);
        try {
            DB::transaction(function () use ($page, $temporary): void {
                $this->updatePage($page, $this->image($temporary));
                throw new RuntimeException('Forced outer rollback');
            });
            $this->fail('Rollback was not triggered');
        } catch (RuntimeException $exception) {
            $this->assertSame('Forced outer rollback', $exception->getMessage());
        }
        $this->assertSame('<p>Original</p>', $page->refresh()->content);
        Storage::disk('public')->assertExists([$temporary, $permanent]);
        $page = $this->updatePage($page, $this->image($temporary));
        $this->assertStored($page, $temporary, $permanent);
        $this->assertSame([$permanent], Storage::disk('public')->allFiles(dirname($permanent)));
    }

    public function test_collision_does_not_overwrite_existing_file(): void
    {
        $page = $this->createPage('<p>Original</p>');
        $temporary = $this->upload();
        $permanent = $this->destination($page, $temporary);
        Storage::disk('public')->put($permanent, 'collision fixture');
        try {
            $this->updatePage($page, $this->image($temporary));
            $this->fail('Collision was accepted');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('content', $exception->errors());
        }
        $this->assertSame('collision fixture', Storage::disk('public')->get($permanent));
        $this->assertSame('<p>Original</p>', $page->refresh()->content);
        Storage::disk('public')->assertExists($temporary);
    }

    public function test_removing_image_does_not_delete_permanent_file(): void
    {
        $temporary = $this->upload();
        $page = $this->createPage($this->image($temporary));
        $permanent = $this->destination($page, $temporary);
        $page = $this->updatePage($page, '<p>Removed</p>');
        $this->assertSame('<p>Removed</p>', $page->content);
        Storage::disk('public')->assertExists([$temporary, $permanent]);
    }

    private function upload(): string
    {
        $response = $this->postJson(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->image('classic.jpg', 120, 80),
        ])->assertOk();
        $path = $response->json('path');
        $this->assertIsString($path);

        return $path;
    }

    private function image(string $path, ?string $url = null): string
    {
        return '<figure data-mw-image="true" data-mw-path="'.$path.'"><img src="'.($url ?? '/storage/'.$path).'" alt="Classic image"></figure>';
    }

    private function destination(Page $page, string $path): string
    {
        return 'page-builder/pages/'.$page->id.'/classic-media/'.basename($path);
    }

    private function assertStored(Page $page, string $temporary, string $permanent): void
    {
        $html = (string) $page->refresh()->content;
        $this->assertStringContainsString('src="/storage/'.$permanent.'"', $html);
        $this->assertStringContainsString('data-mw-path="'.$permanent.'"', $html);
        $this->assertStringNotContainsString($temporary, $html);
        Storage::disk('public')->assertExists([$temporary, $permanent]);
        $this->assertSame(Storage::disk('public')->get($temporary), Storage::disk('public')->get($permanent));
    }

    private function assertRejectedCreate(string $html): void
    {
        $count = Page::query()->count();
        $files = Storage::disk('public')->allFiles('page-builder/pages');
        try {
            $this->createPage($html);
            $this->fail('Invalid image was accepted');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('content', $exception->errors());
        }
        $this->assertSame($count, Page::query()->count());
        $this->assertSame($files, Storage::disk('public')->allFiles('page-builder/pages'));
    }

    private function createPage(string $html): Page
    {
        return app(CreatePageAction::class)->execute(new CreatePageData(
            type: PageType::Standard,
            layout: PageLayout::FullWidth,
            showBreadcrumbs: true,
            title: 'Classic media',
            slug: null,
            status: PageStatus::Draft,
            contentMode: PageContentMode::Classic,
            content: $html,
            metaTitle: null,
            metaDescription: null,
            publishedAt: null,
        ));
    }

    private function updatePage(Page $page, string $html): Page
    {
        return app(UpdatePageAction::class)->execute($page, new UpdatePageData(
            type: PageType::Standard,
            layout: null,
            showBreadcrumbs: true,
            title: $page->title,
            slug: $page->slug,
            status: PageStatus::Draft,
            contentMode: PageContentMode::Classic,
            content: $html,
            metaTitle: null,
            metaDescription: null,
            publishedAt: null,
        ));
    }
}
