<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Offline-only reclamation. The operator must stop every writer before invoking reclaim. */
final class ImageDerivativeReclamation
{
    public const TABLES = [
        'product_image_derivatives',
        'category_image_derivatives',
        'brand_image_derivatives',
        'branding_image_derivatives',
        'promotional_banner_derivatives',
        'hero_image_derivatives',
        'section_image_derivatives',
        'classic_page_image_derivatives',
        'product_description_image_derivatives',
    ];

    public const MAX_ROWS = 50000;

    private const FLAGS = [
        'queue_enabled', 'classic_page_upload_enabled', 'product_description_upload_enabled',
        'section_upload_enabled', 'hero_upload_enabled', 'banner_upload_enabled',
        'branding_upload_enabled', 'catalog_upload_enabled', 'product_upload_enabled',
    ];

    /** @return array{references: array<string, int>, registry_rows: int, invalid_references: int, ready_without_reference: int, modules: array<string, array{rows: int, statuses: array<string, int>}>} */
    private static function registry(): array
    {
        $references = [];
        $total = 0;
        $invalid = 0;
        $readyWithout = 0;
        $modules = [];
        foreach (self::TABLES as $table) {
            $rows = DB::table($table)->limit(self::MAX_ROWS - $total + 1)->get(['status', 'derivative_path']);
            $total += $rows->count();
            if ($total > self::MAX_ROWS) {
                throw new RuntimeException('Derivative registry exceeds the supported row limit.');
            }
            $statuses = [];
            foreach ($rows as $row) {
                $status = is_string($row->status) ? $row->status : 'unknown';
                $statuses[$status] = ($statuses[$status] ?? 0) + 1;
                $path = $row->derivative_path;
                if ($path === null) {
                    $readyWithout += $status === 'ready' ? 1 : 0;
                } elseif (! is_string($path) || ! PrivateDerivativeInventory::validReference($path)) {
                    $invalid++;
                } else {
                    // Protect every registry reference, irrespective of status or version.
                    $references[$path] = ($references[$path] ?? 0) + 1;
                }
            }
            ksort($statuses);
            $modules[$table] = ['rows' => $rows->count(), 'statuses' => $statuses];
        }

        return ['references' => $references, 'registry_rows' => $total, 'invalid_references' => $invalid, 'ready_without_reference' => $readyWithout, 'modules' => $modules];
    }

    /** @return array<string, mixed> */
    public static function plan(int $limit): array
    {
        $registry = self::registry();
        $files = PrivateDerivativeInventory::scan(storage_path(), $registry['references'], $limit, time());
        unset($registry['references']);
        $blocked = $registry['invalid_references'] > 0 || $registry['ready_without_reference'] > 0
            || $files['missing_references'] > 0 || $files['unavailable_references'] > 0;
        $digest = $blocked ? null : hash('sha256', json_encode([$limit, PrivateDerivativeInventory::MIN_AGE, $files['candidates']], JSON_THROW_ON_ERROR));

        return [
            'schema' => 1, 'mode' => 'read_only_plan', 'limit' => $limit,
            'minimum_age_seconds' => PrivateDerivativeInventory::MIN_AGE,
            'reclamation_blocked' => $blocked, 'plan_digest' => $digest,
            'registry' => $registry, 'filesystem' => $files,
            'limitations' => ['Advisory inventory, not a live consistency guarantee.', 'WebP header checks are not a full decode or registry integrity audit.', 'Reclamation requires all writers stopped and maintenance mode.'],
        ];
    }

    public static function assertOffline(): void
    {
        if (! app()->environment('local', 'testing') || ! app()->isDownForMaintenance()) {
            throw new RuntimeException('Reclamation requires local/testing maintenance mode.');
        }
        foreach (self::FLAGS as $flag) {
            if (config('image-derivatives.'.$flag) !== false) {
                throw new RuntimeException('Disable every image optimization flag before reclamation.');
            }
        }
        if (config('queue.connections.image-derivatives.driver') !== 'database'
            || config('queue.connections.image-derivatives.connection') !== null
            || config('queue.connections.image-derivatives.table') !== 'jobs'
            || config('queue.connections.image-derivatives.queue') !== ImageDerivativeQueue::QUEUE) {
            throw new RuntimeException('Dedicated queue configuration is unsafe.');
        }
        if (DB::table('jobs')->where('queue', ImageDerivativeQueue::QUEUE)->exists()
            || DB::table(ImageDerivativeWorkLedger::TABLE)->whereNotIn('state', ['completed', 'failed'])->exists()) {
            throw new RuntimeException('Drain the image queue and resolve pending work before reclamation.');
        }
    }

    /** @return array{schema: int, mode: string, deleted_files: int, reclaimed_bytes: int} */
    public static function reclaim(int $limit, string $digest, bool $offlineConfirmed): array
    {
        if (! $offlineConfirmed || preg_match('/\A[a-f0-9]{64}\z/D', $digest) !== 1) {
            throw new RuntimeException('Reclamation requires the reviewed plan digest and offline confirmation.');
        }
        self::assertOffline();
        // The digest is recomputed server-side; no supplied path is ever used.
        $registry = self::registry();
        $files = PrivateDerivativeInventory::scan(storage_path(), $registry['references'], $limit, time());
        if ($registry['invalid_references'] > 0 || $registry['ready_without_reference'] > 0
            || $files['missing_references'] > 0 || $files['unavailable_references'] > 0
            || hash('sha256', json_encode([$limit, PrivateDerivativeInventory::MIN_AGE, $files['candidates']], JSON_THROW_ON_ERROR)) !== $digest) {
            throw new RuntimeException('Reclamation plan changed or is blocked.');
        }
        $deleted = 0;
        $bytes = 0;
        foreach ($files['candidates'] as $candidate) {
            self::assertOffline();
            $directory = PrivateDerivativeInventory::directory(storage_path());
            $name = $candidate['name'];
            $path = PrivateDerivativeInventory::PREFIX.$name;
            foreach (self::TABLES as $table) {
                if (DB::table($table)->where('derivative_path', $path)->exists()) {
                    throw new RuntimeException('A derivative acquired a registry reference; stop and replan.');
                }
            }
            $expected = $candidate;
            unset($expected['name']);
            if ($directory === null || PrivateDerivativeInventory::inspect($directory, $name) !== $expected
                || $candidate['mtime'] > time() - PrivateDerivativeInventory::MIN_AGE) {
                throw new RuntimeException('A derivative changed; stop and replan.');
            }
            if (! @unlink($directory.DIRECTORY_SEPARATOR.$name)) {
                throw new RuntimeException('Reclamation stopped after a filesystem failure. Inspect a new plan.');
            }
            $deleted++;
            $bytes += $candidate['bytes'];
        }

        return ['schema' => 1, 'mode' => 'reclaimed', 'deleted_files' => $deleted, 'reclaimed_bytes' => $bytes];
    }
}
