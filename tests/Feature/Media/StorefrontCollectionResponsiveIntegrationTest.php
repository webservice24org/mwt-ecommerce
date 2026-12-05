<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Queries\Storefront\StorefrontHomeQuery;
use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\PageType;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Queries\GetStorefrontHomepageQuery;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Delivery\StorefrontCollectionImageProps;
use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class StorefrontCollectionResponsiveIntegrationTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7e3-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.storefront_delivery_enabled' => true]);
        self::assertTrue(app(ImageDerivativeEncoder::class)->available());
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

        return Storage::disk('public')->url($path);
    }

    private function image(): ProductImage
    {
        $product = Product::factory()->published()->create(['is_featured' => true]);
        $path = 'catalog/products/'.$product->id.'/images/alpha.png';
        $this->original($path);
        $image = ProductImage::factory()->create(['product_id' => $product->id, 'path' => $path, 'width' => 960, 'height' => 480, 'is_primary' => true, 'position' => 0]);
        app(ProductImageDerivativeLifecycle::class)->refresh($product->id, $image->id);

        return $image;
    }

    /** @return array{Category, Brand} */
    private function catalog(): array
    {
        $categoryPath = 'catalog/categories/collection.png';
        $brandPath = 'catalog/brands/collection.png';
        $this->original($categoryPath);
        $this->original($brandPath);
        $category = Category::factory()->create(['is_active' => true, 'image_path' => $categoryPath]);
        $brand = Brand::factory()->create(['is_active' => true, 'logo_path' => $brandPath]);
        app(CatalogImageDerivativeLifecycle::class)->refresh(CatalogImageOwner::Category, $category->id);
        app(CatalogImageDerivativeLifecycle::class)->refresh(CatalogImageOwner::Brand, $brand->id);

        return [$category, $brand];
    }

    private function page(bool $home, Category $category, Brand $brand): Page
    {
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Builder]);
        if ($home) {
            $page->update(['type' => PageType::Home]);
        }
        $specs = [
            [SectionType::FeaturedProducts, 'grid', ['limit' => 8, 'source' => ['type' => 'featured']]],
            [SectionType::ProductCollection, 'grid', ['limit' => 8, 'source' => ['type' => 'latest']]],
            [SectionType::ProductCategories, 'grid', ['category_ids' => [$category->id], 'show_product_count' => false]],
            [SectionType::Brands, 'brand_cards', ['limit' => 8, 'source' => ['type' => 'manual', 'brand_ids' => [$brand->id]]]],
        ];
        foreach ($specs as $index => [$type, $template, $config]) {
            $page->sections()->create(['type' => $type, 'template' => $template, 'position' => $index + 1, 'is_enabled' => true, 'config' => $config]);
        }

        return $page;
    }

    public function test_legacy_home_cache_stays_original_only_and_public_response_is_enriched(): void
    {
        $image = $this->image();
        $query = app(StorefrontHomeQuery::class);
        $cached = $query->get()->toArray();
        self::assertArrayNotHasKey('candidates', $cached['featured_products'][0]['image']);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $response) => $response
            ->where('builderPage', null)->where('home.featured_products.0.image.id', $image->id)
            ->where('home.featured_products.0.image.url', $cached['featured_products'][0]['image']['url'])
            ->has('home.featured_products.0.image.candidates')->has('home.new_arrivals.0.image.candidates'));
        self::assertSame($cached, $query->get()->toArray());
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $response) => $response
            ->missing('home.featured_products.0.image.candidates')->missing('home.new_arrivals.0.image.candidates'));
    }

    public function test_homepage_collections_are_enriched_once_per_module_without_mutating_source_dtos(): void
    {
        $image = $this->image();
        [$category, $brand] = $this->catalog();
        $page = $this->page(true, $category, $brand);
        $raw = app(GetStorefrontHomepageQuery::class)->get();
        self::assertNotNull($raw);
        $sections = $raw['sections'];
        $snapshot = serialize($sections);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $enriched = app(StorefrontCollectionImageProps::class)->sections($sections);
            self::assertCount(6, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        self::assertSame($snapshot, serialize($sections));
        self::assertSame($enriched[0]['data']['products'][0]['image']['candidates'], $enriched[1]['data']['products'][0]['image']['candidates']);
        self::assertNotEmpty($enriched[2]['data']['categories'][0]['candidates']);
        self::assertNotEmpty($enriched[3]['data'][0]['candidates']);
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $response) => $response
            ->where('builderPage.id', $page->id)->where('builderPage.sections.0.data.products.0.image.id', $image->id)
            ->has('builderPage.sections.0.data.products.0.image.candidates')->has('builderPage.sections.1.data.products.0.image.candidates')
            ->where('builderPage.sections.2.data.categories.0.id', $category->id)->has('builderPage.sections.2.data.categories.0.imageUrl')
            ->has('builderPage.sections.2.data.categories.0.candidates')->has('builderPage.sections.3.data.0.candidates')
            ->missing('builderPage.sections.2.config.candidates'));
    }

    public function test_public_standard_builder_page_enriches_collections_and_feature_off_preserves_shape(): void
    {
        $this->image();
        [$category, $brand] = $this->catalog();
        $page = $this->page(false, $category, $brand);
        $url = route('frontend.pages.show', $page->slug);
        $this->get($url)->assertOk()->assertInertia(fn (Assert $response) => $response
            ->has('page.sections.0.data.products.0.image.candidates')->has('page.sections.2.data.categories.0.candidates')->has('page.sections.3.data.0.candidates'));
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        $this->get($url)->assertOk()->assertInertia(fn (Assert $response) => $response
            ->missing('page.sections.0.data.products.0.image.candidates')->missing('page.sections.2.data.categories.0.candidates')->missing('page.sections.3.data.0.candidates'));
    }

    public function test_catalog_batches_recheck_active_owner_and_exact_url_and_http_revokes(): void
    {
        [$category, $brand] = $this->catalog();
        $resolver = app(StorefrontImageDerivativeResolver::class);
        $categoryUrl = Storage::disk('public')->url($category->image_path);
        $brandUrl = Storage::disk('public')->url($brand->logo_path);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $candidates = $resolver->catalogCandidates('category', [$category->id => $categoryUrl]);
            self::assertCount(2, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        self::assertNotEmpty($candidates[$category->id]);
        self::assertSame([], $resolver->catalogCandidates('category', [$category->id => '/wrong.png']));
        self::assertNotEmpty($resolver->catalogCandidates('brand', [$brand->id => $brandUrl]));
        $url = $candidates[$category->id][0]['url'];
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $category->update(['is_active' => false]);
        self::assertSame([], $resolver->catalogCandidates('category', [$category->id => $categoryUrl]));
        $this->get($url)->assertNotFound();
    }

    public function test_stale_cached_product_reference_and_disabled_adapter_fail_closed(): void
    {
        $image = $this->image();
        $resolver = app(StorefrontImageDerivativeResolver::class);
        $url = Storage::disk('public')->url($image->path);
        self::assertNotEmpty($resolver->productCandidates([$image->id], [$image->id => $url]));
        self::assertSame([], $resolver->productCandidates([$image->id], [$image->id => '/wrong.png']));
        $home = ['featured_products' => [['image' => ['id' => $image->id, 'url' => '/wrong.png']]]];
        $adapter = app(StorefrontCollectionImageProps::class);
        self::assertSame($home, $adapter->home($home));
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            self::assertSame($home, $adapter->home($home));
            self::assertSame([], $resolver->catalogCandidates('category', [1 => '/wrong.png']));
            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
