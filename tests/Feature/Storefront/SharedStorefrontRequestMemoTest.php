<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Domain\FooterBuilder\Storefront\FooterStorefrontResolver;
use App\Domain\Seo\Data\SeoSettingsData;
use App\Domain\Seo\Services\SeoSettingsCache;
use App\Models\FooterSetting;
use App\Models\User;
use App\Support\Cache\SharedStorefrontRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class SharedStorefrontRequestMemoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // These tests exercise the non-transactional guest request path.
        // Use a fresh in-memory connection per test and never run migration downs.
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame('sqlite', config('database.connections.sqlite.driver'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame(0, $connection->transactionLevel());
        $this->assertFalse($connection->getSchemaBuilder()->hasTable('migrations'));
        $this->assertSame(0, Artisan::call('migrate'));
        $this->assertSame(0, $connection->transactionLevel());
    }

    public function test_footer_reuses_validated_snapshot_and_null_only_within_eligible_request(): void
    {
        $this->bindRequest('home');
        $this->assertNull(app(FooterStorefrontResolver::class)->resolve());
        $this->assertDatabaseCount('footer_settings', 0);
        $footer = FooterSetting::singleton();
        // Missing result is memoized; a fresh request sees the new row.
        $this->assertNull(app(FooterStorefrontResolver::class)->resolve());
        $this->bindRequest('home');
        DB::enableQueryLog();
        DB::flushQueryLog();
        $first = app(FooterStorefrontResolver::class)->resolve();
        $second = app(FooterStorefrontResolver::class)->resolve();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertNotNull($first);
        $this->assertSame($first, $second);
        $this->assertCount(1, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'footer_settings')));
        $second['config']['brand'] = ['name' => 'Caller changed'];
        $this->assertSame($first, app(FooterStorefrontResolver::class)->resolve());
        $footer->update(['is_enabled' => false]);
        $this->bindRequest('frontend.pages.show');
        $this->assertNull(app(FooterStorefrontResolver::class)->resolve());
    }

    public function test_new_memo_is_excluded_for_private_preview_authenticated_and_transactional_requests(): void
    {
        foreach (['admin.dashboard', 'cart.show', 'checkout.show', 'media.derivatives.show', 'unknown'] as $route) {
            $this->bindRequest($route);
            $this->assertNull(SharedStorefrontRequest::eligible());
        }
        $this->bindRequest('home', 'POST');
        $this->assertNull(SharedStorefrontRequest::eligible());
        $this->bindRequest('home', 'GET', '/?preview=1');
        $this->assertNull(SharedStorefrontRequest::eligible());
        $this->bindRequest('home', 'GET', '/?draft=1');
        $this->assertNull(SharedStorefrontRequest::eligible());
        foreach (['web', 'admin'] as $guard) {
            $request = $this->bindRequest('home');
            $request->setUserResolver(static fn (?string $name = null): ?User => $name === $guard ? new User : null);
            $this->assertNull(SharedStorefrontRequest::eligible());
        }
        $request = $this->bindRequest('home');
        $this->assertSame($request, SharedStorefrontRequest::eligible());
        DB::beginTransaction();
        try {
            $this->assertNull(SharedStorefrontRequest::eligible());
            $this->assertNull(app(FooterStorefrontResolver::class)->resolve());
            FooterSetting::singleton();
            $this->assertNotNull(app(FooterStorefrontResolver::class)->resolve());
        } finally {
            DB::rollBack();
        }
        $this->assertNull(app(FooterStorefrontResolver::class)->resolve());
    }

    public function test_seo_extended_routes_reuse_typed_cache_and_forget_clears_current_memo(): void
    {
        $old = $this->settings('Old');
        $new = $this->settings('New');
        $repository = Cache::store('array');
        $cache = new SeoSettingsCache($repository);
        $repository->put($cache->key(), $old, 60);
        $resolve = static fn (): SeoSettingsData => throw new \LogicException('Unexpected persistent miss');
        foreach (['categories.show', 'brands.show', 'frontend.pages.show'] as $name) {
            $this->bindRequest($name);
            $this->assertSame($old, (new SeoSettingsCache($repository))->remember($resolve));
            $repository->put($cache->key(), $new, 60);
            $this->assertSame($old, (new SeoSettingsCache($repository))->remember($resolve));
            $repository->put($cache->key(), $old, 60);
        }
        $cache->forget();
        $this->assertSame($new, $cache->remember(static fn (): SeoSettingsData => $new));
        $this->bindRequest('categories.show', 'GET', '/?preview=1');
        $this->assertSame($new, $cache->remember($resolve));
        $repository->put($cache->key(), $old, 60);
        $this->assertSame($old, $cache->remember($resolve));
    }

    public function test_real_storefront_requests_see_updated_footer_without_persistent_memo(): void
    {
        $footer = FooterSetting::singleton();
        $this->get(route('home'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('storefrontFooter.template', 'luxe_newsletter'),
        );
        $footer->update(['is_enabled' => false]);
        $this->get(route('home'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('storefrontFooter', null),
        );
    }

    private function bindRequest(string $name, string $method = 'GET', string $uri = '/'): Request
    {
        $request = Request::create($uri, $method);
        $route = new Route([$method], '/', static fn () => null);
        $route->name($name);
        $request->setRouteResolver(static fn (): Route => $route);
        $this->app->instance('request', $request);

        return $request;
    }

    private function settings(string $name): SeoSettingsData
    {
        return new SeoSettingsData($name, '|', '{title}', null, null, true, true, null, 'summary', null, null, [], null, null, true, true, true, true);
    }
}
