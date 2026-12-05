<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Support\Media\Derivatives\ImageBackfillPlan as Plan;
use App\Support\Media\Derivatives\ImageBackfillRun as Run;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\ImageDerivativeWorkLedger as Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class ImageBackfillRunTest extends TestCase
{
    use RefreshDatabase;

    private function backfillPlanJson(): string
    {
        $rows = [];
        foreach ([900001, 900002, 900003] as $id) {
            $status = match ($id) {
                900001 => 'candidate',
                900002 => 'reconcile_only',
                default => 'no_candidate',
            };
            $rows[] = [
                'owner_id' => $id,
                'product_id' => 900000,
                'status' => $status,
                'potential_profile_records' => $id === 900001 ? 3 : 0,
                'existing_registry_rows' => $id === 900002 ? 2 : 0,
                'source_checks' => ['header_eligible' => $id === 900001 ? 1 : 0],
                'profiles' => ['thumbnail', 'card', 'detail'],
            ];
        }

        return json_encode([
            'schema' => 1,
            'phase' => '11.3D4A.6A',
            'status' => 'PASS',
            'mode' => 'read_only_plan',
            'baseline_matched' => 332,
            'all_selected_windows_complete' => true,
            'options' => ['module' => 'product', 'after' => 0, 'limit' => 3],
            'modules' => ['product' => [
                'owners' => $rows,
                'scanned_owners' => 3,
                'owner_statuses' => ['candidate' => 1, 'reconcile_only' => 1, 'no_candidate' => 1],
                'potential_profile_records' => 3,
                'complete_for_current_window' => true,
                'next_after' => null,
            ]],
        ], JSON_THROW_ON_ERROR);
    }

    private function createRun(): string
    {
        return Run::create(Plan::parse($this->backfillPlanJson()));
    }

    private function enableQueue(): void
    {
        config(['image-derivatives.queue_enabled' => true]);
    }

    public function test_import_is_idempotent_and_never_dispatches(): void
    {
        $id = $this->createRun();
        self::assertSame($id, $this->createRun());
        $this->assertDatabaseCount(Run::RUNS, 1);
        $this->assertDatabaseCount(Run::ITEMS, 2);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount(Ledger::TABLE, 0);
        $status = Run::status($id);
        self::assertSame(2, $status['counts']['planned']);
        self::assertSame(3, $status['estimated_profiles']);
        self::assertSame(3, $status['scanned_owners']);
    }

    public function test_bounded_dispatch_resumes_without_resubmission_and_consumes_real_jobs(): void
    {
        $this->enableQueue();
        $id = $this->createRun();
        self::assertSame(['queued' => 1, 'coalesced' => 0], Run::dispatch($id, 1));
        $this->assertDatabaseCount('jobs', 1);
        self::assertSame(1, Run::status($id)['counts']['planned']);
        $job = Queue::connection(ImageDerivativeQueue::CONNECTION)->pop(ImageDerivativeQueue::QUEUE);
        self::assertNotNull($job);
        $job->fire();
        self::assertSame(1, Run::status($id)['counts']['completed']);
        self::assertSame(['queued' => 1, 'coalesced' => 0], Run::dispatch($id, 25));
        self::assertSame(['queued' => 0, 'coalesced' => 0], Run::dispatch($id, 25));
        $job = Queue::connection(ImageDerivativeQueue::CONNECTION)->pop(ImageDerivativeQueue::QUEUE);
        self::assertNotNull($job);
        $job->fire();
        $status = Run::status($id);
        self::assertSame('completed', $status['status']);
        self::assertSame(2, $status['counts']['completed']);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_existing_pending_work_is_coalesced_and_failed_token_requires_attention(): void
    {
        $this->enableQueue();
        $work = new ImageDerivativeWork('product', 900001, 900000);
        self::assertTrue(ImageDerivativeQueue::enqueue($work));
        $id = $this->createRun();
        self::assertSame(['queued' => 1, 'coalesced' => 1], Run::dispatch($id, 25));
        $this->assertDatabaseCount('jobs', 2);
        $token = DB::table(Ledger::TABLE)->where('work_key', Ledger::key($work))->value('token');
        self::assertIsString($token);
        Ledger::fail($work, $token);
        $status = Run::status($id);
        self::assertSame(1, $status['counts']['failed']);
        self::assertSame(1, $status['counts']['submitted']);
        self::assertSame('failed', $status['attention_items'][0]['state']);
        self::assertTrue(ImageDerivativeQueue::enqueue($work));
        // Previously observed terminal failure is retained even after a new token.
        self::assertSame(1, Run::status($id)['counts']['failed']);
    }

    public function test_superseded_and_missing_tokens_never_count_as_completion(): void
    {
        $this->enableQueue();
        $id = $this->createRun();
        Run::dispatch($id, 25);
        $work = new ImageDerivativeWork('product', 900001, 900000);
        $token = DB::table(Ledger::TABLE)->where('work_key', Ledger::key($work))->value('token');
        self::assertIsString($token);
        Ledger::run($work, $token, static fn (): array => ['card' => 'ready']);
        ImageDerivativeQueue::enqueue($work);
        $other = new ImageDerivativeWork('product', 900002, 900000);
        DB::table(Ledger::TABLE)->where('work_key', Ledger::key($other))->delete();
        $status = Run::status($id);
        self::assertSame('attention_required', $status['status']);
        self::assertSame(1, $status['counts']['superseded']);
        self::assertSame(1, $status['counts']['missing']);
        self::assertSame(0, $status['counts']['completed']);
    }

    public function test_dispatch_rollback_keeps_items_planned_if_transport_fails(): void
    {
        $this->enableQueue();
        $id = $this->createRun();
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Synthetic transport failure.'));
        try {
            Run::dispatch($id, 25);
            self::fail('Dispatch failure swallowed.');
        } catch (RuntimeException) {
            self::assertSame(2, Run::status($id)['counts']['planned']);
            $this->assertDatabaseCount(Ledger::TABLE, 0);
            $this->assertDatabaseCount('jobs', 0);
        }
    }

    public function test_queue_disabled_and_invalid_batch_limits_refuse_dispatch(): void
    {
        $id = $this->createRun();
        try {
            Run::dispatch($id, 1);
            self::fail('Disabled queue accepted.');
        } catch (RuntimeException) {
            self::assertSame(2, Run::status($id)['counts']['planned']);
        }
        $this->enableQueue();
        $this->expectException(InvalidArgumentException::class);
        Run::dispatch($id, 26);
    }

    public function test_command_import_and_explicit_dispatch_confirmation(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'mwt-backfill-');
        self::assertIsString($path);
        try {
            file_put_contents($path, $this->backfillPlanJson());
            $id = Plan::parse($this->backfillPlanJson())->id;
            $this->artisan('media:backfill', ['action' => 'import', 'value' => $path])->assertSuccessful();
            $this->assertDatabaseCount('jobs', 0);
            $this->enableQueue();
            $this->artisan('media:backfill', ['action' => 'dispatch', 'value' => $id])->assertExitCode(2);
            $this->assertDatabaseCount('jobs', 0);
            $this->artisan('media:backfill', ['action' => 'dispatch', 'value' => $id, '--limit' => '1', '--confirm' => true])->assertSuccessful();
            $this->assertDatabaseCount('jobs', 1);
            $this->artisan('media:backfill', ['action' => 'status', 'value' => $id])->assertSuccessful();
        } finally {
            unlink($path);
        }
    }
}
