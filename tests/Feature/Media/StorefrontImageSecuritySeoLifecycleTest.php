<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Domain\Seo\Data\SeoSettingsData;
use App\Domain\Seo\Services\SeoSettingsService;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeReclamation;
use App\Support\Media\Derivatives\PrivateDerivativeInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class StorefrontImageSecuritySeoLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a8-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function fixture(): string
    {
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);

        return $bytes;
    }

    private function productImage(Product $product): ProductImage
    {
        $path = 'catalog/products/'.$product->id.'/images/security.png';
        self::assertTrue(Storage::disk('public')->put($path, $this->fixture()));
        $image = ProductImage::factory()->create([
            'product_id' => $product->id, 'path' => $path, 'alt_text' => 'Original product photograph',
            'width' => 960, 'height' => 480, 'is_primary' => true, 'position' => 0,
        ]);
        self::assertSame('ready', app(ProductImageDerivativeLifecycle::class)->refresh($product->id, $image->id)['card']);

        return $image;
    }

    /** @return array<string, mixed> */
    private function productProps(Product $product): array
    {
        $response = $this->get('/products/'.$product->slug)->assertOk()->assertViewHas('page');
        $page = $response->viewData('page');
        self::assertIsArray($page);
        self::assertSame('Frontend/Products/Show', $page['component']);
        self::assertIsArray($page['props']);

        return $page['props'];
    }

    public function test_delivery_switch_preserves_authoritative_product_seo_and_original_image_metadata(): void
    {
        app(SeoSettingsService::class)->save(new SeoSettingsData(
            siteName: 'MWT Store',
            titleSeparator: '|',
            defaultTitleTemplate: '{page_title} {separator} {site_name}',
            defaultMetaDescription: 'Original store description.',
            canonicalHost: 'https://example.com',
            defaultRobotsIndex: true,
            defaultRobotsFollow: true,
            defaultOgImage: '/storage/seo/global-default.jpg',
            twitterCard: 'summary_large_image',
            organizationName: 'MWT Store',
            organizationLogo: null,
            organizationSocialProfiles: [],
            googleSiteVerification: null,
            bingSiteVerification: null,
            enableStructuredData: true,
            enableOpenGraph: true,
            enableTwitterCards: true,
            enableSitemap: true,
        ));
        $product = Product::factory()->published()->create();
        $image = $this->productImage($product);
        $before = $this->productProps($product);
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        $after = $this->productProps($product);
        $original = $before['product']['images'][0];
        $enhanced = $after['product']['images'][0];
        self::assertArrayNotHasKey('candidates', $original);
        self::assertNotEmpty($enhanced['candidates']);
        self::assertSame(Storage::disk('public')->url($image->path), $original['url']);
        self::assertSame('Original product photograph', $original['alt']);
        self::assertSame(960, $original['width']);
        self::assertSame(480, $original['height']);
        foreach ($enhanced['candidates'] as $candidate) {
            self::assertSame(['url', 'width', 'height', 'profile'], array_keys($candidate));
            $this->get($candidate['url'])->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        }
        unset($enhanced['candidates']);
        self::assertSame($original, $enhanced);
        foreach (['seo', 'structuredData', 'storefrontSocialSeo'] as $key) {
            self::assertNotEmpty($before[$key]);
            self::assertSame($before[$key], $after[$key]);
            self::assertStringNotContainsString('/media/derivatives/', json_encode($after[$key], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
        self::assertSame('https://example.com/products/'.$product->slug, $after['seo']['canonical_url']);
        self::assertStringContainsString($image->path, $after['seo']['og_image']);
        self::assertStringContainsString($image->path, $after['seo']['twitter_image']);
        self::assertStringContainsString($image->path, json_encode($after['structuredData'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        self::assertSame($this->fixture(), Storage::disk('public')->get($image->path));
    }

    public function test_tampered_metadata_and_invalid_delivery_urls_cannot_serve_private_bytes(): void
    {
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        $product = Product::factory()->published()->create();
        $image = $this->productImage($product);
        $resolver = app(StorefrontImageDerivativeResolver::class);
        $candidates = $resolver->candidates('product', $image->id);
        $card = collect($candidates)->firstWhere('profile', 'card');
        self::assertIsArray($card);
        $url = $card['url'];
        $query = DB::table(ProductImageDerivativeLifecycle::TABLE)->where('product_image_id', $image->id)->where('profile', 'card');
        $row = $query->first();
        self::assertNotNull($row);
        $file = storage_path('app/private/'.$row->derivative_path);
        $digest = hash_file('sha256', $file);
        self::assertIsString($digest);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        Storage::disk('public')->assertMissing($row->derivative_path);
        foreach ([
            'source_sha256' => str_repeat('0', 64),
            'source_bytes' => $row->source_bytes + 1,
            'derivative_path' => '../security.png',
            'derivative_sha256' => str_repeat('0', 64),
            'derivative_bytes' => $row->derivative_bytes + 1,
            'width' => $row->width + 1,
            'height' => $row->height + 1,
        ] as $field => $invalid) {
            $query->update([$field => $invalid]);
            try {
                $this->get($url)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
                self::assertNotContains($url, array_column($resolver->candidates('product', $image->id), 'url'));
            } finally {
                $query->update([$field => $row->{$field}]);
            }
            $this->get($url)->assertOk();
        }
        foreach ([
            str_replace('/product/', '/unknown/', $url),
            str_replace('/card/', '/hero/', $url),
            str_replace('/product/'.$image->id.'/', '/product/0/', $url),
            str_replace('/product/'.$image->id.'/', '/product/9999999999999999999/', $url),
            substr($url, 0, -69).str_repeat('f', 64).'.webp',
        ] as $invalidUrl) {
            $this->get($invalidUrl)->assertNotFound();
        }
        $this->post($url)->assertStatus(405);
        self::assertSame($digest, hash_file('sha256', $file));
        self::assertSame($this->fixture(), Storage::disk('public')->get($image->path));
    }

    public function test_revocation_rollback_and_cleanup_planning_protect_shared_live_derivatives(): void
    {
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        $path = 'catalog/categories/shared-security.png';
        self::assertTrue(Storage::disk('public')->put($path, $this->fixture()));
        $first = Category::factory()->create(['image_path' => $path, 'is_active' => true]);
        $second = Category::factory()->create(['image_path' => $path, 'is_active' => true]);
        $lifecycle = app(CatalogImageDerivativeLifecycle::class);
        $resolver = app(StorefrontImageDerivativeResolver::class);
        foreach ([$first, $second] as $category) {
            self::assertSame('ready', $lifecycle->refresh(CatalogImageOwner::Category, $category->id)['card']);
        }
        $firstUrl = $resolver->candidates('category', $first->id)[0]['url'];
        $secondUrl = $resolver->candidates('category', $second->id)[0]['url'];
        self::assertNotSame($firstUrl, $secondUrl);
        $files = DB::table('category_image_derivatives')->pluck('derivative_path')->unique()->values();
        self::assertCount(2, $files);
        foreach ($files as $file) {
            self::assertTrue(touch(storage_path('app/private/'.$file), time() - PrivateDerivativeInventory::MIN_AGE - 300));
        }
        DB::beginTransaction();
        try {
            $lifecycle->revoke(CatalogImageOwner::Category, $first->id);
            $this->get($firstUrl)->assertNotFound();
            $this->get($secondUrl)->assertOk();
        } finally {
            DB::rollBack();
        }
        $this->get($firstUrl)->assertOk();
        $this->get($secondUrl)->assertOk();
        $lifecycle->revoke(CatalogImageOwner::Category, $first->id);
        $this->get($firstUrl)->assertNotFound();
        $this->get($secondUrl)->assertOk();
        $plan = ImageDerivativeReclamation::plan(10);
        self::assertFalse($plan['reclamation_blocked']);
        self::assertSame(2, $plan['filesystem']['referenced_files']);
        self::assertSame(0, $plan['filesystem']['eligible_orphans']);
        $lifecycle->revoke(CatalogImageOwner::Category, $second->id);
        $this->get($secondUrl)->assertNotFound();
        $plan = ImageDerivativeReclamation::plan(10);
        self::assertFalse($plan['reclamation_blocked']);
        self::assertSame(0, $plan['filesystem']['referenced_files']);
        self::assertSame(2, $plan['filesystem']['eligible_orphans']);
        foreach ($files as $file) {
            self::assertFileExists(storage_path('app/private/'.$file));
        }
        self::assertSame($this->fixture(), Storage::disk('public')->get($path));
    }
}
