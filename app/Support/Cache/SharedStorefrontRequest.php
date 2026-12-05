<?php

declare(strict_types=1);

namespace App\Support\Cache;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SharedStorefrontRequest
{
    public static function current(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        return app('request');
    }

    public static function eligible(): ?Request
    {
        $request = self::current();

        if ($request === null || ! $request->isMethod('GET') || ! $request->routeIs(
            'home', 'products.index', 'products.show', 'categories.show', 'brands.show', 'frontend.pages.show',
        )) {
            return null;
        }

        // Never extend reuse to preview requests, authenticated sessions or transactions.
        if ($request->query->has('preview') || $request->query->has('draft')
            || $request->user('web') !== null || $request->user('admin') !== null
            || DB::connection()->transactionLevel() !== 0) {
            return null;
        }

        return $request;
    }
}
