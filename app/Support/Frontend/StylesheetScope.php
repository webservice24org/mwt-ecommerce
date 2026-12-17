<?php

declare(strict_types=1);

namespace App\Support\Frontend;

use Illuminate\Http\Request;

final class StylesheetScope
{
    public static function isAdmin(Request $request): bool
    {
        return $request->routeIs('admin.*') || $request->is('admin', 'admin/*');
    }

    public static function resolve(Request $request): string
    {
        if (config('storefront-assets.split_css') !== true || self::isAdmin($request)) {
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
        $version = $base;

        if (config('storefront-assets.split_css') === true) {
            $version = ($base ?? '').':mwt-css-v1:'.self::resolve($request);
        }

        // The admin editor stylesheet is document-scoped even when the
        // storefront CSS split is disabled. Crossing the area boundary must
        // reload the document; same-area visits retain normal SPA navigation.
        return self::isAdmin($request)
            ? ($version ?? '').':mwt-editor-css-v1'
            : $version;
    }
}
