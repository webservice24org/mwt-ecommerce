<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class StorefrontImageDerivativeDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7a-'.bin2hex(random_bytes(8));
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

    private function fixture(string $name = 'alpha.png'): string
    {
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/'.$name);
        self::assertIsString($bytes);

        return $bytes;
    }

    private function image(Product $product, string $name = 'alpha.png'): ProductImage
    {
        $path = 'catalog/products/'.$product->id.'/images/'.$name;
        self::assertTrue(Storage::disk('public')->put($path, $this->fixture($name)));
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $path]);
        app(ProductImageDerivativeLifecycle::class)->refresh($product->id, $image->id);

        return $image;
    }

    private function resolver(): StorefrontImageDerivativeResolver
    {
        return app(StorefrontImageDerivativeResolver::class);
    }

    private function url(ProductImage $image): string
    {
        $candidates = $this->resolver()->candidates('product', $image->id);
        self::assertNotEmpty($candidates);

        return $candidates[0]['url'];
    }

    public function test_published_gallery_resolves_real_widths_and_delivers_verified_webp_without_mutation(): void
    {
        $image = $this->image(Product::factory()->published()->create());
        $candidates = $this->resolver()->candidates('product', $image->id);
        self::assertSame([320, 640, 960], array_column($candidates, 'width'));
        self::assertSame([160, 320, 480], array_column($candidates, 'height'));
        foreach ($candidates as $candidate) {
            $row = DB::table(ProductImageDerivativeLifecycle::TABLE)->where('product_image_id', $image->id)->where('profile', $candidate['profile'])->first();
            self::assertNotNull($row);
            $response = $this->get($candidate['url'])->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            self::assertSame($row->derivative_sha256, hash('sha256', (string) $response->getContent()));
            $this->head($candidate['url'])->assertOk();
            Storage::disk('public')->assertMissing($row->derivative_path);
        }
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
        self::assertSame($this->fixture(), Storage::disk('public')->get($image->path));
    }

    public function test_delivery_is_independently_disabled_by_default_switch(): void
    {
        $image = $this->image(Product::factory()->published()->create());
        $url = $this->url($image);
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        self::assertSame([], $this->resolver()->candidates('product', $image->id));
        $this->get($url)->assertNotFound();
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
    }

    public function test_old_url_refused_after_unpublish_future_publication_and_deletion(): void
    {
        $product = Product::factory()->published()->create();
        $image = $this->image($product);
        $url = $this->url($image);
        foreach ([ProductStatus::Draft, ProductStatus::Archived] as $status) {
            $product->update(['status' => $status]);
            $this->get($url)->assertNotFound();
            self::assertSame([], $this->resolver()->candidates('product', $image->id));
        }
        $product->update(['status' => ProductStatus::Published, 'published_at' => now()->addDay()]);
        $this->get($url)->assertNotFound();
        $product->update(['published_at' => now()->subDay()]);
        $this->get($url)->assertOk();
        $image->delete();
        $this->get($url)->assertNotFound();
    }

    public function test_catalog_images_require_current_active_owner(): void
    {
        foreach ([CatalogImageOwner::Category, CatalogImageOwner::Brand] as $type) {
            $path = 'catalog/'.$type->value.'/delivery.png';
            self::assertTrue(Storage::disk('public')->put($path, $this->fixture()));
            $owner = $type === CatalogImageOwner::Category
                ? Category::factory()->create(['image_path' => $path, 'is_active' => true])
                : Brand::factory()->create(['logo_path' => $path, 'is_active' => true]);
            app(CatalogImageDerivativeLifecycle::class)->refresh($type, $owner->id);
            $module = $type === CatalogImageOwner::Category ? 'category' : 'brand';
            $candidates = $this->resolver()->candidates($module, $owner->id);
            self::assertSame([320, 640], array_column($candidates, 'width'));
            $this->get($candidates[0]['url'])->assertOk();
            $owner->update(['is_active' => false]);
            self::assertSame([], $this->resolver()->candidates($module, $owner->id));
            $this->get($candidates[0]['url'])->assertNotFound();
        }
    }

    public function test_cross_owner_wrong_digest_and_unsupported_module_cannot_access_private_blob(): void
    {
        $image = $this->image(Product::factory()->published()->create());
        $other = $this->image(Product::factory()->published()->create());
        $url = $this->url($image);
        $this->get(str_replace('/product/'.$image->id.'/', '/product/'.$other->id.'/', $url))->assertNotFound();
        $this->get((string) preg_replace('/[a-f0-9]{64}\.webp$/', str_repeat('0', 64).'.webp', $url))->assertNotFound();
        foreach (['branding', 'hero', 'banner', 'section', 'classic_page', 'product_description'] as $module) {
            self::assertSame([], $this->resolver()->candidates($module, $image->id));
            $this->get(str_replace('/product/', '/'.$module.'/', $url))->assertNotFound();
        }
        $this->get(str_replace('/thumbnail/', '/hero/', $url))->assertNotFound();
    }

    public function test_stale_same_path_source_and_missing_original_fail_closed(): void
    {
        $image = $this->image(Product::factory()->published()->create());
        $url = $this->url($image);
        self::assertTrue(Storage::disk('public')->put($image->path, $this->fixture('photo.jpg')));
        self::assertSame([], $this->resolver()->candidates('product', $image->id));
        $this->get($url)->assertNotFound();
        Storage::disk('public')->delete($image->path);
        $this->get($url)->assertNotFound();
    }

    public function test_missing_corrupt_and_mismatched_derivative_preserve_other_profiles_and_original(): void
    {
        $image = $this->image(Product::factory()->published()->create());
        $url = $this->url($image);
        $query = DB::table(ProductImageDerivativeLifecycle::TABLE)->where('product_image_id', $image->id)->where('profile', 'thumbnail');
        $row = $query->first();
        self::assertNotNull($row);
        $path = storage_path('app/private/'.$row->derivative_path);
        $query->update(['width' => 319]);
        $this->get($url)->assertNotFound();
        $query->update(['width' => 320]);
        self::assertNotFalse(file_put_contents($path, 'corrupt'));
        $this->get($url)->assertNotFound();
        self::assertTrue(unlink($path));
        $this->get($url)->assertNotFound();
        self::assertSame([640, 960], array_column($this->resolver()->candidates('product', $image->id), 'width'));
        self::assertSame($this->fixture(), Storage::disk('public')->get($image->path));
    }

    public function test_fallback_only_original_returns_empty_candidates(): void
    {
        $image = $this->image(Product::factory()->published()->create(), 'oriented.jpg');
        self::assertSame([], $this->resolver()->candidates('product', $image->id));
        self::assertSame($this->fixture('oriented.jpg'), Storage::disk('public')->get($image->path));
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
    }
}
