<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Domain\WebsiteSettings\BrandingImageDerivativeLifecycle;
use App\Domain\WebsiteSettings\BrandingImageSlot;
use App\Models\HeaderSetting;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Support\Media\Delivery\StorefrontBrandingDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class SharedHeaderAppearanceTest extends TestCase
{
    private ?string $previousStorage = null;

    private ?string $temporaryStorage = null;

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

        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-b2-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        $this->assertTrue(app(ImageDerivativeEncoder::class)->available());
    }

    protected function tearDown(): void
    {
        if ($this->previousStorage !== null) {
            $this->app->useStoragePath($this->previousStorage);
        }
        if ($this->temporaryStorage !== null) {
            File::deleteDirectory($this->temporaryStorage);
        }
        parent::tearDown();
    }

    public function test_guest_header_reuses_loaded_logo_and_keeps_theme_fresh(): void
    {
        [$header, $url] = $this->logo();
        $theme = ThemeSetting::query()->create(['section' => ThemeSetting::PRODUCT_CARDS, 'config' => ['title_color' => '#123456']]);
        $candidates = app(StorefrontBrandingDerivativeResolver::class)->candidates(1, $url);
        $this->assertCount(2, $candidates);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('storefrontHeader.config.brand.logo_url', $url)
                ->where('storefrontHeader.logoCandidates', $candidates)
                ->where('storefrontTheme.product_cards', ['title_color' => '#123456']));
            $queries = DB::getQueryLog();
            $this->assertCount(1, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'header_settings')));
            $this->assertCount(1, array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'theme_settings')));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get($candidates[0]['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
        $header->update(['is_enabled' => false]);
        $theme->update(['config' => ['title_color' => '#abcdef']]);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('storefrontHeader.is_enabled', false)
            ->missing('storefrontHeader.logoCandidates')
            ->where('storefrontTheme.product_cards', ['title_color' => '#abcdef']));
        $this->get($candidates[0]['url'])->assertNotFound();
    }

    public function test_snapshot_is_not_used_for_byte_delivery_or_ineligible_requests(): void
    {
        [$header, $url] = $this->logo();
        $resolver = app(StorefrontBrandingDerivativeResolver::class);
        $candidates = $resolver->candidates(1, $url);
        $this->assertCount(2, $candidates);
        $identity = basename($candidates[0]['url'], '.webp');
        $this->assertNotNull($resolver->bytes(1, $candidates[0]['profile'], $identity));
        HeaderSetting::query()->whereKey($header->getKey())->update(['is_enabled' => false]);
        $this->bindRequest('home');
        // A stale page snapshot is not an authorization token for file bytes.
        $this->assertNull($resolver->bytes(1, $candidates[0]['profile'], $identity));
        $this->assertSame([], $resolver->candidates(1, $url));
        foreach (['admin.dashboard', 'cart.show', 'media.branding-derivatives.show'] as $name) {
            $this->bindRequest($name);
            $this->assertSame([], $resolver->candidates(1, $url, $header));
        }
        foreach (['/?preview=1', '/?draft=1'] as $uri) {
            $this->bindRequest('home', $uri);
            $this->assertSame([], $resolver->candidates(1, $url, $header));
        }
        foreach (['web', 'admin'] as $guard) {
            $request = $this->bindRequest('home');
            $request->setUserResolver(static fn (?string $name = null): ?User => $name === $guard ? new User : null);
            $this->assertSame([], $resolver->candidates(1, $url, $header));
        }
        $this->bindRequest('home');
        DB::beginTransaction();
        try {
            $this->assertSame([], $resolver->candidates(1, $url, $header));
        } finally {
            DB::rollBack();
        }
        $header->config = ['brand' => ['display_mode' => 'logo', 'logo_url' => '/storage/branding/header/other.png']];
        $this->assertSame([], $resolver->candidates(1, $url, $header));
    }

    public function test_missing_settings_keep_existing_defaults_and_read_only_media_behavior(): void
    {
        $this->bindRequest('home');
        $this->assertSame([], app(StorefrontBrandingDerivativeResolver::class)->candidates(1, '/storage/branding/header/missing.png', new HeaderSetting));
        $this->assertDatabaseCount('header_settings', 0);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('storefrontHeader.template', 'mega_menu')
            ->where('storefrontHeader.is_enabled', true)
            ->missing('storefrontHeader.logoCandidates')
            ->where('storefrontTheme.product_cards', []));
        $this->assertDatabaseCount('header_settings', 1);
        $this->assertDatabaseCount('theme_settings', 0);
    }

    /** @return array{HeaderSetting, string} */
    private function logo(): array
    {
        $path = BrandingImageSlot::Header->directory().'/'.str_repeat('a', 40).'.png';
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        $this->assertIsString($bytes);
        $this->assertTrue(Storage::disk('public')->put($path, $bytes));
        $header = HeaderSetting::singleton();
        $config = $header->config;
        $url = '/storage/'.$path;
        $config['brand']['logo_url'] = $url;
        $config['brand']['display_mode'] = 'logo';
        $header->update(['config' => $config, 'is_enabled' => true]);
        app(BrandingImageDerivativeLifecycle::class)->refresh(BrandingImageSlot::Header);

        return [$header, $url];
    }

    private function bindRequest(string $name, string $uri = '/'): Request
    {
        $request = Request::create($uri, 'GET');
        $route = new Route(['GET'], '/', static fn () => null);
        $route->name($name);
        $request->setRouteResolver(static fn (): Route => $route);
        $this->app->instance('request', $request);

        return $request;
    }
}
