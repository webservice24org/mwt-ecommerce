<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\PageStatus;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Models\Page;
use App\Models\PageSection;
use App\Support\Media\Delivery\StorefrontBuilderDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class StorefrontBuilderDerivativeDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7e1-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.storefront_delivery_enabled' => true]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function page(): Page
    {
        return Page::factory()->published()->create(['content_mode' => PageContentMode::Builder])->refresh();
    }

    private function original(Page $page, string $name = 'image'): string
    {
        $path = 'page-builder/pages/'.$page->id.'/images/'.$name.'.png';
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    /** @param array<string, mixed> $config */
    private function section(Page $page, SectionType $type, string $template, array $config): PageSection
    {
        return PageSection::factory()->create(['page_id' => $page->id, 'type' => $type, 'template' => $template, 'config' => $config, 'is_enabled' => true])->refresh();
    }

    private function hero(Page $page, string $path): PageSection
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        $section = $this->section($page, SectionType::Hero, 'image_slider', ['slides' => [['image' => '/storage/'.$path]]]);
        $result = app(HeroImageDerivativeLifecycle::class)->refresh($page->id, $section->id);
        self::assertSame('ready', $result[$path]['card']);

        return $section;
    }

    private function url(Page $page, PageSection $section, string $path): string
    {
        $result = app(StorefrontBuilderDerivativeResolver::class)->pageCandidates($page->id, [$section->id]);
        self::assertNotEmpty($result[$section->id]['/storage/'.$path] ?? []);

        return $result[$section->id]['/storage/'.$path][0]['url'];
    }

    public function test_all_three_registries_resolve_in_four_queries_and_serve_verified_bytes(): void
    {
        $page = $this->page();
        $path = $this->original($page);
        $hero = $this->hero($page, $path);
        $banner = $this->section($page, SectionType::PromotionalBanner, 'image_banner', ['image' => '/storage/'.$path]);
        $content = $this->section($page, SectionType::Content, 'image_text', ['image' => '/storage/'.$path]);
        app(PromotionalBannerDerivativeLifecycle::class)->refresh($page->id, $banner->id);
        app(SectionImageDerivativeLifecycle::class)->refresh($page->id, $content->id);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $result = app(StorefrontBuilderDerivativeResolver::class)->pageCandidates($page->id, [$hero->id, $banner->id, $content->id, $hero->id]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        self::assertCount(4, $queries);
        self::assertSame([$hero->id, $banner->id, $content->id], array_keys($result));
        foreach ($result as $sources) {
            $url = $sources['/storage/'.$path][0]['url'];
            $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->head($url)->assertOk();
        }
        self::assertSame(file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png'), Storage::disk('public')->get($path));
    }

    public function test_draft_future_classic_disabled_and_deleted_sections_revoke_http_delivery(): void
    {
        $page = $this->page();
        $path = $this->original($page);
        $section = $this->hero($page, $path);
        $url = $this->url($page, $section, $path);
        $this->get($url)->assertOk();
        $page->update(['status' => PageStatus::Draft]);
        $this->get($url)->assertNotFound();
        $page->update(['status' => PageStatus::Published, 'published_at' => now()->addDay()]);
        $this->get($url)->assertNotFound();
        $page->update(['published_at' => now()->subDay(), 'content_mode' => PageContentMode::Classic]);
        $this->get($url)->assertNotFound();
        $page->update(['content_mode' => PageContentMode::Builder]);
        $section->update(['is_enabled' => false]);
        $this->get($url)->assertNotFound();
        $section->update(['is_enabled' => true]);
        $this->get($url)->assertOk();
        $section->delete();
        $this->get($url)->assertNotFound();
    }

    public function test_source_membership_and_owner_identity_are_authoritative(): void
    {
        $page = $this->page();
        $first = $this->original($page, 'first');
        $second = $this->original($page, 'second');
        $hero = $this->hero($page, $first);
        $other = $this->hero($page, $second);
        $url = $this->url($page, $hero, $first);
        $resolver = app(StorefrontBuilderDerivativeResolver::class);
        self::assertSame([], $resolver->pageCandidates($this->page()->id, [$hero->id]));
        $this->get(str_replace('/builder/'.$hero->id.'/', '/builder/'.$other->id.'/', $url))->assertNotFound();
        $this->get(str_replace(hash('sha256', $first), hash('sha256', $second), $url))->assertNotFound();
        $hero->update(['template' => 'static', 'config' => ['slides' => [['image' => '/storage/'.$first, 'background_image' => '/storage/'.$second]]]]);
        self::assertSame([], $resolver->pageCandidates($page->id, [$hero->id]));
        $this->get($url)->assertNotFound();
    }

    public function test_stale_original_and_corrupt_derivative_fail_closed(): void
    {
        $page = $this->page();
        $path = $this->original($page);
        $section = $this->hero($page, $path);
        $url = $this->url($page, $section, $path);
        $row = DB::table('hero_image_derivatives')->where('page_section_id', $section->id)->where('profile', 'card')->first();
        self::assertNotNull($row);
        $file = storage_path('app/private/'.$row->derivative_path);
        $bytes = file_get_contents($file);
        self::assertIsString($bytes);
        file_put_contents($file, 'invalid');
        $this->get($url)->assertNotFound();
        file_put_contents($file, $bytes);
        Storage::disk('public')->put($path, 'changed');
        $this->get($url)->assertNotFound();
        self::assertSame([], app(StorefrontBuilderDerivativeResolver::class)->pageCandidates($page->id, [$section->id]));
    }

    public function test_disabled_empty_and_oversized_batches_perform_no_queries(): void
    {
        $resolver = app(StorefrontBuilderDerivativeResolver::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertSame([], $resolver->pageCandidates(1, []));
        self::assertSame([], $resolver->pageCandidates(1, [0]));
        self::assertSame([], $resolver->pageCandidates(1, range(1, 33)));
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        self::assertSame([], $resolver->pageCandidates(1, [1]));
        self::assertNull($resolver->bytes(1, str_repeat('a', 64), 'card', str_repeat('b', 64)));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        self::assertSame([], $queries);
    }
}
