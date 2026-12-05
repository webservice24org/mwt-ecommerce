<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\WebsiteSettings\AdminBrandingSchema;
use App\Domain\WebsiteSettings\BrandingImageDerivativeLifecycle;
use App\Domain\WebsiteSettings\BrandingImageSlot;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FooterSetting;
use App\Models\HeaderSetting;
use App\Models\InvoiceSetting;
use App\Models\ThemeSetting;
use App\Support\Media\Delivery\StorefrontBrandingDerivativeResolver;
use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontCatalogBrandingResponsiveTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7d-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        self::assertTrue(app(ImageDerivativeEncoder::class)->available());
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function original(string $path, string $fixture = 'alpha.png'): string
    {
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/'.$fixture);
        self::assertIsString($bytes);
        self::assertTrue(Storage::disk('public')->put($path, $bytes));

        return $bytes;
    }

    private function logo(BrandingImageSlot $slot): string
    {
        $path = $slot->directory().'/'.str_repeat('a', 40).'.png';
        $this->original($path);
        $setting = $slot === BrandingImageSlot::Header ? HeaderSetting::singleton() : FooterSetting::singleton();
        $config = $setting->getAttribute('config');
        $config['brand']['logo_url'] = '/storage/'.$path;
        $config['brand']['display_mode'] = 'logo';
        $setting->update(['config' => $config, 'is_enabled' => true]);
        app(BrandingImageDerivativeLifecycle::class)->refresh($slot);

        return '/storage/'.$path;
    }

    public function test_category_and_brand_detail_props_keep_original_and_authorize_derivative(): void
    {
        foreach ([CatalogImageOwner::Category, CatalogImageOwner::Brand] as $type) {
            $path = 'catalog/'.$type->value.'/delivery.png';
            $bytes = $this->original($path);
            $category = $type === CatalogImageOwner::Category;
            $owner = $category
                ? Category::factory()->create(['image_path' => $path, 'is_active' => true])
                : Brand::factory()->create(['logo_path' => $path, 'is_active' => true]);
            $module = $category ? 'category' : 'brand';
            $field = $category ? 'image_url' : 'logo_url';
            app(CatalogImageDerivativeLifecycle::class)->refresh($type, $owner->id);
            $this->get('/'.$module.'/'.$owner->slug)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where($module.'.'.$field, Storage::disk('public')->url($path))
                ->has($module.'.candidates', 2)
                ->where($module.'.candidates.1.width', 640)
                ->missing($module.'.candidates.0.derivative_path'));
            $url = app(StorefrontImageDerivativeResolver::class)->candidates($module, $owner->id, $path)[0]['url'];
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
            self::assertSame([], app(StorefrontImageDerivativeResolver::class)->candidates($module, $owner->id, 'wrong.png'));
            $owner->update(['is_active' => false]);
            $this->get($url)->assertNotFound();
            self::assertSame($bytes, Storage::disk('public')->get($path));
        }
    }

    public function test_only_saved_public_logo_slots_are_shared_and_delivered(): void
    {
        $header = $this->logo(BrandingImageSlot::Header);
        $footer = $this->logo(BrandingImageSlot::Footer);
        $resolver = app(StorefrontBrandingDerivativeResolver::class);
        $first = $resolver->candidates(1, $header);
        $second = $resolver->candidates(2, $footer);
        self::assertCount(2, $first);
        self::assertCount(2, $second);
        $this->get('/products')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('storefrontHeader.config.brand.logo_url', $header)
            ->where('storefrontFooter.config.brand.logo_url', $footer)
            ->where('storefrontHeader.logoCandidates', $first)
            ->where('storefrontFooter.logoCandidates', $second)
            ->missing('storefrontHeader.config.brand.logoCandidates')
            ->missing('storefrontFooter.config.brand.logoCandidates'));
        foreach ([$first, $second] as $candidates) {
            $response = $this->get($candidates[0]['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->head($candidates[0]['url'])->assertOk();
        }
        self::assertSame([], $resolver->candidates(1, $footer));
        self::assertSame([], $resolver->candidates(2, $header));
        $this->get(str_replace('/branding/1/', '/branding/2/', $first[0]['url']))->assertNotFound();
        $this->get(str_replace('/branding/1/', '/branding/3/', $first[0]['url']))->assertNotFound();
        $this->get(str_replace('/thumbnail/', '/detail/', $first[0]['url']))->assertNotFound();
        $this->assertDatabaseCount('branding_image_derivatives', 4);
    }

    public function test_public_logo_old_urls_are_revoked_by_settings_and_source_changes(): void
    {
        $headerUrl = $this->logo(BrandingImageSlot::Header);
        $footerUrl = $this->logo(BrandingImageSlot::Footer);
        $resolver = app(StorefrontBrandingDerivativeResolver::class);
        $headerDerivative = $resolver->candidates(1, $headerUrl)[0]['url'];
        $footerDerivative = $resolver->candidates(2, $footerUrl)[0]['url'];
        $header = HeaderSetting::singleton();
        $header->update(['is_enabled' => false]);
        $this->get($headerDerivative)->assertNotFound();
        $header->update(['is_enabled' => true]);
        $this->get($headerDerivative)->assertOk();
        $config = $header->config;
        $config['brand']['display_mode'] = 'text';
        $header->update(['config' => $config]);
        $this->get($headerDerivative)->assertNotFound();
        $config['brand']['display_mode'] = 'logo';
        $config['brand']['logo_url'] = $footerUrl;
        $header->update(['config' => $config]);
        $this->get($headerDerivative)->assertNotFound();
        $footer = FooterSetting::singleton();
        $footer->update(['is_enabled' => false]);
        $this->get($footerDerivative)->assertNotFound();
        $footer->update(['is_enabled' => true]);
        $this->get($footerDerivative)->assertOk();
        $this->original(substr($footerUrl, strlen('/storage/')), 'photo.jpg');
        $this->get($footerDerivative)->assertNotFound();
        self::assertSame([], $resolver->candidates(2, $footerUrl));
    }

    public function test_disabled_delivery_omits_optional_data_and_performs_no_registry_queries(): void
    {
        $header = $this->logo(BrandingImageSlot::Header);
        $footer = $this->logo(BrandingImageSlot::Footer);
        $url = app(StorefrontBrandingDerivativeResolver::class)->candidates(1, $header)[0]['url'];
        $path = 'catalog/categories/detail.png';
        $this->original($path);
        $category = Category::factory()->create(['is_active' => true, 'image_path' => $path]);
        app(CatalogImageDerivativeLifecycle::class)->refresh(CatalogImageOwner::Category, $category->id);
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->get('/category/'.$category->slug)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('category.image_url', Storage::disk('public')->url($path))
                ->where('storefrontHeader.config.brand.logo_url', $header)
                ->where('storefrontFooter.config.brand.logo_url', $footer)
                ->missing('category.candidates')
                ->missing('storefrontHeader.logoCandidates')
                ->missing('storefrontFooter.logoCandidates'));
            self::assertCount(0, array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains(strtolower($query['query']), '_image_derivatives')));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get($url)->assertNotFound();
    }

    public function test_private_or_nonexistent_branding_slots_are_never_addressable(): void
    {
        $resolver = app(StorefrontBrandingDerivativeResolver::class);
        $paths = [];
        foreach ([BrandingImageSlot::Login, BrandingImageSlot::Sidebar, BrandingImageSlot::Background, BrandingImageSlot::Invoice] as $slot) {
            $path = $slot->directory().'/'.str_repeat('p', 40).'.png';
            $this->original($path);
            $paths[$slot->value] = $path;
        }
        ThemeSetting::query()->create(['section' => AdminBrandingSchema::SECTION, 'config' => [
            'login_logo' => '/storage/'.$paths['login_logo'],
            'sidebar_logo' => '/storage/'.$paths['sidebar_logo'],
            'background_mode' => 'image',
            'background_image' => '/storage/'.$paths['background_image'],
        ]]);
        InvoiceSetting::current()->update(['logo_path' => $paths['invoice_logo']]);
        foreach ([BrandingImageSlot::Login, BrandingImageSlot::Sidebar, BrandingImageSlot::Background, BrandingImageSlot::Invoice] as $slot) {
            app(BrandingImageDerivativeLifecycle::class)->refresh($slot);
            $row = DB::table('branding_image_derivatives')->where('slot', $slot->value)->where('status', 'ready')->first();
            self::assertNotNull($row);
            $identity = pathinfo($row->derivative_path, PATHINFO_FILENAME);
            self::assertSame([], $resolver->candidates(1, '/storage/'.$paths[$slot->value]));
            self::assertSame([], $resolver->candidates(2, '/storage/'.$paths[$slot->value]));
            $this->get('/media/derivatives/v1/branding/1/'.$row->profile.'/'.$identity.'.webp')->assertNotFound();
            $this->get('/media/derivatives/v1/branding/2/'.$row->profile.'/'.$identity.'.webp')->assertNotFound();
        }
        foreach ([0, 3, 4, 5, 6] as $owner) {
            $this->get('/media/derivatives/v1/branding/'.$owner.'/thumbnail/'.str_repeat('a', 64).'.webp')->assertNotFound();
            self::assertNull($resolver->bytes($owner, 'thumbnail', str_repeat('a', 64)));
        }
    }
}
