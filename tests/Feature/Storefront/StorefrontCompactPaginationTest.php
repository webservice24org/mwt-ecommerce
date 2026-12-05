<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Domain\Catalog\Data\Storefront\StorefrontProductCardData;
use App\Domain\Catalog\Data\Storefront\StorefrontProductFiltersData;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\StorefrontProductSort;
use App\Domain\Catalog\Queries\Storefront\StorefrontBrandProductQuery;
use App\Domain\Catalog\Queries\Storefront\StorefrontCategoryProductQuery;
use App\Domain\Catalog\Queries\Storefront\StorefrontProductIndexQuery;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

final class StorefrontCompactPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_window_preserves_navigation_and_filters(): void
    {
        $this->seedCatalog();
        $this->setPage(13);

        $paginator = app(StorefrontProductIndexQuery::class)->paginate($this->filters(), perPage: 1);

        $this->assertCompactWindow($paginator);
    }

    public function test_brand_window_preserves_navigation_and_filters(): void
    {
        [$brand] = $this->seedCatalog();
        $this->setPage(13);

        $paginator = app(StorefrontBrandProductQuery::class)->paginate($brand, $this->filters(), perPage: 1);

        $this->assertCompactWindow($paginator);
    }

    public function test_category_window_preserves_navigation_and_filters(): void
    {
        [, $category] = $this->seedCatalog();
        $this->setPage(13);

        $paginator = app(StorefrontCategoryProductQuery::class)->paginate($category, $this->filters(), perPage: 1);

        $this->assertCompactWindow($paginator);
    }

    public function test_small_catalog_keeps_all_page_links(): void
    {
        Product::factory()->count(2)->create([
            'status' => ProductStatus::Published,
            'published_at' => now()->subMinute(),
        ]);
        $this->setPage(1);

        $paginator = app(StorefrontProductIndexQuery::class)->paginate($this->filters(), perPage: 1);
        $links = $paginator->linkCollection();

        $this->assertSame(2, $paginator->total());
        $this->assertSame(2, $paginator->lastPage());
        $this->assertCount(4, $links);
        $this->assertNull($paginator->previousPageUrl());
        $this->assertNotNull($paginator->nextPageUrl());
        $this->assertSame(['1', '2'], $links->slice(1, 2)->pluck('label')->map(static fn ($label): string => (string) $label)->values()->all());
    }

    /** @return array{Brand, Category} */
    private function seedCatalog(): array
    {
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();

        Product::factory()->count(25)->for($brand)->hasAttached($category)->create([
            'status' => ProductStatus::Published,
            'published_at' => now()->subMinute(),
        ]);

        Product::factory()->for($brand)->hasAttached($category)->create([
            'status' => ProductStatus::Draft,
        ]);
        Product::factory()->for($brand)->hasAttached($category)->create([
            'status' => ProductStatus::Published,
            'published_at' => now()->addDay(),
        ]);

        return [$brand, $category];
    }

    private function setPage(int $page): void
    {
        request()->query->add(['page' => (string) $page, 'example' => 'value', 'sort' => 'newest']);
    }

    private function filters(): StorefrontProductFiltersData
    {
        return new StorefrontProductFiltersData(
            sort: StorefrontProductSort::Newest,
            brand: null,
            category: null,
            minPrice: null,
            maxPrice: null,
            attributes: [],
        );
    }

    /** @param LengthAwarePaginator<int, StorefrontProductCardData> $paginator */
    private function assertCompactWindow(LengthAwarePaginator $paginator): void
    {
        $this->assertSame(25, $paginator->total());
        $this->assertSame(25, $paginator->lastPage());
        $this->assertSame(13, $paginator->currentPage());
        $this->assertSame(1, $paginator->perPage());
        $this->assertCount(1, $paginator->items());

        $links = $paginator->linkCollection();
        $wide = (clone $paginator)->onEachSide(3)->linkCollection();
        $this->assertLessThan($wide->count(), $links->count());
        $this->assertCount(11, $links);
        $this->assertSame(['1', '2', '...', '12', '13', '14', '...', '24', '25'], $links->slice(1, 9)->pluck('label')->map(static fn ($label): string => (string) $label)->values()->all());
        $this->assertSame(['13'], $links->where('active', true)->pluck('label')->map(static fn ($label): string => (string) $label)->values()->all());

        $previous = $paginator->previousPageUrl();
        $next = $paginator->nextPageUrl();
        $this->assertIsString($previous);
        $this->assertIsString($next);
        $this->assertStringContainsString('page=12', $previous);
        $this->assertStringContainsString('page=14', $next);
        foreach ($links->pluck('url')->filter() as $url) {
            $this->assertIsString($url);
            $this->assertStringContainsString('example=value', $url);
            $this->assertStringContainsString('sort=newest', $url);
        }
    }
}
