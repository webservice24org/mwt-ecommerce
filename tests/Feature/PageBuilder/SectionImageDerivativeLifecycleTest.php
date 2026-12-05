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
use App\Domain\PageBuilder\Sections\CallToActionSection;
use App\Domain\PageBuilder\Sections\FeaturesBenefitsSection;
use App\Domain\PageBuilder\Sections\TestimonialsSection;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Models\Page;
use App\Models\PageSection;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SectionImageDerivativeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'section_image_derivatives';

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a5b-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.section_upload_enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function lifecycle(): SectionImageDerivativeLifecycle
    {
        return app(SectionImageDerivativeLifecycle::class);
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

    /** @return array<string, mixed> */
    private function content(?string $path): array
    {
        return ['heading' => 'Content', 'body' => 'Body', 'image' => $path === null ? null : '/storage/'.$path, 'image_alt' => null, 'alignment' => 'left'];
    }

    /** @param array<string, mixed> $config */
    private function create(Page $page, SectionType $type, string $template, array $config): PageSection
    {
        return app(CreatePageSectionAction::class)->execute($page, new CreatePageSectionData($type, $template, $config, SectionLayoutData::default()));
    }

    /** @param array<string, mixed> $config */
    private function update(PageSection $section, SectionType $type, string $template, array $config, bool $enabled = true): PageSection
    {
        return app(UpdatePageSectionAction::class)->execute($section, new UpdatePageSectionData($type, $template, $config, SectionLayoutData::default(), $enabled));
    }

    public function test_content_generation_private_integrity_and_repeat_safety(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        $page = $this->page();
        $path = $this->original($page);
        $original = Storage::disk('public')->get($path);
        $section = $this->create($page, SectionType::Content, 'image_text', $this->content($path));
        $result = $this->lifecycle()->refresh($page->id, $section->id);
        self::assertSame('ready', $result[$path]['card']);
        $this->assertDatabaseCount(self::TABLE, 2);
        $row = DB::table(self::TABLE)->where('profile', 'card')->first();
        self::assertNotNull($row);
        self::assertSame(hash('sha256', $path), $row->source_key);
        self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
        Storage::disk('public')->assertMissing($row->derivative_path);
        self::assertSame($result, $this->lifecycle()->refresh($page->id, $section->id));
        $this->assertDatabaseCount(self::TABLE, 2);
        self::assertSame($original, Storage::disk('public')->get($path));
    }

    public function test_content_template_switch_and_disable_revoke_metadata(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, SectionType::Content, 'centered_content', $this->content($path));
        $this->lifecycle()->refresh($page->id, $section->id);
        $ids = DB::table(self::TABLE)->orderBy('id')->pluck('id')->all();
        $section = $this->update($section, SectionType::Content, 'text_image', $this->content($path));
        self::assertSame($ids, DB::table(self::TABLE)->orderBy('id')->pluck('id')->all());
        $section = $this->update($section, SectionType::Content, 'text', $this->content($path));
        $this->assertDatabaseCount(self::TABLE, 0);
        $section = $this->update($section, SectionType::Content, 'image_text', $this->content($path));
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 2);
        $this->update($section, SectionType::Content, 'image_text', $this->content($path), false);
        $this->assertDatabaseCount(self::TABLE, 0);
        Storage::disk('public')->assertExists($path);
    }

    public function test_cta_color_mode_and_type_switch_remove_obsolete_profiles(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $config = array_replace((new CallToActionSection)->defaultConfigForTemplate('high_impact'), ['background_type' => 'image', 'background_image' => '/storage/'.$path]);
        $section = $this->create($page, SectionType::CallToAction, 'high_impact', $config);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 3);
        $section = $this->update($section, SectionType::CallToAction, 'contact_grid', array_replace($config, ['background_type' => 'color']));
        $this->assertDatabaseCount(self::TABLE, 0);
        $section = $this->update($section, SectionType::CallToAction, 'split_lead_capture', $config);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 3);
        $testimonials = array_replace((new TestimonialsSection)->defaultConfigForTemplate('card_slider'), ['items' => [['name' => 'Customer', 'quote' => 'Review', 'image' => '/storage/'.$path]]]);
        $section = $this->update($section, SectionType::Testimonials, 'card_slider', $testimonials);
        $this->assertDatabaseCount(self::TABLE, 1);
        $this->assertDatabaseMissing(self::TABLE, ['profile' => 'hero']);
        $this->assertDatabaseMissing(self::TABLE, ['profile' => 'detail']);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 2);
        $this->assertDatabaseHas(self::TABLE, ['profile' => 'thumbnail', 'source_path' => $path]);
    }

    public function test_feature_grid_deduplication_reorder_and_icon_mode(): void
    {
        $page = $this->page();
        $first = $this->original($page, 'oriented.jpg', 'first');
        $second = $this->original($page, 'oriented.jpg', 'second');
        $items = [['title' => 'One', 'image' => '/storage/'.$first], ['title' => 'Two', 'image' => '/storage/'.$second], ['title' => 'Three', 'image' => '/storage/'.$first]];
        $config = array_replace((new FeaturesBenefitsSection)->defaultConfigForTemplate('image_grid'), ['items' => $items]);
        $section = $this->create($page, SectionType::FeaturesBenefits, 'image_grid', $config);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 4);
        $ids = DB::table(self::TABLE)->orderBy('id')->pluck('id')->all();
        $section = $this->update($section, SectionType::FeaturesBenefits, 'image_grid', array_replace($config, ['items' => array_reverse($items)]));
        self::assertSame($ids, DB::table(self::TABLE)->orderBy('id')->pluck('id')->all());
        $section = $this->update($section, SectionType::FeaturesBenefits, 'image_grid', array_replace($config, ['items' => [$items[1]]]));
        $this->assertDatabaseCount(self::TABLE, 2);
        $this->assertDatabaseMissing(self::TABLE, ['source_path' => $first]);
        $this->update($section, SectionType::FeaturesBenefits, 'icon_grid', $config);
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_cross_page_remote_missing_and_changed_sources(): void
    {
        $page = $this->page();
        $other = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, SectionType::Content, 'image_text', $this->content($path));
        $this->lifecycle()->refresh($page->id, $section->id);
        self::assertSame(['section' => ['status' => 'owner_unavailable']], $this->lifecycle()->refresh($other->id, $section->id));
        $this->assertDatabaseCount(self::TABLE, 2);
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/photo.jpg');
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseHas(self::TABLE, ['source_path' => $path, 'source_sha256' => hash('sha256', $bytes)]);
        Storage::disk('public')->delete($path);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh($page->id, $section->id)[$path]);
        $this->assertDatabaseCount(self::TABLE, 0);
        $section = $this->update($section, SectionType::Content, 'image_text', $this->content($this->original($other)));
        self::assertSame(['section' => ['status' => 'source_unavailable']], $this->lifecycle()->refresh($page->id, $section->id));
        $section = $this->update($section, SectionType::Content, 'image_text', array_replace($this->content(null), ['image' => 'https://example.com/image.png']));
        self::assertSame(['section' => ['status' => 'source_unavailable']], $this->lifecycle()->refresh($page->id, $section->id));
        $this->assertDatabaseCount(self::TABLE, 0);
    }

    public function test_opt_in_creation_duplication_and_cascade(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, SectionType::Content, 'image_text', $this->content($path));
        $this->assertDatabaseCount(self::TABLE, 0);
        config(['image-derivatives.section_upload_enabled' => true]);
        $section = $this->update($section, SectionType::Content, 'image_text', $this->content($path));
        $this->assertDatabaseCount(self::TABLE, 2);
        $created = $this->create($page, SectionType::Content, 'image_text', $this->content($path));
        $this->assertDatabaseCount(self::TABLE, 4);
        app(DeletePageSectionAction::class)->execute($created);
        $copy = app(DuplicatePageSectionAction::class)->execute($page, $section);
        $this->assertDatabaseHas(self::TABLE, ['page_section_id' => $copy->id, 'source_path' => $path]);
        $this->assertDatabaseCount(self::TABLE, 4);
        app(DeletePageSectionAction::class)->execute($section);
        $this->assertDatabaseCount(self::TABLE, 2);
        app(DeletePageAction::class)->execute($page);
        $this->assertDatabaseCount(self::TABLE, 0);
        Storage::disk('public')->assertExists($path);
    }

    public function test_classic_mode_revokes_and_requires_reconciliation(): void
    {
        $page = $this->page();
        $path = $this->original($page, 'oriented.jpg');
        $section = $this->create($page, SectionType::Content, 'image_text', $this->content($path));
        $this->lifecycle()->refresh($page->id, $section->id);
        app(UpdatePageAction::class)->execute($page, new UpdatePageData($page->type, $page->layout, $page->show_breadcrumbs, $page->title, $page->slug, $page->status, PageContentMode::Classic, null, null, null, $page->published_at));
        $this->assertDatabaseCount(self::TABLE, 0);
        self::assertSame(['section' => ['status' => 'source_unavailable']], $this->lifecycle()->refresh($page->id, $section->id));
        $page->refresh()->update(['content_mode' => PageContentMode::Builder]);
        $this->lifecycle()->refresh($page->id, $section->id);
        $this->assertDatabaseCount(self::TABLE, 2);
    }

    public function test_outer_rollback_preserves_registry_and_drops_callback(): void
    {
        $page = $this->page();
        $old = $this->original($page, 'oriented.jpg', 'old');
        $new = $this->original($page, 'alpha.png', 'new');
        $section = $this->create($page, SectionType::Content, 'image_text', $this->content($old));
        $this->lifecycle()->refresh($page->id, $section->id);
        config(['image-derivatives.section_upload_enabled' => true]);
        DB::beginTransaction();
        try {
            $this->update($section, SectionType::Content, 'image_text', $this->content($new));
            $this->assertDatabaseCount(self::TABLE, 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount(self::TABLE, 2);
        $this->assertDatabaseHas(self::TABLE, ['source_path' => $old]);
        self::assertDirectoryDoesNotExist(storage_path('app/private/mwt-image-derivatives-v1'));
    }
}
