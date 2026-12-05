<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Cache;

use App\Support\Cache\StorefrontCatalogCache;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class StorefrontCatalogCacheTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();

        config()->set(
            'cache.storefront_store',
            'array',
        );
    }

    public function test_it_remembers_values_inside_the_current_catalog_version(): void
    {
        $cache = app(
            StorefrontCatalogCache::class,
        );

        $calls = 0;

        $first = $cache->remember(
            'product:test-product',
            function () use (&$calls): string {
                $calls++;

                return 'cached-value';
            },
        );

        $second = $cache->remember(
            'product:test-product',
            function () use (&$calls): string {
                $calls++;

                return 'different-value';
            },
        );

        $this->assertSame(
            'cached-value',
            $first,
        );

        $this->assertSame(
            'cached-value',
            $second,
        );

        $this->assertSame(
            1,
            $calls,
        );
    }

    public function test_invalidation_advances_the_catalog_version(): void
    {
        $cache = app(
            StorefrontCatalogCache::class,
        );

        $before = $cache->version();

        $cache->invalidate();

        $after = $cache->version();

        $this->assertSame(
            $before + 1,
            $after,
        );
    }

    public function test_invalidation_makes_previous_cached_values_unreachable(): void
    {
        $cache = app(
            StorefrontCatalogCache::class,
        );

        $cache->remember(
            'product:test-product',
            static fn (): string => 'old-value',
        );

        $cache->invalidate();

        $value = $cache->remember(
            'product:test-product',
            static fn (): string => 'new-value',
        );

        $this->assertSame(
            'new-value',
            $value,
        );
    }

    public function test_computed_ttl_and_value_are_only_resolved_on_cache_miss(): void
    {
        $cache = app(StorefrontCatalogCache::class);
        $ttlCalls = 0;
        $valueCalls = 0;

        $ttl = static function () use (&$ttlCalls): int {
            $ttlCalls++;

            return 60;
        };

        $build = static function () use (&$valueCalls): string {
            $valueCalls++;

            return 'value-'.$valueCalls;
        };

        $this->assertSame('value-1', $cache->rememberWithComputedTtl('filters', $build, $ttl));
        $this->assertSame('value-1', $cache->rememberWithComputedTtl('filters', $build, $ttl));
        $this->assertSame(1, $ttlCalls);
        $this->assertSame(1, $valueCalls);

        $cache->invalidate();

        $this->assertSame('value-2', $cache->rememberWithComputedTtl('filters', $build, $ttl));
        $this->assertSame(2, $ttlCalls);
        $this->assertSame(2, $valueCalls);
    }

    public function test_computed_ttl_expiration_is_not_extended_by_cache_hits(): void
    {
        $this->freezeTime();

        try {
            $cache = app(StorefrontCatalogCache::class);

            $this->assertSame('first', $cache->rememberWithComputedTtl(
                'filters',
                static fn (): string => 'first',
                static fn (): int => 10,
            ));

            $this->travel(5)->seconds();

            $this->assertSame('first', $cache->rememberWithComputedTtl(
                'filters',
                static fn (): string => 'second',
                static fn (): int => 60,
            ));

            $this->travel(6)->seconds();

            $this->assertSame('second', $cache->rememberWithComputedTtl(
                'filters',
                static fn (): string => 'second',
                static fn (): int => 60,
            ));
        } finally {
            $this->travelBack();
        }
    }

    public function test_computed_ttl_does_not_cache_value_after_build_deadline(): void
    {
        $this->freezeTime();

        try {
            $cache = app(StorefrontCatalogCache::class);

            $this->assertSame('first', $cache->rememberWithComputedTtl(
                'filters',
                function (): string {
                    $this->travel(11)->seconds();

                    return 'first';
                },
                static fn (): int => 10,
            ));

            $this->assertSame('second', $cache->rememberWithComputedTtl(
                'filters',
                static fn (): string => 'second',
                static fn (): int => 60,
            ));
        } finally {
            $this->travelBack();
        }
    }
}
