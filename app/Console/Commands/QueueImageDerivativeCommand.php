<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

final class QueueImageDerivativeCommand extends Command
{
    protected $signature = 'media:queue-derivative {module} {owner} {--parent= : Product or page ID for parent-bound work} {--recover-pending : Recover one stranded owner after stopping workers and draining the queue}';

    protected $description = 'Queue one private image derivative refresh for a saved owner (local/testing only).';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Single-owner smoke command is restricted to local/testing.');

            return self::FAILURE;
        }
        $module = $this->argument('module');
        $owner = $this->argument('owner');
        $parent = $this->option('parent');
        if (! is_string($module) || ! is_string($owner) || ($parent !== null && ! is_string($parent))) {
            $this->error('Invalid work arguments.');

            return self::INVALID;
        }
        try {
            $id = $module === 'branding' ? $owner : $this->positiveId($owner);
            $parentId = $parent === null ? null : $this->positiveId($parent);
            $queued = ImageDerivativeQueue::enqueue(new ImageDerivativeWork($module, $id, $parentId), $this->option('recover-pending') === true);
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Image derivative job was not queued. Check arguments, queue configuration and application log.');

            return self::FAILURE;
        }
        $this->info($queued
            ? 'Queued one private image derivative refresh. No image has been optimized by this command.'
            : 'An image derivative refresh is already pending. No duplicate job was queued.');

        return self::SUCCESS;
    }

    private function positiveId(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || (string) $id !== $value) {
            throw new InvalidArgumentException('Expected a canonical positive integer ID.');
        }

        return $id;
    }
}
