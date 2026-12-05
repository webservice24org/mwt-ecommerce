<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\PageStatus;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Domain\WebsiteSettings\BrandingImageDerivativeLifecycle;
use App\Domain\WebsiteSettings\BrandingImageSlot;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FooterSetting;
use App\Models\HeaderSetting;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Delivery\StorefrontBrandingDerivativeResolver;
use App\Support\Media\Delivery\StorefrontBuilderDerivativeResolver;
use App\Support\Media\Delivery\StorefrontEditorDerivativeResolver;
use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class StorefrontResponsiveDeliveryClosureTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7g-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config([
            'tiptap-editor.image_upload.disk' => 'public',
            'tiptap-editor.image_upload.permanent_directory' => 'editor/images',
        ]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function original(string $path): string
    {
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);
        self::assertTrue(Storage::disk('public')->put($path, $bytes));

        return $path;
    }

    private function figure(string $path): string
    {
        return '<figure data-mw-image="true" data-mw-path="'.$path.'"><img src="/storage/'.$path.'" alt="Owned"><figcaption>Caption</figcaption></figure>';
    }

    /** @return array<string, string> */
    private function registrySnapshot(): array
    {
        $snapshot = [];
        foreach (['product_image_derivatives', 'category_image_derivatives', 'brand_image_derivatives', 'branding_image_derivatives', 'hero_image_derivatives', 'promotional_banner_derivatives', 'section_image_derivatives', 'classic_page_image_derivatives', 'product_description_image_derivatives'] as $table) {
            $rows = DB::table($table)->orderBy('id')->get();
            self::assertNotEmpty($rows);
            $json = json_encode($rows, JSON_THROW_ON_ERROR);
            self::assertIsString($json);
            $snapshot[$table] = hash('sha256', $json);
        }

        return $snapshot;
    }

    public function test_delivery_routes_are_get_head_only_and_outside_web_session_middleware(): void
    {
        foreach (['storefront_delivery_enabled', 'queue_enabled', 'classic_page_upload_enabled', 'product_description_upload_enabled', 'section_upload_enabled', 'hero_upload_enabled', 'banner_upload_enabled', 'branding_upload_enabled', 'catalog_upload_enabled', 'product_upload_enabled'] as $flag) {
            self::assertFalse(config('image-derivatives.'.$flag));
        }
        foreach (['media.derivatives.show', 'media.branding-derivatives.show', 'media.builder-derivatives.show', 'media.editor-derivatives.show'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            self::assertNotNull($route);
            self::assertSame(['GET', 'HEAD'], $route->methods());
            self::assertSame([], $route->gatherMiddleware());
        }
    }

    public function test_all_nine_registries_coexist_with_independent_global_switch_and_current_owner_revocation(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        $product = Product::factory()->published()->create();
        $galleryPath = $this->original('catalog/products/'.$product->id.'/images/closure.png');
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $galleryPath]);
        app(ProductImageDerivativeLifecycle::class)->refresh($product->id, $image->id);
        $categoryPath = $this->original('catalog/categories/closure.png');
        $category = Category::factory()->create(['image_path' => $categoryPath, 'is_active' => true]);
        app(CatalogImageDerivativeLifecycle::class)->refresh(CatalogImageOwner::Category, $category->id);
        $brandPath = $this->original('catalog/brands/closure.png');
        $brand = Brand::factory()->create(['logo_path' => $brandPath, 'is_active' => true]);
        app(CatalogImageDerivativeLifecycle::class)->refresh(CatalogImageOwner::Brand, $brand->id);
        $catalog = app(StorefrontImageDerivativeResolver::class);
        $urls = [
            'product' => $catalog->candidates('product', $image->id)[0]['url'],
            'category' => $catalog->candidates('category', $category->id)[0]['url'],
            'brand' => $catalog->candidates('brand', $brand->id)[0]['url'],
        ];
        $paths = [$galleryPath, $categoryPath, $brandPath];
        $header = HeaderSetting::singleton();
        $footer = FooterSetting::singleton();
        $branding = app(StorefrontBrandingDerivativeResolver::class);
        foreach ([BrandingImageSlot::Header, BrandingImageSlot::Footer] as $slot) {
            $isHeader = $slot === BrandingImageSlot::Header;
            $setting = $isHeader ? $header : $footer;
            $path = $this->original($slot->directory().'/'.str_repeat('a', 40).'.png');
            $paths[] = $path;
            $settings = $setting->getAttribute('config');
            $settings['brand']['logo_url'] = '/storage/'.$path;
            $settings['brand']['display_mode'] = 'logo';
            $setting->update(['config' => $settings, 'is_enabled' => true]);
            app(BrandingImageDerivativeLifecycle::class)->refresh($slot);
            $urls[$slot->value] = $branding->candidates($isHeader ? 1 : 2, '/storage/'.$path)[0]['url'];
        }
        $builder = Page::factory()->published()->create(['content_mode' => PageContentMode::Builder])->refresh();
        $builderPath = $this->original('page-builder/pages/'.$builder->id.'/images/closure.png');
        $paths[] = $builderPath;
        $sections = [];
        foreach ([
            'hero' => [SectionType::Hero, 'image_slider', ['slides' => [['image' => '/storage/'.$builderPath]]]],
            'banner' => [SectionType::PromotionalBanner, 'image_banner', ['image' => '/storage/'.$builderPath]],
            'section' => [SectionType::Content, 'image_text', ['image' => '/storage/'.$builderPath]],
        ] as $name => [$type, $template, $sectionConfig]) {
            $section = PageSection::factory()->create(['page_id' => $builder->id, 'type' => $type, 'template' => $template, 'config' => $sectionConfig, 'is_enabled' => true])->refresh();
            $sections[$name] = $section->id;
        }
        app(HeroImageDerivativeLifecycle::class)->refresh($builder->id, $sections['hero']);
        app(PromotionalBannerDerivativeLifecycle::class)->refresh($builder->id, $sections['banner']);
        app(SectionImageDerivativeLifecycle::class)->refresh($builder->id, $sections['section']);
        $builderResolver = app(StorefrontBuilderDerivativeResolver::class);
        $builderCandidates = $builderResolver->pageCandidates($builder->id, array_values($sections));
        foreach ($sections as $name => $id) {
            $urls[$name] = $builderCandidates[$id]['/storage/'.$builderPath][0]['url'];
        }
        $classic = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $classicPath = $this->original('page-builder/pages/'.$classic->id.'/classic-media/classic-page-'.Str::uuid()->toString().'.png');
        $descriptionPath = $this->original('editor/images/products/'.$product->id.'/description/'.Str::uuid()->toString().'.png');
        $paths[] = $classicPath;
        $paths[] = $descriptionPath;
        $classicHtml = $this->figure($classicPath);
        $descriptionHtml = $this->figure($descriptionPath);
        $classic->update(['content' => $classicHtml]);
        $product->update(['description' => $descriptionHtml]);
        $editor = app(StorefrontEditorDerivativeResolver::class);
        foreach ([[EditorImageOwner::ClassicPage, $classic->id, $classicPath], [EditorImageOwner::ProductDescription, $product->id, $descriptionPath]] as [$owner, $id, $path]) {
            app(EditorImageDerivativeLifecycle::class)->refresh($owner, $id);
            $urls[$owner->value] = $editor->candidates($owner, $id)['/storage/'.$path][0]['url'];
        }
        self::assertCount(10, $urls);
        self::assertCount(10, array_unique($urls));
        $snapshot = $this->registrySnapshot();
        $served = [];
        foreach ($urls as $name => $url) {
            $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Robots-Tag', 'noindex')->assertHeaderMissing('Set-Cookie');
            self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $served[$name] = hash('sha256', (string) $response->getContent());
            $this->head($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        }
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            self::assertSame([], $catalog->productCandidates([$image->id]));
            self::assertSame([], $catalog->catalogCandidates('category', [$category->id => '/storage/'.$categoryPath]));
            self::assertSame([], $catalog->catalogCandidates('brand', [$brand->id => '/storage/'.$brandPath]));
            self::assertSame([], $branding->candidates(1, '/storage/branding/header/'.str_repeat('a', 40).'.png'));
            self::assertSame([], $builderResolver->pageCandidates($builder->id, array_values($sections)));
            self::assertSame([], $editor->candidates(EditorImageOwner::ClassicPage, $classic->id));
            self::assertSame([], $editor->candidates(EditorImageOwner::ProductDescription, $product->id));
            foreach ($urls as $url) {
                $this->get($url)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
                $this->head($url)->assertNotFound();
            }
            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        self::assertSame($snapshot, $this->registrySnapshot());
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        foreach ($urls as $name => $url) {
            self::assertSame($served[$name], hash('sha256', (string) $this->get($url)->assertOk()->getContent()));
        }
        self::assertSame($snapshot, $this->registrySnapshot());
        self::assertSame($classicHtml, $classic->refresh()->content);
        self::assertSame($descriptionHtml, $product->refresh()->description);
        foreach ($paths as $path) {
            self::assertSame(file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png'), Storage::disk('public')->get($path));
        }
        // Current authorization must be checked even for previously issued URLs.
        $product->update(['status' => ProductStatus::Draft]);
        $category->update(['is_active' => false]);
        $brand->update(['is_active' => false]);
        $header->update(['is_enabled' => false]);
        $footer->update(['is_enabled' => false]);
        $builder->update(['status' => PageStatus::Draft]);
        $classic->update(['content_mode' => PageContentMode::Builder]);
        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }
    }
}
