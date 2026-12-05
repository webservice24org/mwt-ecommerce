<?php

declare(strict_types=1);

namespace Tests\Feature\Seo\Ai\Bulk;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Queries\Storefront\StorefrontCategoryQuery;
use App\Domain\Catalog\Queries\Storefront\StorefrontProductDetailQuery;
use App\Domain\Seo\Ai\Bulk\Services\AiSeoTextFieldWriter;
use App\Domain\Seo\Ai\Enums\AiSeoSuggestionField;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Cache\StorefrontCatalogCache;
use App\Support\Cache\StorefrontCatalogCacheKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\UsesCommittedCacheDatabase;
use Tests\TestCase;

final class AiSeoDurableMutationCoverageTest extends TestCase
{
    use UsesCommittedCacheDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCommittedCacheDatabase();
    }

    public function test_product_ai_metadata_write_replaces_warmed_namespace_without_deleting_old_entry(): void
    {
        $product = Product::factory()->create([
            'status' => ProductStatus::Published->value,
            'published_at' => now()->subMinute(),
            'meta_title' => 'Original title',
            'meta_description' => 'Original description',
        ]);
        $epoch = app(DurableCacheEpoch::class);
        $cache = app(StorefrontCatalogCache::class);
        $query = app(StorefrontProductDetailQuery::class);
        $writer = app(AiSeoTextFieldWriter::class);
        $before = $this->versions();
        $logical = StorefrontCatalogCacheKey::product($product->slug);
        $oldKey = $cache->key($logical);
        $warmed = $query->findBySlug($product->slug);
        self::assertNotNull($warmed);
        self::assertSame('Original title', $warmed->metaTitle);
        self::assertSame('Original description', $warmed->metaDescription);
        self::assertEquals($warmed, Cache::store('array')->get($oldKey));
        $oldToken = $epoch->current('catalog');

        $writer->write($product, AiSeoSuggestionField::MetaTitle, 'Approved title');
        $writer->write($product, AiSeoSuggestionField::MetaDescription, 'Approved description');

        self::assertSame([$before[0] + 2, $before[1], $before[2] + 2], $this->versions());
        self::assertNotSame($oldToken, $epoch->current('catalog'));
        self::assertNotSame($oldKey, $cache->key($logical));
        self::assertEquals($warmed, Cache::store('array')->get($oldKey));
        $fresh = $query->findBySlug($product->slug);
        self::assertNotNull($fresh);
        self::assertSame('Approved title', $fresh->metaTitle);
        self::assertSame('Approved description', $fresh->metaDescription);
    }

    public function test_category_metadata_and_social_write_refresh_cached_model_and_preserve_protected_fields(): void
    {
        $category = Category::factory()->create([
            'is_active' => true,
            'meta_title' => 'Original category',
        ]);
        $category->seoMeta()->create([
            'canonical_url' => 'https://example.com/canonical',
            'robots_index' => false,
            'robots_follow' => true,
            'og_image' => 'https://example.com/image.jpg',
            'og_title' => 'Original social title',
        ]);
        $query = app(StorefrontCategoryQuery::class);
        $writer = app(AiSeoTextFieldWriter::class);
        $warmed = $query->findBySlugOrFail($category->slug);
        $warmed->load('seoMeta');
        self::assertSame('Original category', $warmed->meta_title);
        self::assertSame('Original social title', $warmed->seoMeta?->og_title);
        $before = $this->versions();

        $writer->write($category, AiSeoSuggestionField::MetaTitle, 'Approved category');
        $writer->write($category, AiSeoSuggestionField::OpenGraphTitle, 'Approved social title');

        self::assertSame([$before[0] + 2, $before[1], $before[2] + 2], $this->versions());
        $fresh = $query->findBySlugOrFail($category->slug);
        self::assertSame('Approved category', $fresh->meta_title);
        self::assertSame('Approved social title', $fresh->seoMeta?->og_title);
        self::assertSame('https://example.com/canonical', $fresh->seoMeta?->canonical_url);
        self::assertFalse($fresh->seoMeta?->robots_index);
        self::assertTrue($fresh->seoMeta?->robots_follow);
        self::assertSame('https://example.com/image.jpg', $fresh->seoMeta?->og_image);
    }

    public function test_all_six_brand_fields_rotate_catalog_once_per_write_without_global_seo_rotation(): void
    {
        $brand = Brand::factory()->create();
        $writer = app(AiSeoTextFieldWriter::class);
        $before = $this->versions();

        foreach (AiSeoSuggestionField::cases() as $field) {
            $value = 'Approved '.$field->value;
            $writer->write($brand, $field, $value);
            self::assertSame($value, $writer->read($brand, $field));
        }

        self::assertSame([$before[0] + 6, $before[1], $before[2] + 6], $this->versions());
    }

    public function test_page_text_writes_use_sitemap_trigger_without_catalog_or_global_seo_rotation(): void
    {
        $page = Page::factory()->create();
        $writer = app(AiSeoTextFieldWriter::class);
        $before = $this->versions();

        DB::transaction(function () use ($writer, $page): void {
            $writer->write($page, AiSeoSuggestionField::MetaDescription, 'Approved page description');
            $writer->write($page, AiSeoSuggestionField::TwitterDescription, 'Approved page social description');
        });

        self::assertSame([$before[0], $before[1], $before[2] + 2], $this->versions());
        self::assertSame('Approved page description', $page->refresh()->meta_description);
        self::assertSame('Approved page social description', $page->seoMeta?->twitter_description);
    }

    public function test_outer_rollback_restores_source_metadata_and_all_epochs(): void
    {
        $product = Product::factory()->create(['meta_title' => 'Committed title']);
        $writer = app(AiSeoTextFieldWriter::class);
        $epoch = app(DurableCacheEpoch::class);
        $before = $this->versions();
        $catalogToken = $epoch->current('catalog');
        $sitemapToken = $epoch->current('sitemap');

        try {
            DB::transaction(function () use ($writer, $product, $before): void {
                $writer->write($product, AiSeoSuggestionField::MetaTitle, 'Uncommitted title');
                $writer->write($product, AiSeoSuggestionField::TwitterTitle, 'Uncommitted social title');
                self::assertSame([$before[0] + 2, $before[1], $before[2] + 2], $this->versions());

                throw new RuntimeException('Deliberate outer rollback');
            });
            self::fail('Expected rollback exception.');
        } catch (RuntimeException $exception) {
            self::assertSame('Deliberate outer rollback', $exception->getMessage());
        }

        self::assertSame('Committed title', $product->refresh()->meta_title);
        self::assertNull($product->seoMeta()->first());
        self::assertSame($before, $this->versions());
        self::assertSame($catalogToken, $epoch->current('catalog'));
        self::assertSame($sitemapToken, $epoch->current('sitemap'));
    }

    public function test_missing_catalog_epoch_fails_closed_and_rolls_back_entity_write(): void
    {
        $product = Product::factory()->create(['meta_title' => 'Committed title']);
        $epoch = app(DurableCacheEpoch::class);
        $sitemapToken = $epoch->current('sitemap');
        $sitemapVersion = $epoch->version('sitemap');
        DB::table('storefront_cache_epochs')->where('domain', 'catalog')->delete();

        try {
            app(AiSeoTextFieldWriter::class)->write($product, AiSeoSuggestionField::MetaTitle, 'Must not commit');
            self::fail('Expected missing epoch rejection.');
        } catch (RuntimeException $exception) {
            self::assertSame('Unable to rotate durable cache epoch.', $exception->getMessage());
        }

        self::assertSame('Committed title', $product->refresh()->meta_title);
        self::assertSame($sitemapToken, $epoch->current('sitemap'));
        self::assertSame($sitemapVersion, $epoch->version('sitemap'));
    }

    public function test_missing_catalog_epoch_rolls_back_social_metadata_insert(): void
    {
        $category = Category::factory()->create();
        $epoch = app(DurableCacheEpoch::class);
        $sitemapVersion = $epoch->version('sitemap');
        DB::table('storefront_cache_epochs')->where('domain', 'catalog')->delete();

        try {
            app(AiSeoTextFieldWriter::class)->write($category, AiSeoSuggestionField::OpenGraphDescription, 'Must not commit');
            self::fail('Expected missing epoch rejection.');
        } catch (RuntimeException $exception) {
            self::assertSame('Unable to rotate durable cache epoch.', $exception->getMessage());
        }

        self::assertNull($category->seoMeta()->first());
        self::assertSame($sitemapVersion, $epoch->version('sitemap'));
    }

    /** @return array{int, int, int} */
    private function versions(): array
    {
        $epoch = app(DurableCacheEpoch::class);

        return [$epoch->version('catalog'), $epoch->version('seo'), $epoch->version('sitemap')];
    }
}
