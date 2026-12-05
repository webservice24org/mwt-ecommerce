<?php

declare(strict_types=1);

namespace App\Domain\Seo\Sitemap\Services;

use App\Support\Cache\DurableCacheEpoch;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class SitemapCache
{
    public const DEFAULT_TTL_SECONDS = 3600;

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @param  int|(Closure(): int)|null  $ttlSeconds
     * @return TValue
     */
    public function remember(string $key, Closure $callback, int|Closure|null $ttlSeconds = null): mixed
    {
        if (DB::connection()->transactionLevel() > 0) {
            return $callback();
        }

        // Capture the authoritative namespace before reading any sitemap inputs.
        $cacheKey = $this->key($key);
        try {
            $repository = Cache::store();
            $cached = $repository->get($cacheKey);
        } catch (Throwable) {
            $this->reportCacheFailure();

            return $callback();
        }

        if ($cached !== null) {
            /** @var TValue $cached */
            return $cached;
        }

        $started = hrtime(true);
        $ttl = $ttlSeconds instanceof Closure ? $ttlSeconds() : ($ttlSeconds ?? self::DEFAULT_TTL_SECONDS);
        if ($ttl < 1) {
            throw new RuntimeException('Sitemap cache TTL must be positive.');
        }

        // Account for render time so scheduled publication cannot extend this TTL.
        $value = $callback();
        $remaining = $ttl - (int) ceil((hrtime(true) - $started) / 1_000_000_000);

        if ($value !== null && $remaining > 0) {
            try {
                if (! $repository->put($cacheKey, $value, $remaining)) {
                    $this->reportCacheFailure();
                }
            } catch (Throwable) {
                $this->reportCacheFailure();
            }
        }

        return $value;
    }

    /**
     * @template TValue
     *
     * @param  Closure(): (TValue|null)  $callback
     * @param  int|(Closure(): int)|null  $ttlSeconds
     * @return TValue|null
     */
    public function rememberNotNull(string $key, Closure $callback, int|Closure|null $ttlSeconds = null): mixed
    {
        return $this->remember($key, $callback, $ttlSeconds);
    }

    // Explicit/manual invalidation only. Source writes are covered by triggers.
    public function invalidate(): void
    {
        DB::transaction(fn (): string => app(DurableCacheEpoch::class)->rotate('sitemap'));
    }

    public function version(): int
    {
        return app(DurableCacheEpoch::class)->version('sitemap');
    }

    public function key(string $key): string
    {
        return app(DurableCacheEpoch::class)->key('sitemap', ltrim($key, ':'));
    }

    private function reportCacheFailure(): void
    {
        try {
            report(new RuntimeException('Sitemap cache access failed; authoritative read retained.'));
        } catch (Throwable) {
            // Reporting must not prevent authoritative delivery.
        }
    }
}
