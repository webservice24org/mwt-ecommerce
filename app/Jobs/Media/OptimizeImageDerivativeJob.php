<?php

declare(strict_types=1);

namespace App\Jobs\Media;

use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\ImageDerivativeWorkLedger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

final class OptimizeImageDerivativeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = ImageDerivativeQueue::TIMEOUT;

    public bool $failOnTimeout = false;

    /** @var list<int> */
    public array $backoff = [30, 120];

    // Default supports safe refusal of pre-ledger serialized jobs.
    public string $token = '';

    public function __construct(public readonly ImageDerivativeWork $work, string $token)
    {
        if (! ImageDerivativeWorkLedger::validToken($token)) {
            throw new RuntimeException('Invalid image work token.');
        }
        $this->token = $token;
        $this->onConnection(ImageDerivativeQueue::CONNECTION);
        $this->onQueue(ImageDerivativeQueue::QUEUE);
        $this->afterCommit();
    }

    public function handle(ImageDerivativeEncoder $encoder): void
    {
        ImageDerivativeQueue::assertReady();
        $this->work->assertValid();
        ImageDerivativeWorkLedger::run($this->work, $this->token, function () use ($encoder): array {
            if (! $encoder->available()) {
                throw new RuntimeException('Image derivative worker requires GD JPEG, PNG and WebP support.');
            }

            return $this->work->refresh();
        });
    }

    public function failed(?Throwable $exception): void
    {
        ImageDerivativeWorkLedger::fail($this->work, $this->token);
    }
}
