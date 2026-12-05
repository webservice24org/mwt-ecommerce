<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Cache;

use App\Support\Cache\StorefrontCatalogCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class StorefrontCatalogGenerationRecoveryTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();
    }

    public function test_cache_marker_loss_does_not_reuse_previous_database_epoch(): void
    {
        $cache = app(StorefrontCatalogCache::class);
        $store = Cache::store('array');
        $cache->remember('recovery', static fn (): string => 'old-one');
        $first = $cache->key('recovery');
        $cache->invalidate();
        $cache->remember('recovery', static fn (): string => 'old-two');
        $second = $cache->key('recovery');
        $store->forget('storefront:catalog:version');
        $this->assertSame('old-two', $cache->remember('recovery', static fn (): string => 'unexpected'));
        $cache->invalidate();
        $this->assertSame('fresh', $cache->remember('recovery', static fn (): string => 'fresh'));
        $this->assertNotSame($first, $cache->key('recovery'));
        $this->assertNotSame($second, $cache->key('recovery'));
        $this->assertSame('old-one', $store->get($first));
        $this->assertSame('old-two', $store->get($second));
    }

    public function test_legacy_and_malformed_cache_markers_are_ignored(): void
    {
        $cache = app(StorefrontCatalogCache::class);
        $store = Cache::store('array');
        $store->forever('storefront:catalog:v1:recovery', 'legacy');
        $key = $cache->key('recovery');
        $version = $cache->version();
        foreach ([1, '1', [], ['token' => 'invalid', 'version' => 1]] as $marker) {
            $store->forever('storefront:catalog:version', $marker);
            $this->assertSame('fresh', $cache->remember('recovery', static fn (): string => 'fresh'));
            $this->assertSame($key, $cache->key('recovery'));
            $this->assertSame($version, $cache->version());
        }
        $this->assertSame('legacy', $store->get('storefront:catalog:v1:recovery'));
    }

    public function test_missing_authoritative_epoch_refuses_cache_access(): void
    {
        $cache = app(StorefrontCatalogCache::class);
        $cache->remember('recovery', static fn (): string => 'old');
        DB::table('storefront_cache_epochs')->where('domain', 'catalog')->delete();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing or invalid durable cache epoch.');
        $cache->remember('recovery', static fn (): string => 'unexpected');
    }

    public function test_counter_overflow_rotates_namespace_and_keys_are_bounded(): void
    {
        $cache = app(StorefrontCatalogCache::class);
        DB::table('storefront_cache_epochs')->where('domain', 'catalog')->update(['version' => PHP_INT_MAX]);
        $before = $cache->key(str_repeat('x', 2000));
        $cache->invalidate();
        $this->assertSame(1, $cache->version());
        $this->assertNotSame($before, $cache->key(str_repeat('x', 2000)));
        $this->assertLessThan(160, strlen($cache->key(str_repeat('x', 2000))));
        $this->assertSame($cache->key('::test'), $cache->key('test'));
        $this->assertNotSame($cache->key('test'), $cache->key('Test'));
    }
}
