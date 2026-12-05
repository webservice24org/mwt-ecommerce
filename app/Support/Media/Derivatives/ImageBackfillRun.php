<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

/** One imported discovery window; dispatch remains explicit and bounded. */
final class ImageBackfillRun
{
    public const RUNS = 'image_backfill_runs';

    public const ITEMS = 'image_backfill_items';

    public const MAX_BATCH = 25;

    public static function create(ImageBackfillPlan $plan): string
    {
        DB::transaction(function () use ($plan): void {
            DB::table(self::RUNS)->upsert([[
                'id' => $plan->id,
                'window_complete' => $plan->complete,
                'scanned_owners' => $plan->scanned,
                'created_at' => now(),
            ]], ['id'], ['id']);
            self::lockRun($plan->id);
            if (DB::table(self::ITEMS)->where('run_id', $plan->id)->exists()) {
                return;
            }
            foreach ($plan->items as $item) {
                $work = $item['work'];
                DB::table(self::ITEMS)->insert([
                    'run_id' => $plan->id,
                    'work_key' => ImageDerivativeWorkLedger::key($work),
                    'module' => $work->module,
                    'owner_identity' => (string) $work->ownerId,
                    'parent_id' => $work->parentId,
                    'estimated_profiles' => $item['profiles'],
                    'state' => 'planned',
                    'updated_at' => now(),
                ]);
            }
        }, 3);

        return $plan->id;
    }

    /** @return array{queued: int, coalesced: int} */
    public static function dispatch(string $id, int $limit): array
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw new InvalidArgumentException('Batch limit must be 1–25.');
        }
        ImageDerivativeQueue::assertReady();

        return DB::transaction(function () use ($id, $limit): array {
            self::lockRun($id);
            $queued = 0;
            $coalesced = 0;
            $items = DB::table(self::ITEMS)->where('run_id', $id)->where('state', 'planned')
                ->orderBy('work_key')->limit($limit)->get();
            foreach ($items as $item) {
                $work = new ImageDerivativeWork($item->module, $item->module === 'branding' ? (string) $item->owner_identity : (int) $item->owner_identity,
                    $item->parent_id === null ? null : (int) $item->parent_id);
                if (ImageDerivativeWorkLedger::key($work) !== $item->work_key) {
                    throw new RuntimeException('Backfill work identity mismatch.');
                }
                // The ledger's nested transaction and job insertion share this outer transaction.
                if (ImageDerivativeQueue::enqueue($work)) {
                    $queued++;
                } else {
                    $coalesced++;
                }
                $token = DB::table(ImageDerivativeWorkLedger::TABLE)->where('work_key', $item->work_key)->value('token');
                if (! is_string($token) || ! ImageDerivativeWorkLedger::validToken($token)) {
                    throw new RuntimeException('Backfill reservation unavailable.');
                }
                DB::table(self::ITEMS)->where('id', $item->id)->update([
                    'token' => $token,
                    'state' => 'submitted',
                    'updated_at' => now(),
                ]);
            }

            return ['queued' => $queued, 'coalesced' => $coalesced];
        }, 3);
    }

    /** Pure status classification, without attributing a replacement token's outcome to old work. */
    public static function observedState(string $state, ?string $token, ?string $currentToken, ?string $currentState): string
    {
        if ($state !== 'submitted') {
            return $state;
        }
        if ($currentToken === null) {
            return 'missing';
        }
        if ($token === null || ! hash_equals($token, $currentToken)) {
            return 'superseded';
        }

        return match ($currentState) {
            'pending', 'running' => 'submitted',
            'completed', 'failed' => $currentState,
            default => 'unknown',
        };
    }

    /** @return array<string, mixed> */
    public static function status(string $id): array
    {
        return DB::transaction(function () use ($id): array {
            $run = self::lockRun($id);
            $items = DB::table(self::ITEMS.' as item')->leftJoin(ImageDerivativeWorkLedger::TABLE.' as ledger', 'item.work_key', '=', 'ledger.work_key')
                ->where('item.run_id', $id)->select('item.*', 'ledger.token as ledger_token', 'ledger.state as ledger_state')->orderBy('item.id')->get();
            $counts = array_fill_keys(['planned', 'submitted', 'completed', 'failed', 'superseded', 'missing', 'unknown'], 0);
            $modules = [];
            $attention = [];
            $profiles = 0;
            foreach ($items as $item) {
                $state = self::observedState($item->state, $item->token, $item->ledger_token, $item->ledger_state);
                if (! isset($counts[$state])) {
                    throw new RuntimeException('Unknown backfill state.');
                }
                // Freeze observed terminal results; never silently infer completion for a superseded token.
                if ($state !== $item->state) {
                    DB::table(self::ITEMS)->where('id', $item->id)->update(['state' => $state, 'updated_at' => now()]);
                }
                $counts[$state]++;
                $modules[$item->module] ??= array_fill_keys(array_keys($counts), 0);
                $modules[$item->module][$state]++;
                $profiles += (int) $item->estimated_profiles;
                if (in_array($state, ['failed', 'superseded', 'missing', 'unknown'], true)) {
                    $attention[] = ['module' => $item->module, 'owner' => $item->owner_identity, 'parent_id' => $item->parent_id, 'state' => $state];
                }
            }
            $total = count($items);
            $remaining = $counts['planned'] + $counts['submitted'];

            return [
                'schema' => 1,
                'run_id' => $id,
                'status' => $remaining > 0 ? 'in_progress' : ($attention === [] ? 'completed' : 'attention_required'),
                'window_complete' => (bool) $run->window_complete,
                'scanned_owners' => (int) $run->scanned_owners,
                'total_items' => $total,
                'estimated_profiles' => $profiles,
                'counts' => $counts,
                'settled_items' => $total - $remaining,
                'modules' => $modules,
                'attention_items' => $attention,
                'dedicated_queue_rows' => DB::table('jobs')->where('queue', ImageDerivativeQueue::QUEUE)->count(),
                'limitations' => ['Completed means refresh settled, not that every profile produced WebP.', 'Progress is an observed ledger snapshot; superseded or missing tokens require review.', 'Queue count includes other runs and single-owner jobs.'],
            ];
        }, 3);
    }

    private static function lockRun(string $id): stdClass
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $id) !== 1) {
            throw new InvalidArgumentException('Invalid run ID.');
        }
        $run = DB::table(self::RUNS)->where('id', $id)->lockForUpdate()->first();
        if ($run === null) {
            throw new RuntimeException('Backfill run not found.');
        }

        return $run;
    }
}
