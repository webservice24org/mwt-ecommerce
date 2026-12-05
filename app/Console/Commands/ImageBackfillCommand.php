<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Media\Derivatives\ImageBackfillPlan;
use App\Support\Media\Derivatives\ImageBackfillRun;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

final class ImageBackfillCommand extends Command
{
    protected $signature = 'media:backfill {action : import, dispatch or status} {value : Discovery JSON path or run ID} {--limit=10 : Maximum items to dispatch, 1–25} {--confirm : Explicitly authorize dispatch}';

    protected $description = 'Import, submit or inspect a bounded private image backfill run (local/testing only).';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Backfill is restricted to local/testing.');

            return self::FAILURE;
        }
        $action = $this->argument('action');
        $value = $this->argument('value');
        if (! is_string($action) || ! is_string($value)) {
            return self::INVALID;
        }
        try {
            if ($action === 'import') {
                $path = realpath($value);
                if ($path === false || ! is_file($path)) {
                    throw new InvalidArgumentException('Expected a local discovery JSON file.');
                }
                $json = file_get_contents($path, false, null, 0, ImageBackfillPlan::MAX_BYTES + 1);
                if ($json === false) {
                    throw new InvalidArgumentException('Cannot read discovery JSON.');
                }
                $id = ImageBackfillRun::create(ImageBackfillPlan::parse($json));
                $result = ImageBackfillRun::status($id);
            } elseif ($action === 'dispatch') {
                $limit = $this->option('limit');
                if ($this->option('confirm') !== true || ! is_string($limit) || preg_match('/\A(?:[1-9]|1[0-9]|2[0-5])\z/D', $limit) !== 1) {
                    throw new InvalidArgumentException('Dispatch requires --confirm and a limit of 1–25.');
                }
                $result = ImageBackfillRun::dispatch($value, (int) $limit) + ImageBackfillRun::status($value);
            } elseif ($action === 'status') {
                $result = ImageBackfillRun::status($value);
            } else {
                throw new InvalidArgumentException('Unknown backfill action.');
            }
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Backfill action failed. Inspect the local log and current run status before retrying.');

            return self::FAILURE;
        }
    }
}
