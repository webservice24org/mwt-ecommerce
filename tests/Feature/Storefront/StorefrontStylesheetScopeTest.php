<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Frontend\StylesheetScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class StorefrontStylesheetScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_is_opt_in_and_rollback_uses_full_css_for_both_areas(): void
    {
        config(['storefront-assets.split_css' => false]);

        foreach (['/', '/products', '/admin/login'] as $path) {
            $request = Request::create($path);
            self::assertSame('full', StylesheetScope::resolve($request));
            self::assertSame('resources/css/app.css', StylesheetScope::entry($request));
            $admin = $path === '/admin/login';
            self::assertSame($admin ? 'asset-version:mwt-editor-css-v1' : 'asset-version', StylesheetScope::version($request, 'asset-version'));
            self::assertSame($admin ? ':mwt-editor-css-v1' : null, StylesheetScope::version($request, null));
        }
    }

    public function test_scope_resolves_public_customer_auth_and_admin_requests(): void
    {
        config(['storefront-assets.split_css' => true]);

        foreach (['/', '/products', '/account/orders', '/login', '/profile', '/pages/admin'] as $path) {
            $request = Request::create($path);
            self::assertSame('storefront', StylesheetScope::resolve($request));
            self::assertSame('resources/css/storefront.css', StylesheetScope::entry($request));
            self::assertSame('v:mwt-css-v1:storefront', StylesheetScope::version($request, 'v'));
        }

        foreach (['/admin', '/admin/login', '/admin/products'] as $path) {
            $request = Request::create($path);
            self::assertSame('full', StylesheetScope::resolve($request));
            self::assertSame('resources/css/app.css', StylesheetScope::entry($request));
            self::assertSame('v:mwt-css-v1:full:mwt-editor-css-v1', StylesheetScope::version($request, 'v'));
        }
    }

    public function test_root_document_marks_the_selected_scope(): void
    {
        $this->withoutVite();
        config(['storefront-assets.split_css' => true]);

        $this->get(route('cart.show'))->assertOk()->assertSee('data-mwt-css-scope="storefront"', false);
        $this->get(route('admin.login'))->assertOk()->assertSee('data-mwt-css-scope="full"', false);

        config(['storefront-assets.split_css' => false]);
        $this->get(route('cart.show'))->assertOk()->assertSee('data-mwt-css-scope="full"', false);
    }

    public function test_same_scope_inertia_get_keeps_the_page_response(): void
    {
        config(['storefront-assets.split_css' => true]);
        $version = app(HandleInertiaRequests::class)->version(Request::create(route('cart.show'))) ?? '';

        $this->get(route('cart.show'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'Accept' => 'application/json',
        ])->assertOk()->assertHeader('X-Inertia', 'true')->assertJsonPath('component', 'Frontend/Cart/Index');
    }

    public function test_cross_scope_inertia_get_requires_a_new_root_document_in_both_directions(): void
    {
        $this->assertCrossScopeReload(true);
        $this->assertCrossScopeReload(false);
    }

    private function assertCrossScopeReload(bool $split): void
    {
        config(['storefront-assets.split_css' => $split]);
        $middleware = app(HandleInertiaRequests::class);
        $publicVersion = $middleware->version(Request::create(route('cart.show'))) ?? '';
        $adminVersion = $middleware->version(Request::create(route('admin.login'))) ?? '';
        self::assertNotSame($publicVersion, $adminVersion);

        $this->get(route('admin.login'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $publicVersion,
        ])->assertStatus(409)->assertHeader('X-Inertia-Location', route('admin.login'));

        $this->get(route('cart.show'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $adminVersion,
        ])->assertStatus(409)->assertHeader('X-Inertia-Location', route('cart.show'));
    }
}
