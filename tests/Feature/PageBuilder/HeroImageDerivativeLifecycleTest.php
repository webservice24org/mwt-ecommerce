<?php

declare(strict_types=1);

namespace Tests\Feature\PageBuilder;

use App\Domain\PageBuilder\Actions\CreatePageSectionAction;
use App\Domain\PageBuilder\Actions\DeletePageAction;
use App\Domain\PageBuilder\Actions\DeletePageSectionAction;
use App\Domain\PageBuilder\Actions\DuplicatePageSectionAction;
use App\Domain\PageBuilder\Actions\UpdatePageAction;
use App\Domain\PageBuilder\Actions\UpdatePageSectionAction;
use App\Domain\PageBuilder\Data\CreatePageSectionData;
use App\Domain\PageBuilder\Data\SectionLayoutData;
use App\Domain\PageBuilder\Data\UpdatePageData;
use App\Domain\PageBuilder\Data\UpdatePageSectionData;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Models\Page;
use App\Models\PageSection;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class HeroImageDerivativeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'hero_image_derivatives';

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a5a-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.hero_upload_enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function lifecycle(): HeroImageDerivativeLifecycle
    {
        return app(HeroImageDerivativeLifecycle::class);
    }

    private function page(): Page
    {
        return Page::factory()->create(['content_mode' => PageContentMode::Builder])->refresh();
    }

    private function original(Page $page, string $fixture = 'alpha.png', string $name = 'original'): string
    {
        $path = 'page-builder/pages/'.$page->id.'/images/'.$name.'.'.pathinfo($fixture, PATHINFO_EXTENSION);
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/'.$fixture);
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    /** @param list<array<string, mixed>> $slides */
    private function create(Page $page, array $slides, string $template = 'image_slider'): PageSection
    {
        return app(CreatePageSectionAction::class)->execute($page, new CreatePageSectionData(SectionType::Hero, $template, ['slides' => $slides], SectionLayoutData::default()));
    }

    /** @param list<array<string, mixed>> $slides */
    private function update(PageSection $section, array $slides, string $template = 'image_slider', bool $enabled = true): PageSection
    {
        return app(UpdatePageSectionAction::class)->execute($section, new UpdatePageSectionData(SectionType::Hero, $template, ['slides' => $slides], SectionLayoutData::default(), $enabled));
    }

    public function test_multiple_sources_generate_private_metadata_and_deduplicate_repeated_slides(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        $page = $this->page();
        $first = $this->original($page, 'alpha.png', 'first');
        $second = $this->original($page, 'alpha.png', 'second');
        $original = Storage::disk('public')->get($first);
        $section = $this->create($page, [['image' => '/storage/'.$first], ['image' => '/storage/'.$second], ['image' => '/storage/'.$first]]);
        $result = $this->lifecycle()->refresh($page->id, $section->id);
        self::assertSame('ready', $result[$first]['card']);
        self::assertSame('ready', $result[$second]['card']);
        $this->assertDatabaseCount(self::TABLE, 6);
        $row = DB::table(self::TABLE)->where('source_path', $first)->where('profile', 'card')->first();
        self::assertNotNull($row);
        self::assertSame(hash('sha256', $first), $row->source_key);
        self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
        Storage::disk('public')->assertMissing($row->derivative_path);
        self::assertSame($result, $this->lifecycle()->refresh($page->id, $section->id));
        $this->assertDatabaseCount(self::TABLE, 6);
        self::assertSame($original, Storage::disk('public')->get($first));
    }

    public function test_templates_only_select_rendered_fields_and_static_first_slide(): void
    {
        $page = $this->page();
        $first = $this->original($page, 'oriented.jpg', 'first');
        $second = $this->original($page, 'oriented.jpg', 'second');
        $slides = [['image' => '/storage/'.$second, 'background_image' => '/storage/'.$first], ['background_image' => '/storage/'.$second]];
        $section = $this->create($page, $slides, 'static');
        self::assertSame([$first], array_keys($this->lifecycle()->refresh($page->id, $section->id)));
        $this->assertDatabaseCount(self::TABLE, 3);
        $section = $this->update($section, $slides, 'content_slider');
        self::assertSame([$first, $second], array_keys($this->lifecycle()->refresh($page->id, $section->id)));
        $this->assertDatabaseCount(self::TABLE, 6);
        $section = $this->update($section, $slides, 'image_slider');
        $this->assertDatabaseCount(self::TABLE, 3);
        self::assertSame([$second], array_keys($this->lifecycle()->refresh($page->id, $section->id)));
        $this->assertDatabaseMissing(self::TABLE, ['source_path' => $first]);
    }

    public function test_wrong_owner_remote_missing_and_oversized_slider_are_excluded(): void
    {
        $page = $this->page();
        $other = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $slides = [['image' => '/storage/'.$path], ['image' => '/storage/'.$this->original($other)], ['image' => 'https://example.com/hero.png']];
        $section = $this->create($page, $slides);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 3);
        self::assertSame(['section' => ['status' => 'owner_unavailable']], $this->lifecycle()->refresh($other->id, $section->id));
        $this->assertDatabaseCount(self::TABLE, 3);
        $section = $this->update($section, array_fill(0, 13, ['image' => '/storage/'.$path]));
        $this->assertDatabaseCount(self::TABLE, 0);
        self::assertSame(['section' => ['status' => 'source_unavailable']], $this->lifecycle()->refresh($page->id, $section->id));
        $section = $this->update($section, $slides);
        Storage::disk('public')->delete($path);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($page->id, $section->id)[$path]);
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_reorder_preserves_metadata_and_replacement_or_disable_revokes(): void
    {
        $page = $this->page();
        $first = $this->original($page, 'oriented.jpg', 'first');
        $second = $this->original($page, 'oriented.jpg', 'second');
        $slides = [['image' => '/storage/'.$first], ['image' => '/storage/'.$second]];
        $section = $this->create($page, $slides);
        $this->lifecycle()->refresh($page->id, $section->id);
        $ids = DB::table(self::TABLE)->orderBy('id')->pluck('id')->all();
        $section = $this->update($section, array_reverse($slides));
        self::assertSame($ids, DB::table(self::TABLE)->orderBy('id')->pluck('id')->all());
        $section = $this->update($section, [$slides[1]]);
        $this->assertDatabaseCount(self::TABLE, 3);
        $this->assertDatabaseMissing(self::TABLE, ['source_path' => $first]);
        $this->update($section, [$slides[1]], 'image_slider', false);
        $this->assertDatabaseCount(self::TABLE, 0);
        Storage::disk('public')->assertExists($first);
    }

    public function test_opt_in_create_duplicate_and_cascade_deletion(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $slides = [['image' => '/storage/'.$path]];
        $section = $this->create($page, $slides);
        $this->assertDatabaseCount(self::TABLE, 0);
        config(['image-derivatives.hero_upload_enabled' => true]);
        $section = $this->update($section, $slides);
        $this->assertDatabaseCount(self::TABLE, 3);
        $created = $this->create($page, $slides);
        $this->assertDatabaseCount(self::TABLE, 6);
        app(DeletePageSectionAction::class)->execute($created);
        $copy = app(DuplicatePageSectionAction::class)->execute($page, $section);
        $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $copy->id, 'source_path' => $path]);
        $this->assertDatabaseCount(self::TABLE, 6);
        app(DeletePageSectionAction::class)->execute($section);
        $this->assertDatabaseCount(self::TABLE, 3);
        app(DeletePageAction::class)->execute($page);
        $this->assertDatabaseCount(self::TABLE, 0);
        Storage::disk('public')->assertExists($path);
    }

    public function test_classic_mode_and_section_type_change_revoke(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $slides = [['image' => '/storage/'.$path]];
        $section = $this->create($page, $slides);
        $this->lifecycle()->refresh($page->id, $section->id);
        app(UpdatePageAction::class)->execute($page, new UpdatePageData($page->type, $page->layout, $page->show_breadcrumbs, $page->title, $page->slug, $page->status, PageContentMode::Classic, null, null, null, $page->published_at));
        $this->assertDatabaseCount(self::TABLE, 0);
        self::assertSame(['section' => ['status' => 'source_unavailable']], $this->lifecycle()->refresh($page->id, $section->id));
        $page->refresh()->update(['content_mode' => PageContentMode::Builder]);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 3);
        app(UpdatePageSectionAction::class)->execute($section, new UpdatePageSectionData(SectionType::Content, 'text', ['heading' => 'Content', 'body' => 'Body', 'image' => null, 'image_alt' => null, 'alignment' => 'left'], SectionLayoutData::default(), true));
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_outer_rollback_preserves_registry_and_drops_callback(): void
    {
        $page = $this->page();
        $old = $this->original($page, 'oriented.jpg', 'old');
        $new = $this->original($page, 'alpha.png', 'new');
        $section = $this->create($page, [['image' => '/storage/'.$old]]);
        $this->lifecycle()->refresh($page->id, $section->id);
        config(['image-derivatives.hero_upload_enabled' => true]);
        DB::beginTransaction();
        try {
            $this->update($section, [['image' => '/storage/'.$new]]);
            $this->assertDatabaseCount(self::TABLE, 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount(self::TABLE, 3);
        $this->assertDatabaseHas(self::TABLE, ['source_path' => $old]);
        self::assertDirectoryDoesNotExist(storage_path('app/private/mwt-image-derivatives-v1'));
    }

    public function test_same_path_content_change_reconciles_digest(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, [['image' => '/storage/'.$path]]);
        $this->lifecycle()->refresh($page->id, $section->id);
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/photo.jpg');
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 3);
        $this->assertDatabaseHas(self::TABLE, ['source_path' => $path, 'source_sha256' => hash('sha256', $bytes)]);
    }
}
