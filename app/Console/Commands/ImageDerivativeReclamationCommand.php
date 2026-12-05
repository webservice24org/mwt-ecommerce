<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Media\Derivatives\ImageDerivativeReclamation;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class ImageDerivativeReclamationCommand extends Command
{
    protected $signature = 'media:derivative-cleanup {action : plan or reclaim} {--limit=10 : Maximum deletions, 1–25} {--digest= : Reviewed plan digest} {--offline-confirm : Confirm every writer is stopped and a backup exists}';

    protected $description = 'Inspect or reclaim bounded unreferenced private image derivatives (local/testing only).';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Derivative cleanup is restricted to local/testing.');

            return self::FAILURE;
        }
        $action = $this->argument('action');
        $limit = $this->option('limit');
        $digest = $this->option('digest');
        if (! is_string($limit) || preg_match('/\A(?:[1-9]|1[0-9]|2[0-5])\z/D', $limit) !== 1) {
            $this->error('Limit must be 1–25.');

            return self::INVALID;
        }
        try {
            if ($action === 'plan') {
                $result = ImageDerivativeReclamation::plan((int) $limit);
            } elseif ($action === 'reclaim' && is_string($digest) && $this->option('offline-confirm') === true) {
                $result = ImageDerivativeReclamation::reclaim((int) $limit, $digest, true);
            } else {
                $this->error('Use plan, or reclaim with --digest and --offline-confirm.');

                return self::INVALID;
            }
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            report($exception);
            $this->error('Derivative cleanup refused or stopped. Inspect the local log and generate a fresh plan.');

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Derivative cleanup failed. Inspect the local log and generate a fresh plan.');

            return self::FAILURE;
        }
    }
}
