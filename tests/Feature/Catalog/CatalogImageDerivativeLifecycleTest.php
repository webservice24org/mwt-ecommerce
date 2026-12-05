<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Actions\CreateBrandAction;
use App\Domain\Catalog\Actions\CreateCategoryAction;
use App\Domain\Catalog\Actions\DeleteBrandAction;
use App\Domain\Catalog\Actions\DeleteCategoryAction;
use App\Domain\Catalog\Actions\UpdateBrandAction;
use App\Domain\Catalog\Actions\UpdateCategoryAction;
use App\Domain\Catalog\Data\CreateBrandData;
use App\Domain\Catalog\Data\CreateCategoryData;
use App\Domain\Catalog\Data\UpdateBrandData;
use App\Domain\Catalog\Data\UpdateCategoryData;
use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Models\Brand;
use App\Models\Category;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use App\Support\Media\Derivatives\PrivateImageDerivativeStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CatalogImageDerivativeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a4a-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.catalog_upload_enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function fixture(string $name = 'alpha.png'): string
    {
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/'.$name);
        self::assertIsString($bytes);

        return $bytes;
    }

    private function lifecycle(): CatalogImageDerivativeLifecycle
    {
        return app(CatalogImageDerivativeLifecycle::class);
    }

    public function test_category_and_brand_private_registries_are_independent_and_repeatable(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        $original = $this->fixture();
        $category = Category::factory()->create(['image_path' => 'catalog/categories/a.png']);
        $brand = Brand::factory()->create(['logo_path' => 'catalog/brands/a.png']);
        Storage::disk('public')->put($category->image_path, $original);
        Storage::disk('public')->put($brand->logo_path, $original);
        foreach ([[CatalogImageOwner::Category, $category->id, $category->image_path], [CatalogImageOwner::Brand, $brand->id, $brand->logo_path]] as [$owner, $id, $path]) {
            $first = $this->lifecycle()->refresh($owner, $id);
            self::assertSame('ready', $first['thumbnail']);
            $row = DB::table($owner->table())->where($owner->foreignKey(), $id)->where('profile', 'thumbnail')->first();
            self::assertNotNull($row);
            self::assertSame(hash('sha256', $original), $row->source_sha256);
            self::assertSame(320, (int) $row->width);
            self::assertSame(160, (int) $row->height);
            self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
            Storage::disk('public')->assertMissing($row->derivative_path);
            self::assertSame($first, $this->lifecycle()->refresh($owner, $id));
            $this->assertDatabaseCount($owner->table(), 2);
            $this->assertDatabaseHas($owner->table(), [$owner->foreignKey() => $id, 'profile' => 'thumbnail', 'derivative_path' => $row->derivative_path]);
            self::assertSame($original, Storage::disk('public')->get($path));
        }
        $this->assertDatabaseCount('product_image_derivatives', 0);
    }

    public function test_untrusted_paths_and_missing_owners_are_rejected(): void
    {
        $brand = Brand::factory()->create(['logo_path' => 'catalog/categories/a.png']);
        Storage::disk('public')->put('catalog/categories/a.png', $this->fixture());
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh(CatalogImageOwner::Brand, $brand->id));
        self::assertSame(['source' => 'not_owned'], $this->lifecycle()->refresh(CatalogImageOwner::Brand, $brand->id + 1000));
        $store = app(PrivateImageDerivativeStore::class);
        foreach (['catalog/products/1/images/x.png', 'editor/images/tmp/x.png', 'branding/header/x.png', 'catalog/categories/../x.png', 'https://example.com/a.png'] as $path) {
            self::assertSame('source_path_rejected', $store->stageCatalogImage($path, $this->fixture(), ImageDerivativeProfile::Thumbnail)['status']);
        }
        self::assertSame('source_path_rejected', $store->stage('catalog/categories/a.png', $this->fixture(), ImageDerivativeProfile::Thumbnail)['status']);
        $this->assertDatabaseCount('brand_image_derivatives', 0);
        self::assertDirectoryDoesNotExist(storage_path('app/private/mwt-image-derivatives-v1'));
    }

    public function test_fallback_missing_and_changed_original_are_reconciled(): void
    {
        $category = Category::factory()->create(['image_path' => 'catalog/categories/a.jpg']);
        Storage::disk('public')->put($category->image_path, $this->fixture('oriented.jpg'));
        self::assertSame(['thumbnail' => 'animation_or_orientation', 'card' => 'animation_or_orientation'], $this->lifecycle()->refresh(CatalogImageOwner::Category, $category->id));
        $this->assertDatabaseHas('category_image_derivatives', ['category_id' => $category->id, 'derivative_path' => null]);
        Storage::disk('public')->put($category->image_path, $this->fixture('photo.jpg'));
        $this->lifecycle()->refresh(CatalogImageOwner::Category, $category->id);
        $this->assertDatabaseMissing('category_image_derivatives', ['source_sha256' => hash('sha256', $this->fixture('oriented.jpg'))]);
        $this->assertDatabaseHas('category_image_derivatives', ['source_sha256' => hash('sha256', $this->fixture('photo.jpg'))]);
        Storage::disk('public')->delete($category->image_path);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh(CatalogImageOwner::Category, $category->id));
        $this->assertDatabaseCount('category_image_derivatives', 0);
    }

    public function test_category_create_edit_replace_and_delete_lifecycle(): void
    {
        config(['image-derivatives.catalog_upload_enabled' => true]);
        $category = app(CreateCategoryAction::class)->execute(new CreateCategoryData('Derivative Category', null, null, null, 0, true, null, null), UploadedFile::fake()->createWithContent('a.png', $this->fixture()));
        $this->assertDatabaseCount('category_image_derivatives', 2);
        $old = $category->image_path;
        $data = new UpdateCategoryData('Derivative Category', $category->slug, null, null, 1, true, null, null);
        $edited = app(UpdateCategoryAction::class)->execute($category, $data);
        self::assertSame($old, $edited->image_path);
        $this->assertDatabaseHas('category_image_derivatives', ['source_path' => $old]);
        config(['image-derivatives.catalog_upload_enabled' => false]);
        $replaced = app(UpdateCategoryAction::class)->execute($edited, $data, UploadedFile::fake()->createWithContent('b.png', $this->fixture()));
        self::assertNotSame($old, $replaced->image_path);
        Storage::disk('public')->assertMissing($old);
        $this->assertDatabaseCount('category_image_derivatives', 0);
        $this->lifecycle()->refresh(CatalogImageOwner::Category, $replaced->id);
        $this->assertDatabaseCount('category_image_derivatives', 2);
        app(DeleteCategoryAction::class)->execute($replaced);
        $this->assertDatabaseCount('category_image_derivatives', 0);
        Storage::disk('public')->assertMissing($replaced->image_path);
    }

    public function test_brand_opt_in_remove_and_cascade_delete(): void
    {
        $brand = app(CreateBrandAction::class)->execute(new CreateBrandData('Derivative Brand', null, null, 0, true, null, null), UploadedFile::fake()->createWithContent('a.png', $this->fixture()));
        $this->assertDatabaseCount('brand_image_derivatives', 0);
        config(['image-derivatives.catalog_upload_enabled' => true]);
        $data = new UpdateBrandData('Derivative Brand', $brand->slug, null, 0, true, null, null);
        $brand = app(UpdateBrandAction::class)->execute($brand, $data, UploadedFile::fake()->createWithContent('b.png', $this->fixture()));
        $this->assertDatabaseCount('brand_image_derivatives', 2);
        $old = $brand->logo_path;
        $brand = app(UpdateBrandAction::class)->execute($brand, $data, removeLogo: true);
        self::assertNull($brand->logo_path);
        $this->assertDatabaseCount('brand_image_derivatives', 0);
        Storage::disk('public')->assertMissing($old);
        $brand = app(UpdateBrandAction::class)->execute($brand, $data, UploadedFile::fake()->createWithContent('c.png', $this->fixture()));
        $this->assertDatabaseCount('brand_image_derivatives', 2);
        app(DeleteBrandAction::class)->execute($brand);
        $this->assertDatabaseCount('brand_image_derivatives', 0);
    }

    public function test_outer_rollback_preserves_old_source_and_registry(): void
    {
        $brand = Brand::factory()->create(['logo_path' => 'catalog/brands/a.png']);
        Storage::disk('public')->put($brand->logo_path, $this->fixture());
        $this->lifecycle()->refresh(CatalogImageOwner::Brand, $brand->id);
        $data = new UpdateBrandData($brand->name, $brand->slug, null, 0, true, null, null);
        DB::beginTransaction();
        try {
            app(UpdateBrandAction::class)->execute($brand, $data, removeLogo: true);
            $this->assertDatabaseCount('brand_image_derivatives', 0);
            Storage::disk('public')->assertExists($brand->logo_path);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('brand_image_derivatives', 2);
        self::assertSame($brand->logo_path, $brand->fresh()->logo_path);
        Storage::disk('public')->assertExists($brand->logo_path);
    }
}
