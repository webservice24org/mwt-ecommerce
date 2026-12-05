<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\PageBuilder\Actions\CreatePageSectionAction;
use App\Domain\PageBuilder\Data\CreatePageSectionData;
use App\Domain\PageBuilder\Data\SectionLayoutData;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\WebsiteSettings\BrandingImageSlot;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HeaderSetting;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Derivatives\ImageBackfillPlan;
use App\Support\Media\Derivatives\ImageBackfillRun;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeReclamation;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\ImageDerivativeWorkLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ImageQueueBackfillClosureTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    /** @var array<string, string> */
    private array $originals = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a6f-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['tiptap-editor.image_upload.disk' => 'public']);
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
        $this->originals[$path] = hash('sha256', $bytes);

        return $path;
    }

    private function figure(string $path): string
    {
        return '<figure data-mw-image="true" data-mw-path="'.$path.'"><img src="/storage/'.$path.'" alt="Owned"></figure>';
    }

    /** @return list<array{ImageDerivativeWork, list<string>}> */
    private function fixtures(): array
    {
        $product = Product::factory()->create();
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $this->original('catalog/products/'.$product->id.'/images/closure.png')]);
        $category = Category::factory()->create(['image_path' => $this->original('catalog/categories/closure.png')]);
        $brand = Brand::factory()->create(['logo_path' => $this->original('catalog/brands/closure.png')]);
        $header = HeaderSetting::singleton();
        $headerConfig = $header->config;
        $headerConfig['brand']['logo_url'] = '/storage/'.$this->original(BrandingImageSlot::Header->directory().'/'.str_repeat('a', 40).'.png');
        $headerConfig['brand']['display_mode'] = 'logo';
        $header->update(['config' => $headerConfig, 'is_enabled' => true]);
        $builder = Page::factory()->create(['content_mode' => PageContentMode::Builder])->refresh();
        $url = '/storage/'.$this->original('page-builder/pages/'.$builder->id.'/images/closure.png');
        $action = app(CreatePageSectionAction::class);
        $banner = $action->execute($builder, new CreatePageSectionData(SectionType::PromotionalBanner, 'image_banner', [
            'heading' => 'Sale', 'description' => '', 'image' => $url, 'cta_label' => null, 'cta_url' => null, 'alignment' => 'center',
        ], SectionLayoutData::default()));
        $hero = $action->execute($builder, new CreatePageSectionData(SectionType::Hero, 'image_slider', [
            'slides' => [['image' => $url]],
        ], SectionLayoutData::default()));
        $section = $action->execute($builder, new CreatePageSectionData(SectionType::Content, 'image_text', [
            'heading' => 'Content', 'body' => 'Body', 'image' => $url, 'image_alt' => null, 'alignment' => 'left',
        ], SectionLayoutData::default()));
        $classic = Page::factory()->create(['content_mode' => PageContentMode::Classic]);
        $classic->update(['content' => $this->figure($this->original('page-builder/pages/'.$classic->id.'/classic-media/classic-page-'.Str::uuid()->toString().'.png'))]);
        $product->update(['description' => $this->figure($this->original('editor/images/products/'.$product->id.'/description/'.Str::uuid()->toString().'.png'))]);

        return [
            [new ImageDerivativeWork('product', $image->id, $product->id), ['thumbnail', 'card', 'detail']],
            [new ImageDerivativeWork('category', $category->id), ['thumbnail', 'card']],
            [new ImageDerivativeWork('brand', $brand->id), ['thumbnail', 'card']],
            [new ImageDerivativeWork('branding', 'header_logo'), ['thumbnail', 'card']],
            [new ImageDerivativeWork('banner', $banner->id, $builder->id), ['card', 'detail', 'hero']],
            [new ImageDerivativeWork('hero', $hero->id, $builder->id), ['card', 'detail', 'hero']],
            [new ImageDerivativeWork('section', $section->id, $builder->id), ['card', 'detail']],
            [new ImageDerivativeWork('classic_page', $classic->id), ['card', 'detail']],
            [new ImageDerivativeWork('product_description', $product->id), ['card', 'detail']],
        ];
    }

    /** @param list<array{ImageDerivativeWork, list<string>}> $fixtures */
    private function plan(array $fixtures): ImageBackfillPlan
    {
        $modules = [];
        foreach ($fixtures as [$work, $profiles]) {
            $row = [
                'status' => 'candidate', 'potential_profile_records' => count($profiles),
                'existing_registry_rows' => count($profiles), 'source_checks' => ['header_eligible' => 1], 'profiles' => $profiles,
            ];
            if ($work->module === 'branding') {
                $row['slot'] = $work->ownerId;
            } else {
                $row['owner_id'] = $work->ownerId;
            }
            if ($work->parentId !== null) {
                $row[$work->module === 'product' ? 'product_id' : 'page_id'] = $work->parentId;
            }
            $modules[$work->module] = [
                'owners' => [$row], 'scanned_owners' => 1,
                'owner_statuses' => ['candidate' => 1, 'reconcile_only' => 0, 'no_candidate' => 0],
                'potential_profile_records' => count($profiles), 'complete_for_current_window' => true, 'next_after' => null,
            ];
        }

        return ImageBackfillPlan::parse(json_encode([
            'schema' => 1, 'phase' => '11.3D4A.6A', 'status' => 'PASS', 'mode' => 'read_only_plan', 'baseline_matched' => 332,
            'all_selected_windows_complete' => true, 'options' => ['module' => 'all', 'limit' => 10, 'after' => 0], 'modules' => $modules,
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function registrySnapshot(): array
    {
        $snapshot = [];
        foreach (ImageDerivativeReclamation::TABLES as $table) {
            $rows = [];
            foreach (DB::table($table)->orderBy('profile')->get() as $row) {
                $record = (array) $row;
                unset($record['id'], $record['updated_at']);
                $rows[] = $record;
                if ($row->status === 'ready') {
                    self::assertIsString($row->derivative_path);
                    self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
                    Storage::disk('public')->assertMissing($row->derivative_path);
                }
            }
            $snapshot[$table] = $rows;
        }

        return $snapshot;
    }

    private function drain(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $job = Queue::connection(ImageDerivativeQueue::CONNECTION)->pop(ImageDerivativeQueue::QUEUE);
            self::assertNotNull($job);
            $job->fire();
            self::assertTrue($job->isDeleted());
        }
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_all_nine_saved_modules_sync_and_database_queue_backfill_reconcile(): void
    {
        $fixtures = $this->fixtures();
        foreach ($fixtures as [$work, $profiles]) {
            ImageDerivativeQueue::assertWorkerResult($work->refresh());
        }
        $before = $this->registrySnapshot();
        foreach (ImageDerivativeReclamation::TABLES as $index => $table) {
            self::assertCount(count($fixtures[$index][1]), $before[$table]);
            $this->assertDatabaseHas($table, ['profile' => 'card', 'status' => 'ready']);
        }
        $plan = $this->plan($fixtures);
        $id = ImageBackfillRun::create($plan);
        self::assertSame($id, ImageBackfillRun::create($plan));
        self::assertSame(9, ImageBackfillRun::status($id)['counts']['planned']);
        config(['image-derivatives.queue_enabled' => true]);
        self::assertSame(['queued' => 4, 'coalesced' => 0], ImageBackfillRun::dispatch($id, 4));
        $this->drain(4);
        self::assertSame(4, ImageBackfillRun::status($id)['counts']['completed']);
        self::assertSame(['queued' => 5, 'coalesced' => 0], ImageBackfillRun::dispatch($id, 25));
        $this->drain(5);
        $status = ImageBackfillRun::status($id);
        self::assertSame('completed', $status['status']);
        self::assertSame(9, $status['counts']['completed']);
        self::assertSame(21, $status['estimated_profiles']);
        self::assertSame([], $status['attention_items']);
        self::assertSame(['queued' => 0, 'coalesced' => 0], ImageBackfillRun::dispatch($id, 25));
        $this->assertDatabaseCount(ImageDerivativeWorkLedger::TABLE, 9);
        self::assertSame(9, DB::table(ImageDerivativeWorkLedger::TABLE)->where('state', 'completed')->count());
        self::assertSame($before, $this->registrySnapshot());
        config(['image-derivatives.queue_enabled' => false]);
        $inventory = ImageDerivativeReclamation::plan(10);
        self::assertFalse($inventory['reclamation_blocked']);
        self::assertSame(21, $inventory['registry']['registry_rows']);
        self::assertGreaterThanOrEqual(2, $inventory['filesystem']['shared_files']);
        self::assertSame(0, $inventory['filesystem']['eligible_orphans']);
        foreach ($this->originals as $path => $hash) {
            self::assertSame($hash, hash('sha256', (string) Storage::disk('public')->get($path)));
        }
    }
}
