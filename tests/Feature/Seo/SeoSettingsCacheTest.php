<?php

declare(strict_types=1);

namespace Tests\Feature\Seo;

use App\Domain\Seo\Data\SeoSettingsData;
use App\Domain\Seo\Services\SeoSettingsCache;
use App\Domain\Seo\Services\SeoSettingsService;
use App\Models\SeoSetting;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class SeoSettingsCacheTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();

        Cache::clear();
    }

    public function test_settings_are_cached_after_first_read(): void
    {
        SeoSetting::query()
            ->create(
                $this->attributes(
                    siteName: 'Cached Store',
                ),
            );

        $service =
            app(
                SeoSettingsService::class,
            );

        $first =
            $service->get();

        $this->assertSame(
            'Cached Store',
            $first->siteName,
        );

        SeoSetting::query()
            ->firstOrFail()
            ->update([
                'site_name' => 'Database Changed',
            ]);

        $second =
            $service->get();

        $this->assertSame(
            'Cached Store',
            $second->siteName,
        );
    }

    public function test_forget_forces_next_read_from_database(): void
    {
        SeoSetting::query()
            ->create(
                $this->attributes(
                    siteName: 'First Name',
                ),
            );

        $service =
            app(
                SeoSettingsService::class,
            );

        $this->assertSame(
            'First Name',
            $service
                ->get()
                ->siteName,
        );

        SeoSetting::query()
            ->firstOrFail()
            ->update([
                'site_name' => 'Updated Name',
            ]);

        $service->forget();

        $this->assertSame(
            'Updated Name',
            $service
                ->get()
                ->siteName,
        );
    }

    public function test_save_invalidates_existing_cache(): void
    {
        $service =
            app(
                SeoSettingsService::class,
            );

        $service->save(
            $this->data(
                siteName: 'Initial Name',
            ),
        );

        $this->assertSame(
            'Initial Name',
            $service
                ->get()
                ->siteName,
        );

        $saved =
            $service->save(
                $this->data(
                    siteName: 'Saved Name',
                ),
            );

        $this->assertSame(
            'Saved Name',
            $saved->siteName,
        );

        $this->assertSame(
            'Saved Name',
            $service
                ->get()
                ->siteName,
        );
    }

    public function test_refresh_reloads_and_repopulates_cache(): void
    {
        SeoSetting::query()
            ->create(
                $this->attributes(
                    siteName: 'Before Refresh',
                ),
            );

        $service =
            app(
                SeoSettingsService::class,
            );

        $service->get();

        SeoSetting::query()
            ->firstOrFail()
            ->update([
                'site_name' => 'After Refresh',
            ]);

        $settings =
            $service->refresh();

        $this->assertSame(
            'After Refresh',
            $settings->siteName,
        );

        $this->assertTrue(
            Cache::has(
                app(SeoSettingsCache::class)->key(),
            ),
        );
    }

    public function test_invalid_cached_value_is_discarded(): void
    {
        SeoSetting::query()
            ->create(
                $this->attributes(
                    siteName: 'Recovered Store',
                ),
            );

        Cache::forever(
            app(SeoSettingsCache::class)->key(),
            'invalid-cache-value',
        );

        $settings =
            app(
                SeoSettingsService::class,
            )->get();

        $this->assertSame(
            'Recovered Store',
            $settings->siteName,
        );

        $this->assertInstanceOf(
            SeoSettingsData::class,
            Cache::get(
                app(SeoSettingsCache::class)->key(),
            ),
        );
    }

    public function test_storefront_request_reuses_typed_settings_across_cache_instances(): void
    {
        $this->bindRequest('GET', 'home');
        $settings = $this->data('Request Store');
        $repository = Mockery::mock(CacheRepository::class);
        $key = app(SeoSettingsCache::class)->key();
        $repository->shouldReceive('get')->once()->with($key)->andReturn($settings);

        $first = new SeoSettingsCache($repository);
        $second = new SeoSettingsCache($repository);
        $resolver = static fn (): SeoSettingsData => throw new \LogicException('Unexpected cache miss.');

        $this->assertSame($settings, $first->remember($resolver));
        $this->assertSame($settings, $second->remember($resolver));
    }

    public function test_new_request_reads_the_shared_cache_again(): void
    {
        $old = $this->data('Old Store');
        $new = $this->data('New Store');
        $repository = Mockery::mock(CacheRepository::class);
        $key = app(SeoSettingsCache::class)->key();
        $repository->shouldReceive('get')->twice()->with($key)->andReturn($old, $new);
        $cache = new SeoSettingsCache($repository);
        $resolver = static fn (): SeoSettingsData => throw new \LogicException('Unexpected cache miss.');

        $this->bindRequest('GET', 'products.index');
        $this->assertSame($old, $cache->remember($resolver));
        $this->assertSame($old, $cache->remember($resolver));

        $this->bindRequest('GET', 'products.show');
        $this->assertSame($new, $cache->remember($resolver));
    }

    public function test_forget_clears_current_request_memo(): void
    {
        $this->bindRequest('GET', 'products.show');
        $old = $this->data('Old Store');
        $new = $this->data('New Store');
        $cache = new SeoSettingsCache(Cache::store());

        $this->assertSame($old, $cache->remember(static fn (): SeoSettingsData => $old));
        $this->assertSame($old, $cache->remember(static fn (): SeoSettingsData => $new));
        $cache->forget();
        $this->assertSame($new, $cache->remember(static fn (): SeoSettingsData => $new));
    }

    public function test_non_storefront_or_non_get_requests_do_not_memoize(): void
    {
        $settings = $this->data('Unmemoized Store');
        $repository = Mockery::mock(CacheRepository::class);
        $key = app(SeoSettingsCache::class)->key();
        $repository->shouldReceive('get')->times(6)->with($key)->andReturn($settings);
        $cache = new SeoSettingsCache($repository);
        $resolver = static fn (): SeoSettingsData => throw new \LogicException('Unexpected cache miss.');

        $this->bindRequest('GET', 'admin.seo.settings.edit');
        $this->assertSame($settings, $cache->remember($resolver));
        $this->assertSame($settings, $cache->remember($resolver));

        $this->bindRequest('POST', 'home');
        $this->assertSame($settings, $cache->remember($resolver));
        $this->assertSame($settings, $cache->remember($resolver));

        $this->app->instance('request', Request::create('/'));
        $this->assertSame($settings, $cache->remember($resolver));
        $this->assertSame($settings, $cache->remember($resolver));
    }

    public function test_invalid_persistent_value_is_recovered_before_request_memoization(): void
    {
        $this->bindRequest('GET', 'home');
        $settings = $this->data('Recovered Store');
        $cache = new SeoSettingsCache(Cache::store());
        Cache::put($cache->key(), 'invalid', 60);

        $this->assertSame($settings, $cache->remember(static fn (): SeoSettingsData => $settings));
        $this->assertSame($settings, $cache->remember(
            static fn (): SeoSettingsData => throw new \LogicException('Unexpected cache miss.'),
        ));
        $this->assertSame($settings, Cache::get($cache->key()));
    }

    private function bindRequest(string $method, string $name): void
    {
        $request = Request::create('/', $method);
        $route = new Route([$method], '/', static fn () => null);
        $route->name($name);
        $request->setRouteResolver(static fn (): Route => $route);
        $this->app->instance('request', $request);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(
        string $siteName,
    ): array {
        return [
            'site_name' => $siteName,

            'title_separator' => '|',

            'default_title_template' => '{page_title} {separator} {site_name}',

            'default_meta_description' => null,

            'canonical_host' => 'https://example.com',

            'default_robots_index' => true,

            'default_robots_follow' => true,

            'default_og_image' => null,

            'twitter_card' => 'summary_large_image',

            'organization_name' => $siteName,

            'organization_logo' => null,

            'organization_social_profiles' => [],

            'google_site_verification' => null,

            'bing_site_verification' => null,

            'enable_structured_data' => true,

            'enable_open_graph' => true,

            'enable_twitter_cards' => true,

            'enable_sitemap' => true,
        ];
    }

    private function data(
        string $siteName,
    ): SeoSettingsData {
        return new SeoSettingsData(
            siteName: $siteName,

            titleSeparator: '|',

            defaultTitleTemplate: '{page_title} {separator} {site_name}',

            defaultMetaDescription: null,

            canonicalHost: 'https://example.com',

            defaultRobotsIndex: true,

            defaultRobotsFollow: true,

            defaultOgImage: null,

            twitterCard: 'summary_large_image',

            organizationName: $siteName,

            organizationLogo: null,

            organizationSocialProfiles: [],

            googleSiteVerification: null,

            bingSiteVerification: null,

            enableStructuredData: true,

            enableOpenGraph: true,

            enableTwitterCards: true,

            enableSitemap: true,
        );
    }

    public function test_defaults_are_cached_when_database_has_no_row(): void
    {
        config([
            'app.name' => 'Default SEO Store',

            'app.url' => 'https://default.example.com',
        ]);

        $service =
            app(
                SeoSettingsService::class,
            );

        $first =
            $service->get();

        $this->assertSame(
            'Default SEO Store',
            $first->siteName,
        );

        $this->assertSame(
            'https://default.example.com',
            $first->canonicalHost,
        );

        $this->assertTrue(
            Cache::has(
                app(SeoSettingsCache::class)->key(),
            ),
        );

        $this->assertDatabaseCount(
            'seo_settings',
            0,
        );
    }
}
