<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontNameSortIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_name_sort_index_is_non_unique_and_preserves_existing_catalog_indexes(): void
    {
        $indexes = array_column(Schema::getIndexes('products'), null, 'name');

        $expected = [
            'products_status_name_index' => ['status', 'name'],
            'products_status_published_at_index' => ['status', 'published_at'],
            'products_brand_id_status_index' => ['brand_id', 'status'],
            'products_is_featured_status_index' => ['is_featured', 'status'],
            'products_status_index' => ['status'],
            'products_is_featured_index' => ['is_featured'],
            'products_published_at_index' => ['published_at'],
            'products_type_index' => ['type'],
        ];

        foreach ($expected as $name => $columns) {
            $this->assertArrayHasKey($name, $indexes);
            $this->assertSame($columns, $indexes[$name]['columns']);
            $this->assertFalse($indexes[$name]['unique']);
        }

        $this->assertTrue($indexes['products_slug_unique']['unique']);
        $this->assertTrue($indexes['products_sku_unique']['unique']);
    }

    public function test_name_sort_preserves_publication_visibility_and_id_tiebreakers(): void
    {
        foreach (['first', 'second'] as $slug) {
            Product::factory()->create([
                'name' => 'Same Name',
                'slug' => $slug,
                'status' => ProductStatus::Published,
                'published_at' => now()->subMinute(),
            ]);
        }

        Product::factory()->create([
            'name' => 'Same Name',
            'slug' => 'draft-name',
            'status' => ProductStatus::Draft,
            'published_at' => now()->subMinute(),
        ]);

        Product::factory()->create([
            'name' => 'Same Name',
            'slug' => 'scheduled-name',
            'status' => ProductStatus::Published,
            'published_at' => now()->addDay(),
        ]);

        $this->get('/products?sort=name_asc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 2)
                ->where('products.total', 2)
                ->where('products.data.0.slug', 'first')
                ->where('products.data.1.slug', 'second'));

        $this->get('/products?sort=name_desc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 2)
                ->where('products.total', 2)
                ->where('products.data.0.slug', 'second')
                ->where('products.data.1.slug', 'first'));
    }
}
