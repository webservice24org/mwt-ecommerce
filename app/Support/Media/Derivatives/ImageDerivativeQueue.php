<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use RuntimeException;

final class ImageDerivativeQueue
{
    public const CONNECTION = 'image-derivatives';

    public const QUEUE = 'image-derivatives';

    public const TIMEOUT = 600;

    public static function enabled(): bool
    {
        return config('image-derivatives.queue_enabled') === true;
    }

    public static function assertReady(): void
    {
        if (! self::enabled()) {
            throw new RuntimeException('Image derivative queue is disabled.');
        }
        if (config('queue.connections.image-derivatives.driver') !== 'database'
            || (int) config('queue.connections.image-derivatives.retry_after') <= self::TIMEOUT
            || config('queue.connections.image-derivatives.table') !== 'jobs'
            || config('queue.connections.image-derivatives.connection') !== null) {
            throw new RuntimeException('Image derivative database queue configuration is unsafe.');
        }
    }

    public static function enqueue(ImageDerivativeWork $work, bool $recoverPending = false): bool
    {
        self::assertReady();
        $work->assertValid();

        return ImageDerivativeWorkLedger::enqueue($work, $recoverPending);
    }

    /** @param array<string, string|array<string, string>> $results */
    public static function assertWorkerResult(array $results): void
    {
        if ($results === []) {
            throw new RuntimeException('Image derivative refresh returned no result.');
        }
        foreach ($results as $result) {
            if ($result === []) {
                throw new RuntimeException('Image derivative refresh returned an empty source result.');
            }
            foreach (is_array($result) ? $result : [$result] as $status) {
                if (! in_array($status, ['ready', 'source_size', 'unsupported_or_invalid', 'source_dimensions', 'animation_or_orientation', 'already_webp', 'decode_failed', 'not_smaller', 'source_path_rejected', 'source_unavailable', 'not_owned', 'owner_unavailable'], true)) {
                    // Never include a source path or image bytes in a job failure message.
                    throw new RuntimeException('Image derivative refresh did not complete.');
                }
            }
        }
    }
}
