<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\PageStatus;
use App\Domain\PageBuilder\Enums\PageType;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Models\Page;
use App\Models\PageSection;
use App\Support\Media\Delivery\StorefrontBuilderImageProps;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontBuilderResponsiveIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7e2-'.bin2hex(random_bytes(8));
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

    public function test_published_homepage_receives_response_only_candidates_and_disabled_flag_clears_them(): void
    {
        $page = $this->page();
        $page->update(['type' => PageType::Home]);
        $path = $this->original($page);
        $hero = $this->hero($page, $path);
        $originalConfig = $hero->config;
        $this->get(route('home'))->assertOk()->assertSee('data-mwt-critical-image-preload', false)->assertSee('imagesizes="100vw"', false)->assertInertia(fn (Assert $response) => $response
            ->component('Frontend/Home')->where('builderPage.id', $page->id)
            ->where('builderPage.sections.0.config.slides.0.image', '/storage/'.$path)
            ->has('builderImageCandidates.'.$hero->id)
            ->missing('builderPage.sections.0.config.candidates'));
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        $this->get(route('home'))->assertOk()->assertDontSee('data-mwt-critical-image-preload', false)->assertInertia(fn (Assert $response) => $response
            ->where('builderImageCandidates', [])->where('builderPage.sections.0.config.slides.0.image', '/storage/'.$path));
        self::assertSame($originalConfig, $hero->refresh()->config);
    }

    public function test_published_standard_page_candidates_follow_current_section_visibility(): void
    {
        $page = $this->page();
        $path = $this->original($page);
        $hero = $this->hero($page, $path);
        $url = route('frontend.pages.show', $page->slug);
        $this->get($url)->assertOk()->assertSee('data-mwt-critical-image-preload', false)->assertInertia(fn (Assert $response) => $response
            ->component('Frontend/Pages/Show')->has('builderImageCandidates.'.$hero->id)
            ->where('page.sections.0.config.slides.0.image', '/storage/'.$path));
        $hero->update(['is_enabled' => false]);
        $this->get($url)->assertOk()->assertDontSee('data-mwt-critical-image-preload', false)->assertInertia(fn (Assert $response) => $response
            ->has('page.sections', 0)->where('builderImageCandidates', []));
        $page->update(['status' => PageStatus::Draft]);
        $this->get($url)->assertNotFound();
    }

    public function test_classic_page_has_no_builder_candidates_even_with_existing_registry(): void
    {
        $page = $this->page();
        $this->hero($page, $this->original($page));
        $page->update(['content_mode' => PageContentMode::Classic]);
        $this->get(route('frontend.pages.show', $page->slug))->assertOk()->assertDontSee('data-mwt-critical-image-preload', false)->assertInertia(fn (Assert $response) => $response
            ->where('page.content_mode', 'classic')->has('page.sections', 0)->where('builderImageCandidates', []));
    }

    public function test_response_adapter_filters_catalog_sections_and_disabled_path_has_no_queries(): void
    {
        $page = $this->page();
        $path = $this->original($page);
        $hero = $this->hero($page, $path);
        $adapter = app(StorefrontBuilderImageProps::class);
        $sections = [['id' => $hero->id, 'type' => 'product_collection']];
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertSame([], $adapter->resolve($page->id, $sections));
        $sections[] = ['id' => $hero->id, 'type' => 'hero'];
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        self::assertSame([], $adapter->resolve($page->id, $sections));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        self::assertSame([], $queries);
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        $candidates = $adapter->resolve($page->id, $sections);
        self::assertNotEmpty($candidates[$hero->id]['/storage/'.$path] ?? []);
    }
}
