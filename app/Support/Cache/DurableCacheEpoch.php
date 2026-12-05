<?php

declare(strict_types=1);

namespace App\Support\Cache;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Callers must rotate in the SAME transaction as the mutation.
 * Read the authoritative token on the write connection before accessing shared cache.
 */
final class DurableCacheEpoch
{
    private const TABLE = 'storefront_cache_epochs';

    public const DOMAINS = ['catalog', 'seo', 'sitemap'];

    /**
     * Execute the existing catalog mutation and rotate its epoch in one transaction.
     * The token and diagnostic counter are committed together.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $mutation
     * @return TValue
     */
    public function catalogMutation(Closure $mutation): mixed
    {
        return DB::transaction(function () use ($mutation) {
            $value = $mutation();
            $this->rotate('catalog');

            return $value;
        });
    }

    public function current(string $domain): string
    {
        $this->assertDomain($domain);
        $token = DB::connection()->table(self::TABLE)->useWritePdo()
            ->where('domain', $domain)->value('token');

        if (! is_string($token) || preg_match('/\A[a-f0-9]{32}\z/D', $token) !== 1) {
            throw new RuntimeException('Missing or invalid durable cache epoch.');
        }

        return $token;
    }

    public function rotate(string $domain): string
    {
        $this->assertDomain($domain);
        $connection = DB::connection();

        if ($connection->transactionLevel() === 0) {
            throw new LogicException('Durable cache epoch rotation requires a mutation transaction.');
        }

        $token = bin2hex(random_bytes(16));
        $affected = $connection->table(self::TABLE)->where('domain', $domain)->update([
            'token' => $token,
            'version' => $connection->raw('CASE WHEN version >= 9223372036854775807 THEN 1 ELSE version + 1 END'),
        ]);

        if ($affected !== 1) {
            throw new RuntimeException('Unable to rotate durable cache epoch.');
        }

        return $token;
    }

    public function version(string $domain): int
    {
        $this->assertDomain($domain);
        $version = DB::connection()->table(self::TABLE)->useWritePdo()
            ->where('domain', $domain)->value('version');

        if ((! is_int($version) && (! is_string($version) || ! ctype_digit($version))) || (int) $version < 1) {
            throw new RuntimeException('Missing or invalid durable cache version.');
        }

        return (int) $version;
    }

    public function key(string $domain, string $logicalKey): string
    {
        return 'mwt:epoch:v1:'.$domain.':'.$this->current($domain).':'.hash('sha256', $logicalKey);
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $resolver
     * @return TValue
     */
    public function remember(Repository $cache, string $domain, string $logicalKey, Closure $resolver, int $ttlSeconds): mixed
    {
        $this->assertDomain($domain);

        if ($ttlSeconds < 1) {
            throw new InvalidArgumentException('Cache TTL must be positive.');
        }

        if (DB::connection()->transactionLevel() > 0) {
            return $resolver();
        }

        // Do not fall back to a cache-selected epoch when the primary database is unavailable.
        $key = $this->key($domain, $logicalKey);

        try {
            $cached = $cache->get($key);
        } catch (Throwable) {
            $this->reportCacheFailure();

            return $resolver();
        }

        if ($cached !== null) {
            /** @var TValue $cached */
            return $cached;
        }

        // Never catch or repeat a failed authoritative resolver.
        $value = $resolver();

        if ($value !== null) {
            try {
                if (! $cache->put($key, $value, $ttlSeconds)) {
                    $this->reportCacheFailure();
                }
            } catch (Throwable) {
                $this->reportCacheFailure();
            }
        }

        return $value;
    }

    private function assertDomain(string $domain): void
    {
        if (! in_array($domain, self::DOMAINS, true)) {
            throw new InvalidArgumentException('Unknown durable cache domain.');
        }
    }

    private function reportCacheFailure(): void
    {
        try {
            report(new RuntimeException('Durable epoch cache access failed; authoritative read retained.'));
        } catch (Throwable) {
            // Reporting must not turn a successful authoritative read into a failure.
        }
    }
}
