<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class StorefrontProductDerivativeBatchTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7c1-'.bin2hex(random_bytes(8));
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

    private function image(Product $product, string $name = 'alpha.png', bool $optimize = true): ProductImage
    {
        $path = 'catalog/products/'.$product->id.'/images/'.$name;
        self::assertTrue(Storage::disk('public')->put($path, $this->fixture($name)));
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $path]);
        if ($optimize) {
            app(ProductImageDerivativeLifecycle::class)->refresh($product->id, $image->id);
        }

        return $image;
    }

    private function resolver(): StorefrontImageDerivativeResolver
    {
        return app(StorefrontImageDerivativeResolver::class);
    }

    /** @param  list<int>  $ids */
    private function assertQueryCount(array $ids, int $count): array
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $result = $this->resolver()->productCandidates($ids);
            self::assertCount($count, DB::getQueryLog());

            return $result;
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_batch_matches_single_resolver_with_two_queries_for_multiple_owners(): void
    {
        $first = $this->image(Product::factory()->published()->create());
        $second = $this->image(Product::factory()->published()->create());
        $third = $this->image(Product::factory()->published()->create());
        $result = $this->assertQueryCount([$second->id, $first->id, $third->id, $first->id], 2);
        self::assertSame([$second->id, $first->id, $third->id], array_keys($result));
        foreach ([$first, $second, $third] as $image) {
            self::assertSame([320, 640, 960], array_column($result[$image->id], 'width'));
            self::assertSame($this->resolver()->candidates('product', $image->id), $result[$image->id]);
            $this->get($result[$image->id][0]['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
            self::assertSame($this->fixture(), Storage::disk('public')->get($image->path));
        }
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 9);
    }

    public function test_batch_excludes_nonpublic_and_unregistered_owners(): void
    {
        $visible = $this->image(Product::factory()->published()->create());
        $draft = $this->image(Product::factory()->published()->create(['status' => ProductStatus::Draft]));
        $archived = $this->image(Product::factory()->published()->create(['status' => ProductStatus::Archived]));
        $future = $this->image(Product::factory()->published()->create(['published_at' => now()->addDay()]));
        $noRegistry = $this->image(Product::factory()->published()->create(), optimize: false);
        $fallback = $this->image(Product::factory()->published()->create(), 'oriented.jpg');
        $result = $this->assertQueryCount([$draft->id, $visible->id, $archived->id, $future->id, $noRegistry->id, $fallback->id, 999999], 2);
        self::assertSame([$visible->id], array_keys($result));
        self::assertSame([], $this->assertQueryCount([$draft->id, $archived->id, $future->id], 1));
    }

    public function test_disabled_empty_and_oversized_batches_issue_no_queries(): void
    {
        $image = $this->image(Product::factory()->published()->create());
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        self::assertSame([], $this->assertQueryCount([$image->id], 0));
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        self::assertSame([], $this->assertQueryCount([], 0));
        self::assertSame([], $this->assertQueryCount([0, $image->id], 0));
        self::assertSame([], $this->assertQueryCount(range(1, StorefrontImageDerivativeResolver::MAX_BATCH_OWNERS + 1), 0));
        self::assertSame([], $this->assertQueryCount(array_fill(0, StorefrontImageDerivativeResolver::MAX_BATCH_INPUT + 1, $image->id), 0));
        self::assertSame([$image->id], array_keys($this->assertQueryCount(array_fill(0, StorefrontImageDerivativeResolver::MAX_BATCH_INPUT, $image->id), 2)));
    }

    public function test_stale_and_corrupt_derivatives_are_omitted_without_suppressing_other_owners(): void
    {
        $stale = $this->image(Product::factory()->published()->create());
        $partial = $this->image(Product::factory()->published()->create());
        $valid = $this->image(Product::factory()->published()->create());
        self::assertTrue(Storage::disk('public')->put($stale->path, $this->fixture('photo.jpg')));
        $row = DB::table(ProductImageDerivativeLifecycle::TABLE)->where('product_image_id', $partial->id)->where('profile', 'thumbnail')->first();
        self::assertNotNull($row);
        self::assertNotFalse(file_put_contents(storage_path('app/private/'.$row->derivative_path), 'corrupt'));
        $result = $this->assertQueryCount([$stale->id, $partial->id, $valid->id], 2);
        self::assertSame([$partial->id, $valid->id], array_keys($result));
        self::assertSame([640, 960], array_column($result[$partial->id], 'width'));
        self::assertSame([320, 640, 960], array_column($result[$valid->id], 'width'));
    }

    public function test_batch_is_not_an_authorization_cache_and_http_rechecks_publication(): void
    {
        $product = Product::factory()->published()->create();
        $image = $this->image($product);
        $result = $this->assertQueryCount([$image->id], 2);
        $url = $result[$image->id][0]['url'];
        $product->update(['status' => ProductStatus::Draft]);
        self::assertSame([], $this->assertQueryCount([$image->id], 1));
        $this->get($url)->assertNotFound();
    }

    public function test_failed_source_reads_consume_conservative_budget_and_skip_remaining_owners(): void
    {
        $ids = [];
        $failedReads = intdiv(StorefrontImageDerivativeResolver::MAX_BATCH_SOURCE_BYTES, ImageDerivativeEncoder::MAX_BYTES + 1);
        for ($i = 0; $i < $failedReads; $i++) {
            $image = $this->image(Product::factory()->published()->create());
            $ids[] = $image->id;
            Storage::disk('public')->delete($image->path);
        }
        $valid = $this->image(Product::factory()->published()->create());
        $ids[] = $valid->id;
        self::assertSame([], $this->assertQueryCount($ids, 2));
        self::assertSame([$valid->id], array_keys($this->assertQueryCount([$valid->id, ...$ids], 2)));
    }
}
