<?php

declare(strict_types=1);

use App\Http\Controllers\Frontend\StorefrontBrandingDerivativeController;
use App\Http\Controllers\Frontend\StorefrontBuilderDerivativeController;
use App\Http\Controllers\Frontend\StorefrontEditorDerivativeController;
use App\Http\Controllers\Frontend\StorefrontImageDerivativeController;
use App\Http\Middleware\AppendAiCrawlerPolicyToRobotsResponse;
use App\Http\Middleware\CoordinateApplicationPreload;
use App\Http\Middleware\EnsureAdminHasRole;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Middleware\EnsureCustomerIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ShareMerchantPolicyStructuredData;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(
    basePath: dirname(__DIR__),
)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Stateless image delivery: no session, Inertia, or storefront HTML middleware.
            Route::get('/media/derivatives/v1/{module}/{owner}/{profile}/{identity}.webp', StorefrontImageDerivativeController::class)
                ->whereIn('module', ['product', 'category', 'brand'])
                ->where('owner', '[1-9][0-9]{0,17}')
                ->whereIn('profile', ['thumbnail', 'card', 'detail'])
                ->where('identity', '[a-f0-9]{64}')
                ->name('media.derivatives.show');

            Route::get('/media/derivatives/v1/branding/{owner}/{profile}/{identity}.webp', StorefrontBrandingDerivativeController::class)
                ->whereIn('owner', ['1', '2'])
                ->whereIn('profile', ['thumbnail', 'card'])
                ->where('identity', '[a-f0-9]{64}')
                ->name('media.branding-derivatives.show');

            Route::get('/media/derivatives/v1/builder/{owner}/{source}/{profile}/{identity}.webp', StorefrontBuilderDerivativeController::class)
                ->where('owner', '[1-9][0-9]{0,17}')
                ->where('source', '[a-f0-9]{64}')
                ->whereIn('profile', ['thumbnail', 'card', 'detail', 'hero'])
                ->where('identity', '[a-f0-9]{64}')
                ->name('media.builder-derivatives.show');

            Route::get('/media/derivatives/v1/editor/{module}/{owner}/{source}/{profile}/{identity}.webp', StorefrontEditorDerivativeController::class)
                ->whereIn('module', ['classic_page', 'product_description'])
                ->where('owner', '[1-9][0-9]{0,17}')
                ->where('source', '[a-f0-9]{64}')
                ->whereIn('profile', ['card', 'detail'])
                ->where('identity', '[a-f0-9]{64}')
                ->name('media.editor-derivatives.show');

            Route::middleware('web')
                ->prefix('admin')
                ->name('admin.')
                ->group(
                    base_path(
                        'routes/admin.php',
                    ),
                );

            Route::middleware('web')
                ->prefix('account')
                ->name('customer.')
                ->group(
                    base_path(
                        'routes/customer.php',
                    ),
                );
        },
    )
    ->withMiddleware(
        function (Middleware $middleware): void {
            $middleware->web(
                append: [
                    HandleInertiaRequests::class,
                    CoordinateApplicationPreload::class,
                    AddLinkHeadersForPreloadedAssets::class,
                    AppendAiCrawlerPolicyToRobotsResponse::class,
                    ShareMerchantPolicyStructuredData::class,
                ],
            );

            $middleware->redirectGuestsTo(
                fn (Request $request): string => $request->routeIs(
                    'admin.*',
                )
                    ? route(
                        'admin.login',
                    )
                    : route(
                        'login',
                    ),
            );

            $middleware->alias([
                'customer.active' => EnsureCustomerIsActive::class,
                'admin.active' => EnsureAdminIsActive::class,
                'admin.role' => EnsureAdminHasRole::class,
            ]);
        },
    )
    ->withExceptions(
        function (Exceptions $exceptions): void {
            //
        },
    )
    ->create();
