<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Data\UpdateBrandData;
use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Seo\Data\EntitySeoData;
use App\Domain\Seo\Redirects\Services\SeoSlugRedirectHistory;
use App\Domain\Seo\Repositories\EntitySeoRepository;
use App\Models\Brand;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Media\ImageStorageService;
use App\Support\Slugs\UniqueSlugGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class UpdateBrandAction
{
    public function __construct(
        private UniqueSlugGenerator $slugGenerator,
        private ImageStorageService $imageStorage,
        private ?EntitySeoRepository $seoRepository = null,
        private ?SeoSlugRedirectHistory $slugRedirects = null,
    ) {}

    public function execute(
        Brand $brand,
        UpdateBrandData $data,
        ?UploadedFile $logo = null,
        bool $removeLogo = false,
        ?EntitySeoData $seo = null,
    ): Brand {
        $newLogoPath = null;

        try {
            if ($logo !== null) {
                $newLogoPath = $this->imageStorage->store(
                    $logo,
                    'catalog/brands',
                );
            }

            [$updatedBrand, $oldLogoPath] = app(DurableCacheEpoch::class)->catalogMutation(
                function () use (
                    $brand,
                    $data,
                    $newLogoPath,
                    $removeLogo,
                    $seo,
                ): array {
                    $lockedBrand = Brand::query()
                        ->whereKey($brand->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $oldSlug = $lockedBrand->slug;
                    $oldLogoPath = $lockedBrand->logo_path;
                    $finalLogoPath = $newLogoPath ?? ($removeLogo ? null : $oldLogoPath);

                    $slug = $this->slugGenerator->generate(
                        table: 'brands',
                        column: 'slug',
                        value: $data->slug ?? $data->name,
                        ignoreId: $lockedBrand->id,
                    );

                    $lockedBrand->update([
                        'name' => $data->name,
                        'slug' => $slug,
                        'description' => $data->description,
                        'logo_path' => $finalLogoPath,
                        'position' => $data->position,
                        'is_active' => $data->isActive,
                        'meta_title' => $data->metaTitle,
                        'meta_description' => $data->metaDescription,
                    ]);

                    if ($oldLogoPath !== $finalLogoPath) {
                        app(CatalogImageDerivativeLifecycle::class)->revoke(CatalogImageOwner::Brand, $lockedBrand->id);
                    }

                    if ($seo !== null) {
                        ($this->seoRepository
                            ?? app(EntitySeoRepository::class))
                            ->save(
                                $lockedBrand,
                                $seo,
                            );
                    }

                    ($this->slugRedirects
                        ?? app(SeoSlugRedirectHistory::class))
                        ->record(
                            entityType: SeoSlugRedirectHistory::BRAND,
                            entityId: $lockedBrand->id,
                            oldSlug: $oldSlug,
                            newSlug: $slug,
                        );

                    return [$lockedBrand->refresh(), $oldLogoPath];
                },
            );
        } catch (Throwable $exception) {
            if ($newLogoPath !== null) {
                $this->imageStorage->delete(
                    $newLogoPath,
                );
            }

            throw $exception;
        }

        if ($oldLogoPath !== null && $oldLogoPath !== $updatedBrand->logo_path) {
            DB::afterCommit(fn () => $this->imageStorage->delete($oldLogoPath));
        }

        if ($oldLogoPath !== $updatedBrand->logo_path && $updatedBrand->logo_path !== null) {
            app(CatalogImageDerivativeLifecycle::class)->afterChange(CatalogImageOwner::Brand, $updatedBrand->id);
        }

        return $updatedBrand;
    }
}
