<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Auth\Admin\Enums\AdminRole;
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
use App\Models\Product;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EditorImageDerivativeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a5c-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config([
            'tiptap-editor.image_upload.enabled' => false,
            'tiptap-editor.image_upload.disk' => 'public',
            'tiptap-editor.image_upload.temporary_directory' => 'editor/tmp',
            'tiptap-editor.image_upload.permanent_directory' => 'editor/images',
            'image-derivatives.classic_page_upload_enabled' => false,
            'image-derivatives.product_description_upload_enabled' => false,
        ]);
        $this->actingAs(Admin::factory()->create(['role' => AdminRole::Admin]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function lifecycle(): EditorImageDerivativeLifecycle
    {
        return app(EditorImageDerivativeLifecycle::class);
    }

    private function figure(string $path, ?string $url = null): string
    {
        return '<figure data-mw-image="true" data-mw-path="'.$path.'"><img src="'.($url ?? '/storage/'.$path).'" alt="Owned"><figcaption>Caption</figcaption></figure>';
    }

    private function original(EditorImageOwner $owner, int $id): string
    {
        $prefix = $owner === EditorImageOwner::ClassicPage ? 'page-builder/pages/'.$id.'/classic-media/classic-page-' : 'editor/images/products/'.$id.'/description/';
        $path = $prefix.Str::uuid()->toString().'.png';
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    public function test_independent_registries_private_integrity_and_unchanged_html(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        $page = Page::factory()->create(['content_mode' => PageContentMode::Classic]);
        $product = Product::factory()->create();
        foreach ([[EditorImageOwner::ClassicPage, $page, 'content'], [EditorImageOwner::ProductDescription, $product, 'description']] as [$owner, $model, $column]) {
            $path = $this->original($owner, $model->id);
            $html = $this->figure($path).$this->figure($path);
            $model->update([$column => $html]);
            $bytes = Storage::disk('public')->get($path);
            $result = $this->lifecycle()->refresh($owner, $model->id);
            self::assertSame('ready', $result[$path]['card']);
            $this->assertDatabaseCount($owner->table(), 2);
            $row = DB::table($owner->table())->where('profile', 'card')->first();
            self::assertNotNull($row);
            self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
            Storage::disk('public')->assertMissing($row->derivative_path);
            self::assertSame($result, $this->lifecycle()->refresh($owner, $model->id));
            self::assertSame($html, $model->refresh()->getAttribute($column));
            self::assertSame($bytes, Storage::disk('public')->get($path));
            $this->assertDatabaseCount($owner->table(), 2);
            $model->delete();
            $this->assertDatabaseCount($owner->table(), 0);
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_wrong_owner_unmanaged_mismatched_and_temporary_images_are_excluded(): void
    {
        $page = Page::factory()->create(['content_mode' => PageContentMode::Classic]);
        $other = Page::factory()->create(['content_mode' => PageContentMode::Classic]);
        $own = $this->original(EditorImageOwner::ClassicPage, $page->id);
        $foreign = $this->original(EditorImageOwner::ClassicPage, $other->id);
        $page->update(['content' => $this->figure($foreign).$this->figure($own, 'https://example.com/a.png').'<img src="/storage/'.$own.'">'.$this->figure('editor/tmp/a.png')]);
        self::assertSame(['owner' => ['status' => 'source_unavailable']], $this->lifecycle()->refresh(EditorImageOwner::ClassicPage, $page->id));
        $this->assertDatabaseCount(EditorImageOwner::ClassicPage->table(), 0);
    }

    public function test_missing_and_changed_sources_are_reconciled(): void
    {
        $product = Product::factory()->create();
        $owner = EditorImageOwner::ProductDescription;
        $path = $this->original($owner, $product->id);
        $product->update(['description' => $this->figure($path)]);
        $this->lifecycle()->refresh($owner, $product->id);
        Storage::disk('public')->put($path, 'not an image');
        $result = $this->lifecycle()->refresh($owner, $product->id);
        self::assertSame('unsupported_or_invalid', $result[$path]['card']);
        $this->assertDatabaseHas($owner->table(), ['source_sha256' => hash('sha256', 'not an image'), 'derivative_path' => null]);
        Storage::disk('public')->delete($path);
        $this->lifecycle()->refresh($owner, $product->id);
        $this->assertDatabaseCount($owner->table(), 0);
    }

    public function test_classic_save_finalizes_before_generation_and_mode_switch_revokes(): void
    {
        $owner = EditorImageOwner::ClassicPage;
        config(['image-derivatives.classic_page_upload_enabled' => true]);
        $response = $this->postJson(route('admin.pages.classic-media.store'), ['image' => UploadedFile::fake()->image('classic.jpg', 120, 80)])->assertOk();
        $temporary = $response->json('path');
        self::assertIsString($temporary);
        $this->assertDatabaseCount($owner->table(), 0);
        $page = app(CreatePageAction::class)->execute(new CreatePageData(PageType::Standard, PageLayout::FullWidth, true, 'Editor image lifecycle', null, PageStatus::Draft, PageContentMode::Classic, $this->figure($temporary), null, null, null));
        $permanent = 'page-builder/pages/'.$page->id.'/classic-media/'.basename($temporary);
        $this->assertDatabaseHas($owner->table(), ['page_id' => $page->id, 'source_path' => $permanent]);
        $this->assertDatabaseCount($owner->table(), 2);
        self::assertStringContainsString('/storage/'.$permanent, (string) $page->content);
        app(UpdatePageAction::class)->execute($page, new UpdatePageData($page->type, $page->layout, true, $page->title, $page->slug, $page->status, PageContentMode::Builder, $page->content, null, null, null));
        $this->assertDatabaseCount($owner->table(), 0);
        Storage::disk('public')->assertExists([$temporary, $permanent]);
    }

    public function test_product_create_and_update_finalize_then_revoke_on_removal(): void
    {
        $owner = EditorImageOwner::ProductDescription;
        config(['image-derivatives.product_description_upload_enabled' => true]);
        $response = $this->postJson(route('admin.products.description-media.store'), ['image' => UploadedFile::fake()->image('product.jpg', 120, 80)])->assertOk();
        $temporary = $response->json('path');
        self::assertIsString($temporary);
        $this->assertDatabaseCount($owner->table(), 0);
        $payload = [
            'brand_id' => null, 'type' => 'simple', 'sku' => 'EDITOR-DERIVATIVE-001', 'price' => 25000,
            'compare_at_price' => null, 'cost_price' => null, 'name' => 'Editor derivative product', 'slug' => '',
            'short_description' => 'Short', 'description' => $this->figure($temporary), 'status' => 'draft',
            'is_featured' => false, 'position' => 0, 'published_at' => null, 'meta_title' => null,
            'meta_description' => null, 'category_ids' => [],
        ];
        $this->post(route('admin.products.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        $files = Storage::disk('public')->files('editor/images/products/'.$product->id.'/description');
        self::assertCount(1, $files);
        $this->assertDatabaseHas($owner->table(), ['product_id' => $product->id, 'source_path' => $files[0]]);
        $this->assertDatabaseCount($owner->table(), 2);
        $payload['description'] = '<p>Removed</p>';
        $payload['slug'] = $product->slug;
        $this->put(route('admin.products.update', $product), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount($owner->table(), 0);
        Storage::disk('public')->assertExists($files[0]);
    }

    public function test_outer_rollback_preserves_registry_and_drops_generation_callback(): void
    {
        $page = Page::factory()->create(['content_mode' => PageContentMode::Classic]);
        $owner = EditorImageOwner::ClassicPage;
        $old = $this->original($owner, $page->id);
        $new = $this->original($owner, $page->id);
        $page->update(['content' => $this->figure($old)]);
        $this->lifecycle()->refresh($owner, $page->id);
        config(['image-derivatives.classic_page_upload_enabled' => true]);
        DB::beginTransaction();
        try {
            $page->update(['content' => $this->figure($new)]);
            $this->lifecycle()->afterPageChange($page);
            $this->assertDatabaseCount($owner->table(), 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount($owner->table(), 2);
        $this->assertDatabaseHas($owner->table(), ['source_path' => $old]);
        self::assertSame($this->figure($old), $page->refresh()->content);
    }
}
