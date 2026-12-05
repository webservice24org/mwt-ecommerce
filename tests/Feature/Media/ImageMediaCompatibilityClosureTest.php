<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\PageBuilder\Actions\CreatePageSectionAction;
use App\Domain\PageBuilder\Actions\DeletePageAction;
use App\Domain\PageBuilder\Actions\UpdatePageAction;
use App\Domain\PageBuilder\Data\CreatePageSectionData;
use App\Domain\PageBuilder\Data\SectionLayoutData;
use App\Domain\PageBuilder\Data\UpdatePageData;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Models\Page;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ImageMediaCompatibilityClosureTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'promotional_banner_derivatives' => 3,
        'hero_image_derivatives' => 3,
        'section_image_derivatives' => 2,
    ];

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a5d-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config([
            'image-derivatives.banner_upload_enabled' => false,
            'image-derivatives.hero_upload_enabled' => false,
            'image-derivatives.section_upload_enabled' => false,
            'image-derivatives.classic_page_upload_enabled' => false,
            'tiptap-editor.image_upload.disk' => 'public',
        ]);
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for closure.');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function original(string $path): string
    {
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);
        self::assertTrue(Storage::disk('public')->put($path, $bytes));

        return $bytes;
    }

    /** @return array{int, int, int} */
    private function stageBuilder(Page $page, string $path): array
    {
        $url = '/storage/'.$path;
        $action = app(CreatePageSectionAction::class);
        $banner = $action->execute($page, new CreatePageSectionData(SectionType::PromotionalBanner, 'image_banner', [
            'heading' => 'Sale', 'description' => '', 'image' => $url, 'cta_label' => null, 'cta_url' => null, 'alignment' => 'center',
        ], SectionLayoutData::default()));
        $hero = $action->execute($page, new CreatePageSectionData(SectionType::Hero, 'image_slider', [
            'slides' => [['image' => $url]],
        ], SectionLayoutData::default()));
        $section = $action->execute($page, new CreatePageSectionData(SectionType::Content, 'image_text', [
            'heading' => 'Content', 'body' => 'Body', 'image' => $url, 'image_alt' => null, 'alignment' => 'left',
        ], SectionLayoutData::default()));
        self::assertSame('ready', app(PromotionalBannerDerivativeLifecycle::class)->refresh($page->id, $banner->id)['card']);
        self::assertSame('ready', app(HeroImageDerivativeLifecycle::class)->refresh($page->id, $hero->id)[$path]['card']);
        self::assertSame('ready', app(SectionImageDerivativeLifecycle::class)->refresh($page->id, $section->id)[$path]['card']);

        return [$banner->id, $hero->id, $section->id];
    }

    private function switchMode(Page $page, PageContentMode $mode): Page
    {
        return app(UpdatePageAction::class)->execute($page, new UpdatePageData(
            $page->type, $page->layout, $page->show_breadcrumbs, $page->title, $page->slug, $page->status, $mode, $page->content, $page->meta_title, $page->meta_description, $page->published_at,
        ));
    }

    public function test_combined_registries_mode_switch_rollback_and_shared_bytes(): void
    {
        $page = Page::factory()->create(['content_mode' => PageContentMode::Builder])->refresh();
        $other = Page::factory()->create(['content_mode' => PageContentMode::Builder])->refresh();
        $path = 'page-builder/pages/'.$page->id.'/images/shared.png';
        $otherPath = 'page-builder/pages/'.$other->id.'/images/shared.png';
        $bytes = $this->original($path);
        $this->original($otherPath);
        [$banner, $hero, $section] = $this->stageBuilder($page, $path);
        $this->stageBuilder($other, $otherPath);
        $ids = [$banner, $hero, $section];
        $shared = [];
        foreach (array_keys(self::TABLES) as $index => $table) {
            $row = DB::table($table)->where('page_section_id', $ids[$index])->where('profile', 'card')->first();
            self::assertNotNull($row);
            $shared[] = $row->derivative_path;
            self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
            Storage::disk('public')->assertMissing($row->derivative_path);
        }
        self::assertCount(1, array_unique($shared));
        DB::beginTransaction();
        try {
            $this->switchMode($page, PageContentMode::Classic);
            foreach (self::TABLES as $table => $count) {
                $this->assertDatabaseCount($table, $count);
                $this->assertDatabaseMissing($table, ['source_path' => $path]);
            }
        } finally {
            DB::rollBack();
        }
        self::assertSame(PageContentMode::Builder, $page->refresh()->content_mode);
        foreach (self::TABLES as $table => $count) {
            $this->assertDatabaseCount($table, $count * 2);
        }
        $page = $this->switchMode($page, PageContentMode::Classic);
        foreach (self::TABLES as $table => $count) {
            $this->assertDatabaseCount($table, $count);
            $this->assertDatabaseHas($table, ['source_path' => $otherPath]);
        }
        // Seed an already attached permanent figure; actual finalization is covered by the editor lifecycle suite.
        $classic = 'page-builder/pages/'.$page->id.'/classic-media/classic-page-'.Str::uuid()->toString().'.png';
        $this->original($classic);
        $page->update(['content' => '<figure data-mw-image="true" data-mw-path="'.$classic.'"><img src="/storage/'.$classic.'" alt="Owned"></figure>']);
        self::assertSame('ready', app(EditorImageDerivativeLifecycle::class)->refresh(EditorImageOwner::ClassicPage, $page->id)[$classic]['card']);
        $this->assertDatabaseCount('classic_page_image_derivatives', 2);
        $page = $this->switchMode($page->refresh(), PageContentMode::Builder);
        $this->assertDatabaseCount('classic_page_image_derivatives', 0);
        foreach (self::TABLES as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        app(DeletePageAction::class)->execute($other);
        foreach (self::TABLES as $table => $count) {
            $this->assertDatabaseCount($table, 0);
        }
        self::assertSame($bytes, Storage::disk('public')->get($path));
        Storage::disk('public')->assertExists([$otherPath, $classic]);
        self::assertFileExists(storage_path('app/private/'.$shared[0]));
    }

    public function test_private_derivatives_do_not_enter_published_or_draft_page_payloads(): void
    {
        $published = Page::factory()->published()->create(['content_mode' => PageContentMode::Builder])->refresh();
        $draft = Page::factory()->create(['content_mode' => PageContentMode::Builder])->refresh();
        foreach ([$published, $draft] as $page) {
            $path = 'page-builder/pages/'.$page->id.'/images/closure.png';
            $this->original($path);
            $this->stageBuilder($page, $path);
        }
        $response = $this->get(route('frontend.pages.show', $published->slug));
        $response->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('Frontend/Pages/Show')
            ->has('page.sections', 3)
            ->where('page.sections.0.config.image', '/storage/page-builder/pages/'.$published->id.'/images/closure.png'));
        foreach (array_keys(self::TABLES) as $table) {
            foreach (DB::table($table)->where('status', 'ready')->get() as $row) {
                $response->assertDontSee(basename($row->derivative_path), false);
                $response->assertDontSee($row->derivative_sha256, false);
                Storage::disk('public')->assertMissing($row->derivative_path);
            }
        }
        $response->assertDontSee('mwt-image-derivatives-v1', false);
        $response->assertDontSee('derivative_path', false);
        $this->get(route('frontend.pages.show', $draft->slug))->assertNotFound();
    }
}
