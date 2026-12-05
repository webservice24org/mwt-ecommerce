<?php

declare(strict_types=1);

namespace App\Support\Cache;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class StorefrontCatalogCache
{
    public const DEFAULT_TTL_SECONDS = 300;

    /**
     * @template TCacheValue
     *
     * @param  Closure(): TCacheValue  $callback
     * @return TCacheValue
     */
    public function remember(string $key, Closure $callback, ?int $ttlSeconds = null): mixed
    {
        return $this->rememberValue($key, $callback, $ttlSeconds ?? self::DEFAULT_TTL_SECONDS);
    }

    /**
     * @template TCacheValue
     *
     * @param  Closure(): TCacheValue  $callback
     * @param  Closure(): int  $ttlSeconds
     * @return TCacheValue
     */
    public function rememberWithComputedTtl(string $key, Closure $callback, Closure $ttlSeconds): mixed
    {
        return $this->rememberValue($key, $callback, $ttlSeconds);
    }

    /**
     * @template TCacheValue
     *
     * @param  Closure(): (TCacheValue|null)  $callback
     * @return TCacheValue|null
     */
    public function rememberNotNull(string $key, Closure $callback, ?int $ttlSeconds = null): mixed
    {
        return $this->rememberValue($key, $callback, $ttlSeconds ?? self::DEFAULT_TTL_SECONDS);
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @param  int|(Closure(): int)  $ttl
     * @return TValue
     */
    private function rememberValue(string $key, Closure $callback, int|Closure $ttl): mixed
    {
        if (DB::connection()->transactionLevel() > 0) {
            return $callback();
        }

        // An unavailable or corrupt authoritative epoch is not a cache-store failure.
        $cacheKey = $this->key($key);

        try {
            $repository = $this->repository();
            $cached = $repository->get($cacheKey);
        } catch (Throwable) {
            $this->reportCacheFailure();

            return $callback();
        }

        if ($cached !== null) {
            /** @var TValue $cached */
            return $cached;
        }

        // Preserve the original publication deadline: start computed TTL before the build.
        $expiresAt = $ttl instanceof Closure ? now()->addSeconds($ttl()) : $ttl;
        $value = $callback();

        if ($value !== null && (is_int($expiresAt) || $expiresAt->isFuture())) {
            try {
                if (! $repository->put($cacheKey, $value, $expiresAt)) {
                    $this->reportCacheFailure();
                }
            } catch (Throwable) {
                $this->reportCacheFailure();
            }
        }

        return $value;
    }

    public function forget(string $key): bool
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::afterCommit(fn (): bool => $this->forget($key));

            return false;
        }

        return $this->repository()->forget($this->key($key));
    }

    /**
     * Explicit operational invalidation. Domain mutations rotate inside their own transaction.
     */
    public function invalidate(): void
    {
        DB::transaction(fn (): string => app(DurableCacheEpoch::class)->rotate('catalog'));
    }

    public function version(): int
    {
        return app(DurableCacheEpoch::class)->version('catalog');
    }

    public function key(string $key): string
    {
        return app(DurableCacheEpoch::class)->key('catalog', ltrim($key, ':'));
    }

    private function repository(): Repository
    {
        $store = config('cache.storefront_store', config('cache.default'));

        return Cache::store(is_string($store) && $store !== '' ? $store : 'database');
    }

    private function reportCacheFailure(): void
    {
        try {
            report(new RuntimeException('Catalog cache access failed; authoritative read retained.'));
        } catch (Throwable) {
            // Reporting must not turn an authoritative success into a failure.
        }
    }
}
