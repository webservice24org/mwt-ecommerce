<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Frontend\ApplicationPreloadPolicy;
use Closure;
use Exception;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class CoordinateApplicationPreload
{
    public function __construct(private Vite $vite) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('storefront-assets.coordinate_app_preload') !== true
            || ! $request->isMethod('GET')
            || $request->headers->has('X-Inertia')
            || $response->getStatusCode() !== 200
            || strtolower(trim(explode(';', $response->headers->get('Content-Type') ?? '')[0])) !== 'text/html'
            || ! $response->headers->has('Link')
            || $this->vite->isRunningHot()) {
            return $response;
        }

        $content = $response->getContent();
        if (! is_string($content)) {
            return $response;
        }

        try {
            $asset = $this->vite->asset('resources/js/app.tsx');
        } catch (Exception) {
            // Preserve the original delivery behavior if the manifest cannot be resolved.
            return $response;
        }

        $targets = ApplicationPreloadPolicy::targets($asset, $request->getSchemeAndHttpHost());
        $original = $response->headers->all('Link');
        $filtered = ApplicationPreloadPolicy::filter($original, $targets);
        if ($original !== $filtered && ApplicationPreloadPolicy::hasDocumentHints($content, $targets)) {
            if ($filtered === []) {
                $response->headers->remove('Link');
            } else {
                $response->headers->set('Link', $filtered);
            }
        }

        return $response;
    }
}
