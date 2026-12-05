<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Queries\Storefront\StorefrontProductDetailQuery;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class StorefrontProductResponsiveIntegrationTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7c2-'.bin2hex(random_bytes(8));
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

    private function image(Product $product, string $name = 'alpha.png', bool $optimize = true, bool $primary = true): ProductImage
    {
        $path = 'catalog/products/'.$product->id.'/images/'.$name;
        self::assertTrue(Storage::disk('public')->put($path, $this->fixture($name)));
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $path, 'width' => 960, 'height' => 480, 'is_primary' => $primary, 'position' => $primary ? 0 : 1]);
        if ($optimize) {
            app(ProductImageDerivativeLifecycle::class)->refresh($product->id, $image->id);
        }

        return $image;
    }

    public function test_live_shop_category_and_brand_listings_resolve_one_batch_each(): void
    {
        $brand = Brand::factory()->create(['is_active' => true]);
        $category = Category::factory()->create(['is_active' => true]);
        for ($index = 0; $index < 3; $index++) {
            $product = Product::factory()->published()->create(['brand_id' => $brand->id]);
            $product->categories()->attach($category);
            $this->image($product);
        }
        foreach (['/products', '/category/'.$category->slug, '/brand/'.$brand->slug] as $url) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                    ->has('products.data', 3)
                    ->has('products.data.0.image.candidates', 3)
                    ->has('products.data.1.image.candidates', 3)
                    ->has('products.data.2.image.candidates', 3)
                    ->where('products.data.0.image.candidates.0.width', 320)
                    ->missing('products.data.0.image.path')
                    ->missing('products.data.0.images'));
                $registryQueries = array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains(strtolower($query['query']), ProductImageDerivativeLifecycle::TABLE));
                self::assertCount(1, $registryQueries);
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    public function test_gallery_and_related_products_keep_original_urls_and_authorized_candidates(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->published()->create();
        $product->categories()->attach($category);
        $primary = $this->image($product);
        $secondary = $this->image($product, 'photo.jpg', optimize: false, primary: false);
        $related = Product::factory()->published()->create();
        $related->categories()->attach($category);
        $relatedImage = $this->image($related);
        $this->get('/products/'.$product->slug)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('product.images', 2)
            ->where('product.images.0.id', $primary->id)
            ->where('product.images.0.url', Storage::disk('public')->url($primary->path))
            ->where('product.images.0.width', 960)
            ->where('product.images.0.height', 480)
            ->has('product.images.0.candidates', 3)
            ->where('product.images.0.candidates.2.width', 960)
            ->where('product.images.1.id', $secondary->id)
            ->where('product.images.1.url', Storage::disk('public')->url($secondary->path))
            ->missing('product.images.1.candidates')
            ->missing('product.images.0.candidates.0.derivative_path')
            ->has('relatedProducts', 1)
            ->where('relatedProducts.0.image.id', $relatedImage->id)
            ->has('relatedProducts.0.image.candidates', 3));
        $url = app(StorefrontImageDerivativeResolver::class)->productCandidates([$primary->id])[$primary->id][0]['url'];
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $product->update(['status' => ProductStatus::Draft]);
        $this->get($url)->assertNotFound();
        $this->get('/products/'.$product->slug)->assertNotFound();
        self::assertSame($this->fixture(), Storage::disk('public')->get($primary->path));
    }

    public function test_disabled_delivery_and_cached_detail_remain_original_only(): void
    {
        $product = Product::factory()->published()->create();
        $image = $this->image($product);
        $cached = app(StorefrontProductDetailQuery::class)->findBySlug($product->slug);
        self::assertNotNull($cached);
        self::assertArrayNotHasKey('candidates', $cached->images[0]->toArray());
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->get('/products')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.image.id', $image->id)
                ->where('products.data.0.image.url', Storage::disk('public')->url($image->path))
                ->missing('products.data.0.image.candidates'));
            $this->get('/products/'.$product->slug)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('product.images.0.id', $image->id)
                ->missing('product.images.0.candidates'));
            self::assertCount(0, array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains(strtolower($query['query']), ProductImageDerivativeLifecycle::TABLE)));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_initial_document_preloads_only_the_first_gallery_image(): void
    {
        $product = Product::factory()->published()->create();
        $primary = $this->image($product);
        $this->image($product, 'photo.jpg', optimize: false, primary: false);
        $original = Storage::disk('public')->url($primary->path);
        $origin = str_starts_with($original, '/') ? '' : (string) strstr($original, '/storage/', true);
        $url = $origin.'/products/'.$product->slug;
        $this->get($url)->assertOk()
            ->assertSee('data-mwt-critical-image-preload', false)
            ->assertSee('imagesizes="(min-width: 1024px) 50vw, 100vw"', false);
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        $this->get($url)->assertOk()
            ->assertDontSee('data-mwt-critical-image-preload', false);
        $this->get('/products')->assertOk()->assertDontSee('data-mwt-critical-image-preload', false);
    }

    public function test_stale_and_missing_derivatives_keep_the_original_payload(): void
    {
        $product = Product::factory()->published()->create();
        $image = $this->image($product);
        self::assertTrue(Storage::disk('public')->put($image->path, $this->fixture('photo.jpg')));
        $this->get('/products')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.image.url', Storage::disk('public')->url($image->path))
            ->missing('products.data.0.image.candidates'));
        $this->get('/products/'.$product->slug)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('product.images.0.url', Storage::disk('public')->url($image->path))
            ->missing('product.images.0.candidates'));
    }
}
