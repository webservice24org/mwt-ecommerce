<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Data\UpdateProductData;
use App\Domain\Catalog\Services\ProductCommercialIntegrityService;
use App\Domain\Catalog\Services\ProductDescriptionContentService;
use App\Domain\Catalog\Services\ProductShortDescriptionContent;
use App\Domain\Seo\Data\EntitySeoData;
use App\Domain\Seo\Redirects\Services\SeoSlugRedirectHistory;
use App\Domain\Seo\Repositories\EntitySeoRepository;
use App\Models\Product;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Slugs\UniqueSlugGenerator;

final readonly class UpdateProductAction
{
    public function __construct(
        private UniqueSlugGenerator $slugGenerator,
        private ProductCommercialIntegrityService $commercialIntegrity,
        private ProductDescriptionContentService $descriptionContent,
        private ?EntitySeoRepository $seoRepository = null,
        private ?SeoSlugRedirectHistory $slugRedirects = null,
    ) {}

    public function execute(
        Product $product,
        UpdateProductData $data,
        ?EntitySeoData $seo = null,
    ): Product {
        $updatedProduct = app(DurableCacheEpoch::class)->catalogMutation(
            function () use (
                $product,
                $data,
                $seo,
            ): Product {
                $lockedProduct = Product::query()
                    ->whereKey($product->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $oldSlug = $lockedProduct->slug;

                $this->commercialIntegrity
                    ->assertProductDataIsValid(
                        type: $data->type,
                        sku: $data->sku,
                        price: $data->price,
                        compareAtPrice: $data->compareAtPrice,
                        ignoreProductId: $lockedProduct->id,
                    );

                $this->commercialIntegrity
                    ->assertProductTypeTransitionIsValid(
                        product: $lockedProduct,
                        requestedType: $data->type,
                    );

                $this->commercialIntegrity
                    ->assertProductPricingIsValidForExistingVariants(
                        product: $lockedProduct,
                        proposedPrice: $data->price,
                        proposedCompareAtPrice: $data->compareAtPrice,
                    );

                $slug = $this->slugGenerator->generate(
                    table: 'products',
                    column: 'slug',
                    value: $data->slug ?? $data->name,
                    ignoreId: $lockedProduct->id,
                );

                $lockedProduct->update([
                    'brand_id' => $data->brandId,
                    'type' => $data->type,
                    'sku' => $data->sku,
                    'price' => $data->price,
                    'compare_at_price' => $data->compareAtPrice,
                    'cost_price' => $data->costPrice,
                    'name' => $data->name,
                    'slug' => $slug,
                    'short_description' => ProductShortDescriptionContent::prepare($data->shortDescription),
                    'description' => $this->descriptionContent->prepare(
                        html: $data->description,
                        productId: $lockedProduct->id,
                    ),
                    'status' => $data->status,
                    'is_featured' => $data->isFeatured,
                    'position' => $data->position,
                    'published_at' => $data->publishedAt,
                    'meta_title' => $data->metaTitle,
                    'meta_description' => $data->metaDescription,
                ]);

                $lockedProduct->categories()->sync(
                    $data->categoryIds,
                );

                if ($seo !== null) {
                    ($this->seoRepository
                        ?? app(EntitySeoRepository::class))
                        ->save(
                            $lockedProduct,
                            $seo,
                        );
                }

                ($this->slugRedirects
                    ?? app(SeoSlugRedirectHistory::class))
                    ->record(
                        entityType: SeoSlugRedirectHistory::PRODUCT,
                        entityId: $lockedProduct->id,
                        oldSlug: $oldSlug,
                        newSlug: $slug,
                    );

                app(EditorImageDerivativeLifecycle::class)->afterProductChange($lockedProduct);

                return $lockedProduct
                    ->refresh()
                    ->load([
                        'brand',
                        'categories',
                        'seoMeta',
                    ]);
            },
        );

        return $updatedProduct;
    }
}
