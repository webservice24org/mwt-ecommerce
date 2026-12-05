<?php

declare(strict_types=1);

namespace Tests\Feature\PageBuilder;

use App\Domain\PageBuilder\Actions\CreatePageSectionAction;
use App\Domain\PageBuilder\Actions\DeletePageAction;
use App\Domain\PageBuilder\Actions\DeletePageSectionAction;
use App\Domain\PageBuilder\Actions\DuplicatePageSectionAction;
use App\Domain\PageBuilder\Actions\UpdatePageAction;
use App\Domain\PageBuilder\Actions\UpdatePageSectionAction;
use App\Domain\PageBuilder\Data\CreatePageSectionData;
use App\Domain\PageBuilder\Data\SectionLayoutData;
use App\Domain\PageBuilder\Data\UpdatePageData;
use App\Domain\PageBuilder\Data\UpdatePageSectionData;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Models\Page;
use App\Models\PageSection;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PromotionalBannerDerivativeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'promotional_banner_derivatives';

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a4c-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.banner_upload_enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function lifecycle(): PromotionalBannerDerivativeLifecycle
    {
        return app(PromotionalBannerDerivativeLifecycle::class);
    }

    private function page(): Page
    {
        return Page::factory()->create(['content_mode' => PageContentMode::Builder])->refresh();
    }

    private function original(Page $page, string $fixture = 'alpha.png', string $name = 'original'): string
    {
        $path = 'page-builder/pages/'.$page->id.'/images/'.$name.'.'.pathinfo($fixture, PATHINFO_EXTENSION);
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/'.$fixture);
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    /** @return array<string, mixed> */
    private function bannerConfig(?string $url): array
    {
        return ['heading' => 'Sale', 'description' => '', 'image' => $url, 'cta_label' => null, 'cta_url' => null, 'alignment' => 'center'];
    }

    private function create(Page $page, ?string $url, string $template = 'image_banner'): PageSection
    {
        return app(CreatePageSectionAction::class)->execute($page, new CreatePageSectionData(SectionType::PromotionalBanner, $template, $this->bannerConfig($url), SectionLayoutData::default()));
    }

    private function update(PageSection $section, ?string $url, string $template = 'image_banner', bool $enabled = true): PageSection
    {
        return app(UpdatePageSectionAction::class)->execute($section, new UpdatePageSectionData(SectionType::PromotionalBanner, $template, $this->bannerConfig($url), SectionLayoutData::default(), $enabled));
    }

    public function test_private_generation_and_repeat_safety_for_both_image_templates(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        $page = $this->page();
        $path = $this->original($page);
        $original = Storage::disk('public')->get($path);
        foreach (['image_banner', 'split_banner'] as $template) {
            $section = $this->create($page, '/storage/'.$path, $template);
            $statuses = $this->lifecycle()->refresh($page->id, $section->id);
            self::assertSame('ready', $statuses['card']);
            self::assertSame(['card', 'detail', 'hero'], array_keys($statuses));
            $row = DB::table(self::TABLE)->where('page_section_id', $section->id)->where('profile', 'card')->first();
            self::assertNotNull($row);
            self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
            Storage::disk('public')->assertMissing($row->derivative_path);
            self::assertSame($statuses, $this->lifecycle()->refresh($page->id, $section->id));
            $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $section->id, 'profile' => 'card', 'derivative_path' => $row->derivative_path]);
        }
        $this->assertDatabaseCount(self::TABLE, 6);
        self::assertSame($original, Storage::disk('public')->get($path));
    }

    public function test_wrong_owner_remote_url_and_text_only_banner_are_excluded(): void
    {
        $page = $this->page();
        $other = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, '/storage/'.$path);
        $this->lifecycle()->refresh($page->id, $section->id);
        self::assertSame(['source' => 'owner_unavailable'], $this->lifecycle()->refresh($other->id, $section->id));
        $this->assertDatabaseCount(self::TABLE, 3);
        foreach (['/storage/'.$this->original($other), 'https://example.com/photo.png', '/storage/'.$path.'?x=1', null] as $url) {
            $section = $this->update($section, $url);
            self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($page->id, $section->id));
            $this->assertDatabaseCount(self::TABLE, 0);
        }
        $text = $this->create($page, '/storage/'.$path, 'content_banner');
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($page->id, $text->id));
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_replacement_disable_and_missing_source_revoke_metadata(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, '/storage/'.$path);
        self::assertSame(array_fill_keys(['card', 'detail', 'hero'], 'animation_or_orientation'), $this->lifecycle()->refresh($page->id, $section->id));
        $section = $this->update($section, '/storage/'.$path);
        $this->assertDatabaseCount(self::TABLE, 3);
        $new = $this->original($page, 'alpha.png', 'new');
        $section = $this->update($section, '/storage/'.$new);
        $this->assertDatabaseCount(self::TABLE, 0);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $section->id, 'source_path' => $new]);
        $section = $this->update($section, '/storage/'.$new, enabled: false);
        $this->assertDatabaseCount(self::TABLE, 0);
        $section = $this->update($section, '/storage/'.$new);
        $this->lifecycle()->refresh($page->id, $section->id);
        Storage::disk('public')->delete($new);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($page->id, $section->id));
        $this->assertDatabaseCount(self::TABLE, 0);
        Storage::disk('public')->assertExists($path);
    }

    public function test_opt_in_creation_duplication_and_cascade_deletion(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $first = $this->create($page, '/storage/'.$path);
        $this->assertDatabaseCount(self::TABLE, 0);
        config(['image-derivatives.banner_upload_enabled' => true]);
        $first = $this->update($first, '/storage/'.$path);
        $this->assertDatabaseCount(self::TABLE, 3);
        $created = $this->create($page, '/storage/'.$path, 'split_banner');
        $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $created->id, 'source_path' => $path]);
        app(DeletePageSectionAction::class)->execute($created);
        $copy = app(DuplicatePageSectionAction::class)->execute($page, $first);
        $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $copy->id, 'source_path' => $path]);
        $this->assertDatabaseCount(self::TABLE, 6);
        app(DeletePageSectionAction::class)->execute($first);
        $this->assertDatabaseCount(self::TABLE, 3);
        Storage::disk('public')->assertExists($path);
        app(DeletePageAction::class)->execute($page);
        $this->assertDatabaseCount(self::TABLE, 0);
        Storage::disk('public')->assertExists($path);
    }

    public function test_switch_to_classic_revokes_and_requires_reconciliation_on_return(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, '/storage/'.$path);
        $this->lifecycle()->refresh($page->id, $section->id);
        app(UpdatePageAction::class)->execute($page, new UpdatePageData($page->type, $page->layout, $page->show_breadcrumbs, $page->title, $page->slug, $page->status, PageContentMode::Classic, null, null, null, $page->published_at));
        $this->assertDatabaseCount(self::TABLE, 0);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($page->id, $section->id));
        $page->refresh()->update(['content_mode' => PageContentMode::Builder]);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 3);
    }

    public function test_outer_rollback_preserves_old_registry_and_drops_generation_callback(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, '/storage/'.$path);
        $this->lifecycle()->refresh($page->id, $section->id);
        $new = $this->original($page, 'alpha.png');
        config(['image-derivatives.banner_upload_enabled' => true]);
        DB::beginTransaction();
        try {
            $this->update($section, '/storage/'.$new);
            $this->assertDatabaseCount(self::TABLE, 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount(self::TABLE, 3);
        $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $section->id, 'source_path' => $path]);
        self::assertSame('/storage/'.$path, $section->refresh()->config['image']);
        self::assertDirectoryDoesNotExist(storage_path('app/private/mwt-image-derivatives-v1'));
    }

    public function test_template_and_section_type_switch_revoke_metadata(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, '/storage/'.$path);
        $this->lifecycle()->refresh($page->id, $section->id);
        $section = $this->update($section, '/storage/'.$path, 'content_banner');
        $this->assertDatabaseCount(self::TABLE, 0);
        $section = $this->update($section, '/storage/'.$path, 'split_banner');
        $this->lifecycle()->refresh($page->id, $section->id);
        app(UpdatePageSectionAction::class)->execute($section, new UpdatePageSectionData(SectionType::Content, 'text', ['heading' => 'Content', 'body' => 'Body', 'image' => null, 'image_alt' => null, 'alignment' => 'left'], SectionLayoutData::default(), true));
        $this->assertDatabaseCount(self::TABLE, 0);
        Storage::disk('public')->assertExists($path);
    }

    public function test_same_path_content_change_is_reconciled(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, '/storage/'.$path);
        $this->lifecycle()->refresh($page->id, $section->id);
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/photo.jpg');
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 3);
        $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $section->id, 'source_sha256' => hash('sha256', $bytes)]);
    }
}
