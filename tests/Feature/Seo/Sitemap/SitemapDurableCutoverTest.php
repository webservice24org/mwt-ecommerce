<?php

declare(strict_types=1);

namespace Tests\Feature\Seo\Sitemap;

use App\Domain\Seo\Services\SeoSettingsService;
use App\Domain\Seo\Sitemap\Services\SitemapCache;
use App\Models\Brand;
use App\Support\Cache\DurableCacheEpoch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class SitemapDurableCutoverTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCommittedCacheDatabase();
        Cache::clear();
    }

    public function test_model_and_bulk_writes_rotate_once_per_row_and_old_xml_is_unreachable(): void
    {
        $cache = app(SitemapCache::class);
        $before = $cache->version();
        $brand = Brand::factory()->create(['slug' => 'durable-old', 'is_active' => true]);
        self::assertSame($before + 1, $cache->version());
        $this->get('/brands-sitemap-1.xml')->assertOk()->assertSee('/brand/durable-old', false);
        $oldKey = $cache->key('part:brands:1');
        self::assertNotNull(Cache::get($oldKey));
        DB::table('brands')->where('id', $brand->id)->update(['slug' => 'durable-new']);
        self::assertSame($before + 2, $cache->version());
        self::assertNotSame($oldKey, $cache->key('part:brands:1'));
        $this->get('/brands-sitemap-1.xml')->assertOk()->assertSee('/brand/durable-new', false)->assertDontSee('/brand/durable-old', false);
    }

    public function test_rollback_preserves_epoch_and_transaction_reads_do_not_publish(): void
    {
        $cache = app(SitemapCache::class);
        $brand = Brand::factory()->create(['is_active' => true]);
        $key = $cache->key('probe');
        $cache->remember('probe', fn (): string => 'committed');
        DB::beginTransaction();
        try {
            $brand->update(['slug' => 'rollback-slug']);
            self::assertNotSame($key, $cache->key('probe'));
            self::assertSame('private', $cache->remember('probe', fn (): string => 'private'));
            self::assertNull(Cache::get($cache->key('probe')));
        } finally {
            DB::rollBack();
        }
        self::assertSame($key, $cache->key('probe'));
        self::assertSame('committed', $cache->remember('probe', fn (): string => 'unexpected'));
    }

    public function test_late_resolver_cannot_populate_new_epoch(): void
    {
        $cache = app(SitemapCache::class);
        $old = $cache->key('probe');
        self::assertSame('old', $cache->remember('probe', function () use ($cache): string {
            $cache->invalidate();

            return 'old';
        }));
        self::assertSame('old', Cache::get($old));
        self::assertNull(Cache::get($cache->key('probe')));
        self::assertSame('new', $cache->remember('probe', fn (): string => 'new'));
    }

    public function test_direct_settings_write_cannot_reuse_separate_seo_cache(): void
    {
        $settings = app(SeoSettingsService::class);
        $settings->save($settings->get());
        Brand::factory()->create(['is_active' => true]);
        $this->get('/sitemap.xml')->assertOk();
        $epoch = app(DurableCacheEpoch::class);
        $seo = $epoch->current('seo');
        DB::table('seo_settings')->update(['enable_sitemap' => false]);
        self::assertSame($seo, $epoch->current('seo'));
        $this->get('/sitemap.xml')->assertNotFound();
        $this->get('/brands-sitemap-1.xml')->assertNotFound();
    }

    public function test_cache_outage_resolves_once_and_missing_epoch_fails_closed(): void
    {
        $cache = app(SitemapCache::class);
        Cache::shouldReceive('store')->once()->andThrow(new RuntimeException('test outage'));
        self::assertSame('fresh', $cache->remember('probe', fn (): string => 'fresh'));
        DB::table('storefront_cache_epochs')->where('domain', 'sitemap')->delete();
        $this->expectException(RuntimeException::class);
        $cache->remember('probe', fn (): string => 'must not run');
    }
}
