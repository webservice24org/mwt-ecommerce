<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use App\Jobs\Media\OptimizeImageDerivativeJob;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** A database-backed dispatch token, not a cache lease. */
final class ImageDerivativeWorkLedger
{
    public const TABLE = 'image_derivative_work';

    public static function key(ImageDerivativeWork $work): string
    {
        $work->assertValid();

        return hash('sha256', $work->module.':'.$work->ownerId.':'.($work->parentId ?? 0));
    }

    public static function validToken(string $token): bool
    {
        return preg_match('/\A[a-f0-9]{32}\z/D', $token) === 1;
    }

    /** Queue insertion and token reservation commit together on the default DB. */
    public static function enqueue(ImageDerivativeWork $work, bool $recoverPending = false): bool
    {
        $key = self::key($work);

        return DB::transaction(function () use ($work, $key, $recoverPending): bool {
            $token = bin2hex(random_bytes(16));
            DB::table(self::TABLE)->upsert([[
                'work_key' => $key,
                'token' => $token,
                'state' => 'pending',
                'updated_at' => now(),
            ]], ['work_key'], ['work_key']);
            $row = DB::table(self::TABLE)->where('work_key', $key)->lockForUpdate()->first();
            if ($row === null) {
                throw new RuntimeException('Image work reservation unavailable.');
            }
            if ($row->token !== $token) {
                if ($row->state === 'pending' && ! $recoverPending) {
                    return false;
                }
                if ($row->state === 'pending' && DB::table('jobs')->where('queue', ImageDerivativeQueue::QUEUE)->exists()) {
                    throw new RuntimeException('Drain the dedicated queue before recovering pending work.');
                }
                DB::table(self::TABLE)->where('work_key', $key)->update([
                    'token' => $token,
                    'state' => 'pending',
                    'updated_at' => now(),
                ]);
            }
            // The caller's existing owner-save hook runs after commit. This second
            // transaction intentionally inserts the database job before its own commit.
            Bus::dispatch((new OptimizeImageDerivativeJob($work, $token))->beforeCommit());

            return true;
        }, 3);
    }

    /** @param callable(): array<string, string|array<string, string>> $refresh */
    public static function run(ImageDerivativeWork $work, string $token, callable $refresh): void
    {
        if (! self::validToken($token)) {
            throw new RuntimeException('Invalid image work token.');
        }
        $key = self::key($work);
        $failure = DB::transaction(function () use ($key, $token, $refresh): ?string {
            // A write acquires the row lock before any media owner locks. The
            // running state is never committed; crash/exception rolls it back.
            $claimed = DB::table(self::TABLE)->where('work_key', $key)->where('token', $token)
                ->where('state', 'pending')->update(['state' => 'running']);
            if ($claimed !== 1) {
                return null;
            }
            $results = $refresh();
            try {
                ImageDerivativeQueue::assertWorkerResult($results);
            } catch (RuntimeException $exception) {
                // Commit source-change revocations and fallback metadata before
                // reporting a retryable result to the queue worker.
                DB::table(self::TABLE)->where('work_key', $key)->update(['state' => 'pending', 'updated_at' => now()]);

                return $exception->getMessage();
            }
            DB::table(self::TABLE)->where('work_key', $key)->update(['state' => 'completed', 'updated_at' => now()]);

            return null;
        });
        if ($failure !== null) {
            throw new RuntimeException($failure);
        }
    }

    public static function fail(ImageDerivativeWork $work, string $token): void
    {
        if (! self::validToken($token)) {
            return;
        }
        DB::table(self::TABLE)->where('work_key', self::key($work))->where('token', $token)
            ->where('state', 'pending')->update(['state' => 'failed', 'updated_at' => now()]);
    }
}
