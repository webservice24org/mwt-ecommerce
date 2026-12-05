<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Http\Middleware\CoordinateApplicationPreload;
use App\Support\Frontend\ApplicationPreloadPolicy;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Mockery;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class ApplicationPreloadCoordinationTest extends TestCase
{
    private const APP = 'http://localhost/build/assets/app-Abcd1234.js';

    private const HINT = '<'.self::APP.'>; rel="modulepreload"; as="script"';

    private const OTHER = '</build/assets/other-X.css>; rel=preload; as=style; title="one, two; rel=modulepreload"';

    private function html(): string
    {
        return '<!DOCTYPE html><html><head><link rel="modulepreload" as="script" href="'.self::APP.'"><script type="module" src="'.self::APP.'"></script></head><body>Unchanged</body></html>';
    }

    private function middleware(bool $hot = false): CoordinateApplicationPreload
    {
        $vite = Mockery::mock(Vite::class);
        $vite->shouldReceive('isRunningHot')->andReturn($hot);
        $vite->shouldReceive('asset')->with('resources/js/app.tsx')->andReturn(self::APP);

        return new CoordinateApplicationPreload($vite);
    }

    private function response(?string $html = null, int $status = 200, string $type = 'text/html'): Response
    {
        return new Response($html ?? $this->html(), $status, [
            'Content-Type' => $type,
            'Link' => [self::HINT, self::OTHER],
            'Cache-Control' => 'private, no-store',
            'Vary' => 'X-Inertia',
        ]);
    }

    public function test_enabled_policy_removes_only_the_app_hint_and_keeps_response_identity(): void
    {
        config(['storefront-assets.coordinate_app_preload' => true]);
        $response = $this->response();
        $before = $response->getContent();
        $cache = $response->headers->get('Cache-Control');
        $result = $this->middleware()->handle(Request::create('http://localhost/'), fn () => $response);

        self::assertSame($response, $result);
        self::assertSame([self::OTHER], $result->headers->all('Link'));
        self::assertSame($before, $result->getContent());
        self::assertSame($cache, $result->headers->get('Cache-Control'));
        self::assertSame('X-Inertia', $result->headers->get('Vary'));
    }

    public function test_disabled_policy_and_hot_server_keep_original_hints(): void
    {
        config(['storefront-assets.coordinate_app_preload' => false]);
        $response = $this->response();
        $this->middleware()->handle(Request::create('http://localhost/'), fn () => $response);
        self::assertSame([self::HINT, self::OTHER], $response->headers->all('Link'));

        config(['storefront-assets.coordinate_app_preload' => true]);
        $this->middleware(true)->handle(Request::create('http://localhost/'), fn () => $response);
        self::assertSame([self::HINT, self::OTHER], $response->headers->all('Link'));
    }

    public function test_non_document_responses_and_missing_or_mismatched_html_hints_are_unchanged(): void
    {
        config(['storefront-assets.coordinate_app_preload' => true]);
        $middleware = $this->middleware();
        $inertia = Request::create('http://localhost/cart');
        $inertia->headers->set('X-Inertia', 'true');
        foreach ([
            [$inertia, $this->response()],
            [Request::create('http://localhost/', 'POST'), $this->response()],
            [Request::create('http://localhost/', 'HEAD'), $this->response()],
            [Request::create('http://localhost/'), $this->response(status: 302)],
            [Request::create('http://localhost/'), $this->response(type: 'application/json')],
            [Request::create('http://localhost/'), $this->response('<html><head></head></html>')],
            [Request::create('http://localhost/'), $this->response(str_replace('as="script"', 'as="script" crossorigin="use-credentials"', $this->html()))],
            [Request::create('http://localhost/'), $this->response(str_replace('<head>', '<head><base href="https://other.test/">', $this->html()))],
            [Request::create('http://other.test/'), $this->response()],
        ] as [$request, $response]) {
            $middleware->handle($request, fn () => $response);
            self::assertSame([self::HINT, self::OTHER], $response->headers->all('Link'));
        }
    }

    public function test_parser_preserves_mixed_hints_and_does_not_treat_quoted_title_as_relation(): void
    {
        $targets = ApplicationPreloadPolicy::targets(self::APP, 'http://localhost');
        $canonical = '</canonical>; rel=canonical; title="a,b"';
        $title = '<'.self::APP.'>; rel=preload; title="x; rel=modulepreload; y"';
        self::assertSame([$canonical.', '.self::OTHER, $title], ApplicationPreloadPolicy::filter([
            $canonical.', '.self::HINT.', '.self::OTHER, $title,
        ], $targets));
        self::assertSame([], ApplicationPreloadPolicy::filter(['</build/assets/app-Abcd1234.js>; rel=modulepreload'], $targets));
        $malformed = [self::HINT.', </broken>; title="unclosed'];
        self::assertSame($malformed, ApplicationPreloadPolicy::filter($malformed, $targets));
    }
}
