<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Data\CreateProductData;
use App\Domain\Catalog\Services\ProductCommercialIntegrityService;
use App\Domain\Catalog\Services\ProductDescriptionContentService;
use App\Domain\Catalog\Services\ProductShortDescriptionContent;
use App\Domain\Seo\Data\EntitySeoData;
use App\Domain\Seo\Repositories\EntitySeoRepository;
use App\Models\Product;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Slugs\UniqueSlugGenerator;

final readonly class CreateProductAction
{
    public function __construct(
        private UniqueSlugGenerator $slugGenerator,
        private ProductCommercialIntegrityService $commercialIntegrity,
        private ProductDescriptionContentService $descriptionContent,
        private EntitySeoRepository $seoRepository,
    ) {}

    public function execute(
        CreateProductData $data,
        ?EntitySeoData $seo = null,
    ): Product {
        $this->commercialIntegrity
            ->assertProductDataIsValid(
                type: $data->type,
                sku: $data->sku,
                price: $data->price,
                compareAtPrice: $data->compareAtPrice,
            );

        $product = app(DurableCacheEpoch::class)->catalogMutation(
            function () use ($data, $seo): Product {
                $slug = $this->slugGenerator
                    ->generate(
                        table: 'products',
                        column: 'slug',
                        value: $data->slug
                        ?? $data->name,
                    );

                /*
                 * The product must exist before editor
                 * media can be finalized because its ID
                 * forms part of the permanent directory.
                 *
                 * Never persist the untrusted submitted
                 * description before server sanitization.
                 */
                $product = Product::query()
                    ->create([
                        'brand_id' => $data->brandId,

                        'type' => $data->type,

                        'sku' => $data->sku,

                        'price' => $data->price,

                        'compare_at_price' => $data->compareAtPrice,

                        'cost_price' => $data->costPrice,

                        'name' => $data->name,

                        'slug' => $slug,

                        'short_description' => ProductShortDescriptionContent::prepare($data->shortDescription),

                        'description' => null,

                        'status' => $data->status,

                        'is_featured' => $data->isFeatured,

                        'position' => $data->position,

                        'published_at' => $data->publishedAt,

                        'meta_title' => $data->metaTitle,

                        'meta_description' => $data->metaDescription,
                    ]);

                $description = $this
                    ->descriptionContent
                    ->prepare(
                        html: $data->description,
                        productId: $product->id,
                    );

                $product->update([
                    'description' => $description,
                ]);

                $product->categories()
                    ->sync(
                        $data->categoryIds,
                    );

                if (
                    $seo !== null
                ) {
                    $this
                        ->seoRepository
                        ->save(
                            $product,
                            $seo,
                        );
                }

                app(EditorImageDerivativeLifecycle::class)->afterProductChange($product);

                return $product
                    ->refresh()
                    ->load([
                        'brand',
                        'categories',
                        'seoMeta',
                    ]);
            },
        );

        return $product;
    }
}
