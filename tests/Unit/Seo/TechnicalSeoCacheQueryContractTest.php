<?php

declare(strict_types=1);

namespace Tests\Unit\Seo;

use Tests\TestCase;

final class TechnicalSeoCacheQueryContractTest extends TestCase
{
    public function test_product_catalog_writes_keep_storefront_cache_invalidation_contract(): void
    {
        $create = $this->source(
            'app/Domain/Catalog/Actions/CreateProductAction.php',
        );

        $update = $this->source(
            'app/Domain/Catalog/Actions/UpdateProductAction.php',
        );

        $delete = $this->source(
            'app/Domain/Catalog/Actions/DeleteProductAction.php',
        );

        foreach (
            [
                'CreateProductAction.php' => $create,
                'UpdateProductAction.php' => $update,
                'DeleteProductAction.php' => $delete,
            ] as $name => $source
        ) {
            self::assertStringContainsString(
                'DurableCacheEpoch',
                $source,
                $name.' must keep the durable epoch dependency.',
            );

            self::assertStringContainsString(
                '->catalogMutation(',
                $source,
                $name.' must rotate the catalog epoch within the mutation transaction.',
            );
        }
    }

    public function test_seo_settings_writes_rotate_durable_epoch_and_clear_request_memo(): void
    {
        $service = $this->source(
            'app/Domain/Seo/Services/SeoSettingsService.php',
        );

        self::assertStringContainsString(
            'SeoSettingsCache',
            $service,
        );

        self::assertStringContainsString(
            'public function save(',
            $service,
        );

        $save = $this->methodSlice($service, 'public function save(');
        $refresh = strpos($save, 'public function refresh(');
        self::assertNotFalse($refresh);
        $save = substr($save, 0, $refresh);
        self::assertStringContainsString('->save(', $save);
        self::assertStringContainsString('->clearRequestMemo()', $save);
        self::assertStringNotContainsString('->forget()', $save);

        $repository = $this->source('app/Domain/Seo/Repositories/SeoSettingsRepository.php');
        self::assertStringContainsString('DB::transaction(', $repository);
        self::assertStringContainsString('$setting->save();', $repository);
        self::assertStringContainsString("->rotate('seo')", $repository);
        self::assertStringNotContainsString('SitemapInvalidator', $service);
    }

    public function test_product_detail_query_keeps_cached_dto_and_authoritative_model_paths_separate_and_bounded(): void
    {
        $query = $this->source(
            'app/Domain/Catalog/Queries/Storefront/StorefrontProductDetailQuery.php',
        );

        self::assertStringContainsString(
            'rememberNotNull(',
            $query,
        );

        self::assertStringContainsString(
            'findBySlugOrFail(',
            $query,
        );

        self::assertStringContainsString(
            "'seoMeta'",
            $query,
            'The authoritative storefront product lookup must eager-load SEO metadata instead of causing a second SEO product lookup.',
        );

        self::assertStringNotContainsString(
            '->get()',
            $this->methodSlice(
                $query,
                'private function query()',
            ),
            'The detail query contract must stay single-product/bounded rather than materializing an unbounded collection.',
        );
    }

    private function source(string $relativePath): string
    {
        $path = base_path($relativePath);

        $source = file_get_contents($path);

        self::assertNotFalse(
            $source,
            'Unable to read source contract: '.$relativePath,
        );

        return $source;
    }

    private function methodSlice(
        string $source,
        string $needle,
    ): string {
        $offset = strpos(
            $source,
            $needle,
        );

        self::assertNotFalse(
            $offset,
            'Expected source contract was not found: '.$needle,
        );

        return substr(
            $source,
            (int) $offset,
        );
    }
}
