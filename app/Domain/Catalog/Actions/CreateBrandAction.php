<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Data\CreateBrandData;
use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Seo\Data\EntitySeoData;
use App\Domain\Seo\Repositories\EntitySeoRepository;
use App\Models\Brand;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Media\ImageStorageService;
use App\Support\Slugs\UniqueSlugGenerator;
use Illuminate\Http\UploadedFile;
use Throwable;

final readonly class CreateBrandAction
{
    public function __construct(
        private UniqueSlugGenerator $slugGenerator,
        private ImageStorageService $imageStorage,
        private EntitySeoRepository $seoRepository,
    ) {}

    public function execute(
        CreateBrandData $data,
        ?UploadedFile $logo = null,
        ?EntitySeoData $seo = null,
    ): Brand {
        $logoPath = null;

        try {
            if ($logo !== null) {
                $logoPath = $this->imageStorage->store(
                    $logo,
                    'catalog/brands',
                );
            }

            $brand = app(DurableCacheEpoch::class)->catalogMutation(
                function () use ($data, $logoPath, $seo): Brand {
                    $slug = $this->slugGenerator->generate(
                        table: 'brands',
                        column: 'slug',
                        value: $data->slug ?? $data->name,
                    );

                    $brand = Brand::query()->create([
                        'name' => $data->name,
                        'slug' => $slug,
                        'description' => $data->description,
                        'logo_path' => $logoPath,
                        'position' => $data->position,
                        'is_active' => $data->isActive,
                        'meta_title' => $data->metaTitle,
                        'meta_description' => $data->metaDescription,
                    ]);

                    if (
                        $seo !== null
                    ) {
                        $this
                            ->seoRepository
                            ->save(
                                $brand,
                                $seo,
                            );
                    }

                    return $brand
                        ->refresh()
                        ->load([
                            'seoMeta',
                        ]);
                },
            );
        } catch (Throwable $exception) {
            if ($logoPath !== null) {
                $this->imageStorage->delete(
                    $logoPath,
                );
            }

            throw $exception;
        }

        if ($brand->logo_path !== null) {
            app(CatalogImageDerivativeLifecycle::class)->afterChange(CatalogImageOwner::Brand, $brand->id);
        }

        return $brand;
    }
}
