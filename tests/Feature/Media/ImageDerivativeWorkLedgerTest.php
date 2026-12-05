<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Jobs\Media\OptimizeImageDerivativeJob;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\ImageDerivativeWorkLedger as Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

final class ImageDerivativeWorkLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['image-derivatives.queue_enabled' => true]);
    }

    private function work(): ImageDerivativeWork
    {
        return new ImageDerivativeWork('product', 6, 4);
    }

    private function token(ImageDerivativeWork $work): string
    {
        $token = DB::table(Ledger::TABLE)->where('work_key', Ledger::key($work))->value('token');
        self::assertIsString($token);

        return $token;
    }

    public function test_actual_database_dispatch_coalesces_and_rolls_back_with_reservation(): void
    {
        $work = $this->work();
        DB::beginTransaction();
        try {
            self::assertTrue(ImageDerivativeQueue::enqueue($work));
            self::assertFalse(ImageDerivativeQueue::enqueue($work));
            $this->assertDatabaseCount(Ledger::TABLE, 1);
            $this->assertDatabaseCount('jobs', 1);
            $this->assertDatabaseHas('jobs', ['queue' => ImageDerivativeQueue::QUEUE]);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount(Ledger::TABLE, 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_real_database_job_is_consumed_and_completed(): void
    {
        $work = new ImageDerivativeWork('product', 999999, 999999);
        self::assertTrue(ImageDerivativeQueue::enqueue($work));
        $token = $this->token($work);
        $job = Queue::connection(ImageDerivativeQueue::CONNECTION)->pop(ImageDerivativeQueue::QUEUE);
        self::assertNotNull($job);
        $job->fire();
        $this->assertDatabaseHas(Ledger::TABLE, ['token' => $token, 'state' => 'completed']);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_same_token_redelivery_is_no_op_and_new_request_replaces_token(): void
    {
        Queue::fake();
        $work = $this->work();
        self::assertTrue(ImageDerivativeQueue::enqueue($work));
        $first = $this->token($work);
        $calls = 0;
        $refresh = static function () use (&$calls): array {
            $calls++;

            return ['card' => 'ready'];
        };
        Ledger::run($work, $first, $refresh);
        Ledger::run($work, $first, $refresh);
        self::assertSame(1, $calls);
        self::assertTrue(ImageDerivativeQueue::enqueue($work));
        $second = $this->token($work);
        self::assertNotSame($first, $second);
        Ledger::run($work, $first, $refresh);
        Ledger::fail($work, $first);
        $this->assertDatabaseHas(Ledger::TABLE, ['token' => $second, 'state' => 'pending']);
        Ledger::run($work, $second, $refresh);
        self::assertSame(2, $calls);
        $this->assertDatabaseHas(Ledger::TABLE, ['token' => $second, 'state' => 'completed']);
        Queue::assertPushed(OptimizeImageDerivativeJob::class, 2);
    }

    public function test_retryable_result_and_exception_preserve_pending_token(): void
    {
        Queue::fake();
        $work = $this->work();
        ImageDerivativeQueue::enqueue($work);
        $token = $this->token($work);
        foreach ([static fn (): array => ['source' => 'source_changed'], static function (): array {
            throw new RuntimeException('Synthetic worker failure.');
        }] as $refresh) {
            try {
                Ledger::run($work, $token, $refresh);
                self::fail('Worker failure was swallowed.');
            } catch (RuntimeException) {
                $this->assertDatabaseHas(Ledger::TABLE, ['token' => $token, 'state' => 'pending']);
            }
        }
        Ledger::run($work, $token, static fn (): array => ['card' => 'not_smaller']);
        $this->assertDatabaseHas(Ledger::TABLE, ['token' => $token, 'state' => 'completed']);
    }

    public function test_final_failure_releases_work_for_explicit_new_request(): void
    {
        Queue::fake();
        $work = $this->work();
        ImageDerivativeQueue::enqueue($work);
        $token = $this->token($work);
        $job = new OptimizeImageDerivativeJob($work, $token);
        self::assertSame(3, $job->tries);
        self::assertSame([30, 120], $job->backoff);
        $job->failed(new RuntimeException('Synthetic exhausted attempts.'));
        $this->assertDatabaseHas(Ledger::TABLE, ['token' => $token, 'state' => 'failed']);
        self::assertTrue(ImageDerivativeQueue::enqueue($work));
        self::assertNotSame($token, $this->token($work));
    }

    public function test_pending_recovery_refuses_nonempty_queue_and_supersedes_stranded_token(): void
    {
        $work = $this->work();
        ImageDerivativeQueue::enqueue($work);
        $token = $this->token($work);
        try {
            ImageDerivativeQueue::enqueue($work, true);
            self::fail('Recovery accepted a nonempty queue.');
        } catch (RuntimeException) {
            self::assertSame($token, $this->token($work));
        }
        // Simulate a lost queue row in the isolated test database only.
        DB::table('jobs')->where('queue', ImageDerivativeQueue::QUEUE)->delete();
        self::assertTrue(ImageDerivativeQueue::enqueue($work, true));
        self::assertNotSame($token, $this->token($work));
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_transport_failure_rolls_back_reservation(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Synthetic transport failure.'));
        try {
            ImageDerivativeQueue::enqueue($this->work());
            self::fail('Dispatch failure swallowed.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount(Ledger::TABLE, 0);
            $this->assertDatabaseCount('jobs', 0);
        }
    }

    public function test_identity_isolation_and_invalid_token_rejection(): void
    {
        Queue::fake();
        $work = $this->work();
        $other = new ImageDerivativeWork('product', 6, 5);
        ImageDerivativeQueue::enqueue($work);
        ImageDerivativeQueue::enqueue($other);
        self::assertNotSame(Ledger::key($work), Ledger::key($other));
        Ledger::run($other, $this->token($work), static function (): array {
            self::fail('Cross-owner token executed.');
        });
        $this->expectException(RuntimeException::class);
        Ledger::run($work, '../invalid', static fn (): array => ['card' => 'ready']);
    }
}
