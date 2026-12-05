<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Actions\DeleteProductAction;
use App\Domain\Catalog\Actions\DeleteProductImageAction;
use App\Domain\Catalog\Actions\UpdateProductImageAction;
use App\Domain\Catalog\Actions\UploadProductImageAction;
use App\Domain\Catalog\Data\CreateProductImageData;
use App\Domain\Catalog\Data\UpdateProductImageData;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Domain\Catalog\Services\ProductImageDerivativeSource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ProductImageDerivativeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a3-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.product_upload_enabled' => false]);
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
        $path = "catalog/products/{$product->id}/images/{$name}";
        Storage::disk('public')->put($path, $this->fixture($name));

        return ProductImage::factory()->create(['product_id' => $product->id, 'path' => $path]);
    }

    private function lifecycle(): ProductImageDerivativeLifecycle
    {
        return app(ProductImageDerivativeLifecycle::class);
    }

    public function test_owned_original_produces_private_content_bound_metadata_and_repeat_is_safe(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for D4A.3 acceptance.');
        $product = Product::factory()->create();
        $image = $this->image($product);
        $original = $this->fixture();
        $first = $this->lifecycle()->refresh($product->id, $image->id);
        self::assertSame('ready', $first['thumbnail']);
        $row = DB::table(ProductImageDerivativeLifecycle::TABLE)->where('product_image_id', $image->id)->where('profile', 'thumbnail')->first();
        self::assertNotNull($row);
        self::assertSame($image->path, $row->source_path);
        self::assertSame(hash('sha256', $original), $row->source_sha256);
        self::assertSame(320, (int) $row->width);
        self::assertSame(160, (int) $row->height);
        self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
        Storage::disk('public')->assertMissing($row->derivative_path);
        self::assertSame($first, $this->lifecycle()->refresh($product->id, $image->id));
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
        $this->assertDatabaseHas(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $image->id, 'profile' => 'thumbnail', 'derivative_path' => $row->derivative_path]);
        self::assertSame($original, Storage::disk('public')->get($image->path));
    }

    public function test_wrong_owner_and_untrusted_paths_never_generate_metadata(): void
    {
        $owner = Product::factory()->create();
        $other = Product::factory()->create();
        $image = $this->image($owner);
        self::assertSame(['source' => 'not_owned'], $this->lifecycle()->refresh($other->id, $image->id));
        foreach ([$image->path, 'editor/images/tmp/x.png', 'customer/avatar.png', "catalog/products/{$other->id}/images/../x.png", 'https://example.com/a.png'] as $path) {
            self::assertNull(app(ProductImageDerivativeSource::class)->read($other->id, $path));
        }
        $image->update(['path' => "catalog/products/{$other->id}/images/x.png"]);
        Storage::disk('public')->put($image->path, $this->fixture());
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($owner->id, $image->id));
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
        self::assertDirectoryDoesNotExist(storage_path('app/private/mwt-image-derivatives-v1'));
    }

    public function test_fallback_and_missing_original_revoke_old_metadata(): void
    {
        $product = Product::factory()->create();
        $image = $this->image($product, 'oriented.jpg');
        $statuses = $this->lifecycle()->refresh($product->id, $image->id);
        self::assertSame(array_fill_keys(['thumbnail', 'card', 'detail'], 'animation_or_orientation'), $statuses);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
        $this->assertDatabaseHas(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $image->id, 'status' => 'animation_or_orientation', 'derivative_path' => null]);
        Storage::disk('public')->delete($image->path);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($product->id, $image->id));
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
    }

    public function test_source_change_refreshes_digest_and_does_not_reuse_stale_metadata(): void
    {
        $product = Product::factory()->create();
        $image = $this->image($product);
        $this->lifecycle()->refresh($product->id, $image->id);
        $newPath = "catalog/products/{$product->id}/images/photo.jpg";
        Storage::disk('public')->put($newPath, $this->fixture('photo.jpg'));
        $image->update(['path' => $newPath]);
        $this->lifecycle()->refresh($product->id, $image->id);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
        $this->assertDatabaseMissing(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $image->id, 'source_sha256' => hash('sha256', $this->fixture())]);
        $this->assertDatabaseHas(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $image->id, 'source_path' => $newPath, 'source_sha256' => hash('sha256', $this->fixture('photo.jpg'))]);
    }

    public function test_alt_edit_preserves_registry_and_deletion_revokes_metadata(): void
    {
        $product = Product::factory()->create();
        $first = $this->image($product, 'oriented.jpg');
        $second = $this->image($product, 'alpha.png');
        $this->lifecycle()->refresh($product->id, $first->id);
        $this->lifecycle()->refresh($product->id, $second->id);
        app(UpdateProductImageAction::class)->execute($product, $first, new UpdateProductImageData('New alt'));
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 6);
        app(DeleteProductImageAction::class)->execute($product, $first);
        $this->assertDatabaseMissing(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $first->id]);
        Storage::disk('public')->assertMissing($first->path);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
        app(DeleteProductAction::class)->execute($product->fresh());
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
        Storage::disk('public')->assertMissing($second->path);
    }

    public function test_upload_bridge_is_opt_in_and_uses_committed_image_id(): void
    {
        $product = Product::factory()->create();
        $action = app(UploadProductImageAction::class);
        $first = $action->execute($product, new CreateProductImageData(UploadedFile::fake()->createWithContent('first.png', $this->fixture()), null));
        $this->assertDatabaseMissing(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $first->id]);
        config(['image-derivatives.product_upload_enabled' => true]);
        $second = $action->execute($product, new CreateProductImageData(UploadedFile::fake()->createWithContent('second.png', $this->fixture()), null));
        $this->assertDatabaseHas(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $second->id, 'profile' => 'thumbnail', 'status' => 'ready']);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
        Storage::disk('public')->assertExists($first->path);
        Storage::disk('public')->assertExists($second->path);
    }

    public function test_outer_rollback_does_not_register_derivatives(): void
    {
        $product = Product::factory()->create();
        $image = $this->image($product);
        config(['image-derivatives.product_upload_enabled' => true]);
        DB::beginTransaction();
        try {
            $this->lifecycle()->afterUpload($product->id, $image->id);
            $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
        self::assertDirectoryDoesNotExist(storage_path('app/private/mwt-image-derivatives-v1'));
    }
}
