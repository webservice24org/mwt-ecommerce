<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Services\ClassicPageContentService;
use App\Models\Page;
use App\Models\Product;
use App\Support\Media\Delivery\StorefrontEditorDerivativeResolver;
use App\Support\Media\Delivery\StorefrontEditorImageProps;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontEditorResponsiveIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7f2-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config([
            'tiptap-editor.image_upload.disk' => 'public',
            'tiptap-editor.image_upload.permanent_directory' => 'editor/images',
            'image-derivatives.storefront_delivery_enabled' => true,
        ]);
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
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
        self::assertTrue(Storage::disk('public')->put($path, $bytes));

        return $path;
    }

    private function resolver(): StorefrontEditorDerivativeResolver
    {
        return app(StorefrontEditorDerivativeResolver::class);
    }

    private function optimize(EditorImageOwner $owner, int $id, string $path): void
    {
        $result = app(EditorImageDerivativeLifecycle::class)->refresh($owner, $id);
        self::assertSame('ready', $result[$path]['card']);
    }

    public function test_public_classic_page_keeps_sanitized_html_and_response_only_candidates(): void
    {
        $owner = EditorImageOwner::ClassicPage;
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $path = $this->original($owner, $page->id);
        $html = '<p>বাংলা <a href="/products">Shop</a></p>'.$this->figure($path);
        $page->update(['content' => $html]);
        $this->optimize($owner, $page->id, $path);
        $clean = app(ClassicPageContentService::class)->sanitize($html);
        $expected = $this->resolver()->candidates($owner, $page->id);
        self::assertNotEmpty($expected['/storage/'.$path]);
        $this->get(route('frontend.pages.show', $page->slug))->assertOk()->assertInertia(fn (Assert $response) => $response
            ->component('Frontend/Pages/ClassicShow')->where('page.content', $clean)
            ->where('editorImageCandidates', $expected)->missing('page.editorImageCandidates'));
        self::assertSame($html, $page->refresh()->content);
        $this->get($expected['/storage/'.$path][0]['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_product_description_has_separate_candidates_and_original_content(): void
    {
        $owner = EditorImageOwner::ProductDescription;
        $product = Product::factory()->published()->create();
        $path = $this->original($owner, $product->id);
        $html = $this->figure($path).'<p>Details</p>'.$this->figure($path);
        $product->update(['description' => $html]);
        $this->optimize($owner, $product->id, $path);
        $expected = $this->resolver()->candidates($owner, $product->id);
        self::assertCount(1, $expected);
        $this->get('/products/'.$product->slug)->assertOk()->assertInertia(fn (Assert $response) => $response
            ->component('Frontend/Products/Show')->where('product.description', $html)
            ->where('editorImageCandidates', $expected)->missing('product.editorImageCandidates'));
        self::assertSame($html, $product->refresh()->description);
        $this->get($expected['/storage/'.$path][0]['url'])->assertOk();
    }

    public function test_adapter_intersects_current_saved_membership_with_rendered_html(): void
    {
        $owner = EditorImageOwner::ClassicPage;
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $first = $this->original($owner, $page->id);
        $second = $this->original($owner, $page->id);
        $page->update(['content' => $this->figure($first).$this->figure($second)]);
        $this->optimize($owner, $page->id, $first);
        $adapter = app(StorefrontEditorImageProps::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $result = $adapter->resolve($owner, $page->id, $this->figure($second));
            self::assertSame(['/storage/'.$second], array_keys($result));
            self::assertCount(2, DB::getQueryLog());
            DB::flushQueryLog();
            self::assertSame([], $adapter->resolve($owner, $page->id, '<img src="/storage/'.$first.'">'));
            self::assertSame([], $adapter->resolve($owner, $page->id, $this->figure($first, 'https://example.test/a.png')));
            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_disabled_flag_and_builder_mode_do_not_attach_editor_candidates(): void
    {
        $owner = EditorImageOwner::ClassicPage;
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $path = $this->original($owner, $page->id);
        $html = $this->figure($path);
        $page->update(['content' => $html]);
        $this->optimize($owner, $page->id, $path);
        $expected = $this->resolver()->candidates($owner, $page->id);
        $url = route('frontend.pages.show', $page->slug);
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            self::assertSame([], app(StorefrontEditorImageProps::class)->resolve($owner, $page->id, $html));
            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get($url)->assertOk()->assertInertia(fn (Assert $response) => $response->where('editorImageCandidates', []));
        $this->get($expected['/storage/'.$path][0]['url'])->assertNotFound();
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        $page->update(['content_mode' => PageContentMode::Builder]);
        $this->get($url)->assertOk()->assertInertia(fn (Assert $response) => $response->where('editorImageCandidates', []));
        $this->get($expected['/storage/'.$path][0]['url'])->assertNotFound();
        self::assertSame($html, $page->refresh()->content);
    }
}
