<?php

declare(strict_types=1);

namespace App\Support\Frontend;

use Illuminate\Http\Request;

final class StylesheetScope
{
    public static function resolve(Request $request): string
    {
        if (config('storefront-assets.split_css') !== true || $request->routeIs('admin.*') || $request->is('admin', 'admin/*')) {
            return 'full';
        }

        return 'storefront';
    }

    public static function entry(Request $request): string
    {
        return self::resolve($request) === 'storefront'
            ? 'resources/css/storefront.css'
            : 'resources/css/app.css';
    }

    public static function version(Request $request, ?string $base): ?string
    {
        if (config('storefront-assets.split_css') !== true) {
            return $base;
        }

        // Inertia's GET version-mismatch response reloads the root document at
        // the area boundary; same-scope visits keep normal SPA navigation.
        return ($base ?? '').':mwt-css-v1:'.self::resolve($request);
    }
}
