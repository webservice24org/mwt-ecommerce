<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeReclamation as Cleanup;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\PrivateDerivativeInventory as Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

final class ImageDerivativeReclamationTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a6e-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.'/app/private/'.rtrim(Inventory::PREFIX, '/'), 0700, true);
        mkdir($this->temporaryStorage.'/framework', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        config(['app.maintenance.driver' => 'file']);
    }

    protected function tearDown(): void
    {
        $this->app->maintenanceMode()->deactivate();
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function derivative(string $letter, bool $old = true): string
    {
        $relative = Inventory::PREFIX.str_repeat($letter, 64).'.webp';
        $path = storage_path('app/private/'.$relative);
        self::assertTrue(copy(__DIR__.'/../../Unit/Media/fixtures/static.webp', $path));
        if ($old) {
            self::assertTrue(touch($path, time() - Inventory::MIN_AGE - 300));
        }

        return $relative;
    }

    private function reference(string $slot, ?string $path, string $status = 'ready'): void
    {
        DB::table('branding_image_derivatives')->insert([
            'slot' => $slot, 'version' => 'v1', 'profile' => 'card', 'source_path' => 'branding/header/test.png',
            'source_sha256' => str_repeat('a', 64), 'source_bytes' => 100, 'status' => $status,
            'derivative_path' => $path, 'updated_at' => now(),
        ]);
    }

    private function offline(): void
    {
        $this->app->maintenanceMode()->activate(['time' => time()]);
    }

    private function reviewedDigest(int $limit = 10): string
    {
        $digest = Cleanup::plan($limit)['plan_digest'];
        self::assertIsString($digest);

        return $digest;
    }

    public function test_read_only_inventory_counts_all_registries_shared_and_young_files(): void
    {
        $shared = $this->derivative('a');
        $orphan = $this->derivative('b');
        $this->derivative('c', false);
        $this->reference('header_logo', $shared);
        $this->reference('footer_logo', $shared, 'not_smaller');
        $plan = Cleanup::plan(10);
        self::assertSame(Cleanup::TABLES, array_keys($plan['registry']['modules']));
        self::assertSame(2, $plan['registry']['registry_rows']);
        self::assertSame(3, $plan['filesystem']['valid_files']);
        self::assertSame(1, $plan['filesystem']['shared_files']);
        self::assertSame(1, $plan['filesystem']['young_orphans']);
        self::assertSame(1, $plan['filesystem']['eligible_orphans']);
        self::assertFileExists(storage_path('app/private/'.$orphan));
        $this->assertDatabaseCount('branding_image_derivatives', 2);
    }

    public function test_reviewed_offline_batch_removes_only_unreferenced_old_files(): void
    {
        $first = $this->derivative('a');
        $second = $this->derivative('b');
        $protected = $this->derivative('c');
        $young = $this->derivative('d', false);
        $this->reference('header_logo', $protected);
        $original = storage_path('app/original.webp');
        self::assertNotFalse(file_put_contents($original, 'original bytes'));
        $this->offline();
        $digest = $this->reviewedDigest(1);
        $result = Cleanup::reclaim(1, $digest, true);
        self::assertSame(1, $result['deleted_files']);
        self::assertGreaterThan(0, $result['reclaimed_bytes']);
        self::assertFileDoesNotExist(storage_path('app/private/'.$first));
        foreach ([$second, $protected, $young] as $path) {
            self::assertFileExists(storage_path('app/private/'.$path));
        }
        self::assertSame('original bytes', file_get_contents($original));
        $this->assertDatabaseCount('branding_image_derivatives', 1);
    }

    public function test_new_reference_invalidates_reviewed_plan(): void
    {
        $path = $this->derivative('a');
        $digest = $this->reviewedDigest();
        $this->reference('header_logo', $path);
        $this->offline();
        try {
            Cleanup::reclaim(10, $digest, true);
            self::fail('Stale plan was accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('plan changed', $exception->getMessage());
        }
        self::assertFileExists(storage_path('app/private/'.$path));
    }

    public function test_invalid_and_missing_registry_references_block_reclamation(): void
    {
        $this->derivative('a');
        $this->reference('header_logo', '../original.webp');
        $this->reference('footer_logo', Inventory::PREFIX.str_repeat('b', 64).'.webp');
        $plan = Cleanup::plan(10);
        self::assertTrue($plan['reclamation_blocked']);
        self::assertNull($plan['plan_digest']);
        self::assertSame(1, $plan['registry']['invalid_references']);
        self::assertSame(1, $plan['filesystem']['missing_references']);
    }

    public function test_live_application_refuses_reclamation(): void
    {
        $this->derivative('a');
        $digest = $this->reviewedDigest();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('maintenance mode');
        Cleanup::reclaim(10, $digest, true);
    }

    public function test_enabled_queue_and_pending_work_refuse_reclamation(): void
    {
        $path = $this->derivative('a');
        $digest = $this->reviewedDigest();
        $this->offline();
        config(['image-derivatives.queue_enabled' => true]);
        ImageDerivativeQueue::enqueue(new ImageDerivativeWork('product', 6, 4));
        foreach ([true, false] as $enabled) {
            config(['image-derivatives.queue_enabled' => $enabled]);
            try {
                Cleanup::reclaim(10, $digest, true);
                self::fail('Unsafe cleanup accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString($enabled ? 'Disable every' : 'Drain the image queue', $exception->getMessage());
            }
        }
        self::assertFileExists(storage_path('app/private/'.$path));
    }

    public function test_command_requires_explicit_offline_confirmation(): void
    {
        $this->derivative('a');
        $this->artisan('media:derivative-cleanup', ['action' => 'reclaim', '--digest' => $this->reviewedDigest()])->assertExitCode(2);
    }
}
