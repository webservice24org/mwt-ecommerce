<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Queries\Storefront\StorefrontFilterOptionsQuery;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Cache\StorefrontCatalogCache;
use App\Support\Cache\StorefrontCatalogCacheKey;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class StorefrontFilterBoundaryOptimizationTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();
    }

    public function test_filter_key_distinguishes_absent_context_from_literal_all_and_delimiters(): void
    {
        $key = static fn (?string $category, ?string $brand): string => StorefrontCatalogCacheKey::filterOptions($category, $brand, true, true);

        $this->assertNotSame($key(null, null), $key('all', null));
        $this->assertNotSame($key(null, null), $key(null, 'all'));
        $this->assertNotSame($key('a:brand:b', 'c'), $key('a', 'b:brand:c'));
        $this->assertNotSame($key('Case', null), $key('case', null));
        $this->assertNotSame($key('', null), $key(null, null));
    }

    public function test_combined_price_bounds_preserve_scope_and_warm_reuse(): void
    {
        config(['cache.storefront_store' => 'array']);
        $category = Category::factory()->create(['slug' => 'all']);
        $simple = Product::factory()->published()->create(['price' => 5000]);
        $simple->categories()->attach($category);
        $variable = Product::factory()->published()->variable()->create(['price' => 10000]);
        $variable->categories()->attach($category);
        ProductVariant::factory()->for($variable)->create(['price' => 30000, 'is_active' => true]);
        ProductVariant::factory()->for($variable)->create(['price' => 999999, 'is_active' => false, 'is_default' => false]);
        Product::factory()->published()->create(['price' => 1000]);
        Product::factory()->create(['price' => 999999, 'status' => ProductStatus::Draft]);
        Product::factory()->published()->create(['price' => 888888, 'published_at' => now()->addDay()]);

        app(StorefrontCatalogCache::class)->invalidate();
        $query = app(StorefrontFilterOptionsQuery::class);
        $global = $query->get();
        $this->assertSame(1000, $global->minPrice);
        $this->assertSame(30000, $global->maxPrice);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $scoped = $query->get(category: $category);
            $sql = array_column(DB::getQueryLog(), 'query');
            $bounds = array_values(array_filter($sql, static fn (string $statement): bool => str_contains(strtolower($statement), ' as min_price') || str_contains(strtolower($statement), ' as max_price')));
            $this->assertCount(1, $bounds);
            $this->assertStringContainsString(' as min_price', strtolower($bounds[0]));
            $this->assertStringContainsString(' as max_price', strtolower($bounds[0]));
            $this->assertSame(5000, $scoped->minPrice);
            $this->assertSame(30000, $scoped->maxPrice);
            DB::flushQueryLog();
            $this->assertEquals($scoped, $query->get(category: $category));
            $this->assertCount(1, DB::getQueryLog());
            $this->assertStringContainsString('storefront_cache_epochs', DB::getQueryLog()[0]['query']);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
