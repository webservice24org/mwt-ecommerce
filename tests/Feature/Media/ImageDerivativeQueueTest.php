<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Actions\UploadProductImageAction;
use App\Domain\Catalog\Data\CreateProductImageData;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Jobs\Media\OptimizeImageDerivativeJob;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class ImageDerivativeQueueTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a6b-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config([
            'image-derivatives.queue_enabled' => true,
            'image-derivatives.product_upload_enabled' => false,
        ]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function queuedJob(ImageDerivativeWork $work): OptimizeImageDerivativeJob
    {
        Queue::fake();
        self::assertTrue(ImageDerivativeQueue::enqueue($work));
        $job = Queue::pushed(OptimizeImageDerivativeJob::class)->last();
        self::assertInstanceOf(OptimizeImageDerivativeJob::class, $job);

        return $job;
    }

    private function fixture(): string
    {
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);

        return $bytes;
    }

    public function test_explicit_queue_uses_dedicated_database_connection_and_scalar_work(): void
    {
        Queue::fake();
        $work = new ImageDerivativeWork('product', 6, 4);
        ImageDerivativeQueue::enqueue($work);
        Queue::assertPushed(OptimizeImageDerivativeJob::class, static function (OptimizeImageDerivativeJob $job) use ($work): bool {
            return $job->work === $work && $job->connection === 'image-derivatives'
                && $job->queue === 'image-derivatives' && $job->afterCommit === false
                && $job->tries === 3 && $job->timeout === 600;
        });
        self::assertSame('database', config('queue.connections.image-derivatives.driver'));
        self::assertGreaterThan(600, config('queue.connections.image-derivatives.retry_after'));
    }

    public function test_product_upload_is_opt_in_and_dispatches_only_after_commit(): void
    {
        Queue::fake();
        $product = Product::factory()->create();
        $action = app(UploadProductImageAction::class);
        $action->execute($product, new CreateProductImageData(UploadedFile::fake()->createWithContent('first.png', $this->fixture()), null));
        Queue::assertNothingPushed();
        config(['image-derivatives.product_upload_enabled' => true]);
        $image = $action->execute($product, new CreateProductImageData(UploadedFile::fake()->createWithContent('second.png', $this->fixture()), null));
        Queue::assertPushed(OptimizeImageDerivativeJob::class, static fn (OptimizeImageDerivativeJob $job): bool => $job->work->module === 'product'
            && $job->work->ownerId === $image->id && $job->work->parentId === $product->id);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
        Storage::disk('public')->assertExists($image->path);
    }

    public function test_rolled_back_upload_bridge_does_not_enqueue(): void
    {
        Queue::fake();
        config(['image-derivatives.product_upload_enabled' => true]);
        DB::beginTransaction();
        try {
            app(ProductImageDerivativeLifecycle::class)->afterUpload(4, 6);
            Queue::assertNothingPushed();
        } finally {
            DB::rollBack();
        }
        Queue::assertNothingPushed();
    }

    public function test_worker_resolves_current_owned_source_and_preserves_original(): void
    {
        $encoder = app(ImageDerivativeEncoder::class);
        self::assertTrue($encoder->available(), 'GD is required for queue acceptance.');
        $product = Product::factory()->create();
        $other = Product::factory()->create();
        $path = "catalog/products/{$product->id}/images/alpha.png";
        Storage::disk('public')->put($path, $this->fixture());
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $path]);
        ($this->queuedJob(new ImageDerivativeWork('product', $image->id, $other->id)))->handle($encoder);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
        $job = $this->queuedJob(new ImageDerivativeWork('product', $image->id, $product->id));
        $job->handle($encoder);
        $this->assertDatabaseHas(ProductImageDerivativeLifecycle::TABLE, ['product_image_id' => $image->id, 'profile' => 'thumbnail', 'status' => 'ready']);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 3);
        self::assertSame($this->fixture(), Storage::disk('public')->get($path));
        $image->delete();
        $this->queuedJob(new ImageDerivativeWork('product', $image->id, $product->id))->handle($encoder);
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
    }

    public function test_missing_owners_in_all_numeric_modules_are_safe_no_ops(): void
    {
        $encoder = app(ImageDerivativeEncoder::class);
        foreach (['product', 'banner', 'hero', 'section'] as $module) {
            ($this->queuedJob(new ImageDerivativeWork($module, 999999, 999999)))->handle($encoder);
        }
        foreach (['category', 'brand', 'classic_page', 'product_description'] as $module) {
            ($this->queuedJob(new ImageDerivativeWork($module, 999999)))->handle($encoder);
        }
        $this->assertDatabaseCount(ProductImageDerivativeLifecycle::TABLE, 0);
        $this->assertDatabaseCount('classic_page_image_derivatives', 0);
        $this->assertDatabaseCount('hero_image_derivatives', 0);
    }

    public function test_disabled_and_misconfigured_transport_refuses_dispatch(): void
    {
        Queue::fake();
        $work = new ImageDerivativeWork('branding', 'header_logo');
        foreach ([['image-derivatives.queue_enabled' => false], ['image-derivatives.queue_enabled' => true, 'queue.connections.image-derivatives.retry_after' => 600]] as $settings) {
            config($settings);
            try {
                ImageDerivativeQueue::enqueue($work);
                self::fail('Unsafe queue accepted.');
            } catch (RuntimeException) {
                Queue::assertNothingPushed();
            }
        }
    }

    public function test_local_command_rejects_invalid_work_and_queues_valid_work(): void
    {
        Queue::fake();
        $this->artisan('media:queue-derivative', ['module' => 'product', 'owner' => '6'])->assertFailed();
        $this->artisan('media:queue-derivative', ['module' => 'branding', 'owner' => '../photo.png'])->assertFailed();
        Queue::assertNothingPushed();
        $this->artisan('media:queue-derivative', ['module' => 'branding', 'owner' => 'header_logo'])->assertSuccessful();
        Queue::assertPushed(OptimizeImageDerivativeJob::class, static fn (OptimizeImageDerivativeJob $job): bool => $job->work->module === 'branding'
            && $job->work->ownerId === 'header_logo' && $job->work->parentId === null);
    }
}
