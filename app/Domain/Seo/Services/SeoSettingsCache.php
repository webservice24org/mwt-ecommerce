<?php

declare(strict_types=1);

namespace App\Domain\Seo\Services;

use App\Domain\Seo\Data\SeoSettingsData;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Cache\SharedStorefrontRequest;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final readonly class SeoSettingsCache
{
    private const TTL_SECONDS = 3600;

    private const REQUEST_KEY = 'mwt.seo.settings.request.v1';

    public function __construct(
        private CacheRepository $cache,
    ) {}

    /**
     * @param  callable(): SeoSettingsData  $resolver
     */
    public function remember(
        callable $resolver,
    ): SeoSettingsData {
        if (DB::connection()->transactionLevel() > 0) {
            return $resolver();
        }

        $request = $this->storefrontRequest();
        $memoized = $request?->attributes->get(self::REQUEST_KEY);

        if ($memoized instanceof SeoSettingsData) {
            return $memoized;
        }

        // Capture the namespace before resolving. A late writer can only populate its old key.
        $key = $this->key();
        try {
            $cached = $this->cache->get($key);
        } catch (Throwable) {
            $this->reportCacheFailure();
            $settings = $resolver();
            $request?->attributes->set(self::REQUEST_KEY, $settings);

            return $settings;
        }

        if ($cached instanceof SeoSettingsData) {
            $request?->attributes->set(self::REQUEST_KEY, $cached);

            return $cached;
        }

        $settings = $resolver();

        try {
            if (! $this->cache->put($key, $settings, self::TTL_SECONDS)) {
                $this->reportCacheFailure();
            }
        } catch (Throwable) {
            $this->reportCacheFailure();
        }

        $request?->attributes->set(self::REQUEST_KEY, $settings);

        return $settings;
    }

    public function forget(): void
    {
        $this->clearRequestMemo();
        DB::transaction(fn (): string => app(DurableCacheEpoch::class)->rotate('seo'));
    }

    public function clearRequestMemo(): void
    {
        SharedStorefrontRequest::current()?->attributes->remove(self::REQUEST_KEY);
    }

    public function key(): string
    {
        return app(DurableCacheEpoch::class)->key('seo', 'settings.global');
    }

    private function reportCacheFailure(): void
    {
        try {
            report(new RuntimeException('SEO cache access failed; authoritative settings retained.'));
        } catch (Throwable) {
            // Reporting must not turn an authoritative read into a failure.
        }
    }

    private function storefrontRequest(): ?Request
    {
        $request = SharedStorefrontRequest::current();

        // Retain the previously accepted memo behavior on the original routes.
        if ($request !== null && $request->isMethod('GET') && $request->routeIs('home', 'products.index', 'products.show')) {
            return $request;
        }

        return SharedStorefrontRequest::eligible();
    }
}
