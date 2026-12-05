<?php

declare(strict_types=1);

namespace Tests\Feature\Seo;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Queries\Storefront\StorefrontProductDetailQuery;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class TechnicalSeoQueryCountRegressionTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();

        Cache::flush();
    }

    public function test_authoritative_product_detail_lookup_stays_within_bounded_query_budget(): void
    {
        $product = Product::factory()->create([
            'status' => ProductStatus::Published->value,
            'published_at' => now()->subMinute(),
        ]);

        $query = app(StorefrontProductDetailQuery::class);

        $queryCount = 0;

        DB::listen(
            static function () use (&$queryCount): void {
                $queryCount++;
            },
        );

        $resolved = $query->findBySlugOrFail(
            $product->slug,
        );

        self::assertSame(
            $product->id,
            $resolved->id,
        );

        /*
         * StorefrontProductDetailQuery intentionally eager-loads
         * SEO metadata plus bounded product-detail relations.
         * Keep generous headroom for framework/driver differences,
         * while still catching N+1-style query explosions.
         */
        self::assertLessThanOrEqual(
            12,
            $queryCount,
            sprintf(
                'Authoritative product detail lookup executed %d queries; expected at most 12.',
                $queryCount,
            ),
        );
    }

    public function test_cached_product_detail_second_read_only_reads_authoritative_catalog_epoch(): void
    {
        $product = Product::factory()->create([
            'status' => ProductStatus::Published->value,
            'published_at' => now()->subMinute(),
        ]);

        $query = app(StorefrontProductDetailQuery::class);
        $warmed = $query->findBySlug($product->slug);
        self::assertNotNull($warmed);
        self::assertSame($product->id, $warmed->id);

        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $cached = $query->findBySlug($product->slug);
            $queries = $connection->getQueryLog();
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }

        self::assertNotNull($cached);
        self::assertEquals($warmed, $cached);
        self::assertCount(1, $queries, 'A warmed product-detail read must only query the durable catalog epoch.');
        self::assertSame('select "token" from "storefront_cache_epochs" where "domain" = ? limit 1', $queries[0]['query']);
        self::assertSame(['catalog'], $queries[0]['bindings']);
    }
}
