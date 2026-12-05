<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Data\UpdateCategoryData;
use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Catalog\Services\CategoryHierarchyService;
use App\Domain\Seo\Data\EntitySeoData;
use App\Domain\Seo\Redirects\Services\SeoSlugRedirectHistory;
use App\Domain\Seo\Repositories\EntitySeoRepository;
use App\Models\Category;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Media\ImageStorageService;
use App\Support\Slugs\UniqueSlugGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class UpdateCategoryAction
{
    public function __construct(
        private UniqueSlugGenerator $slugGenerator,
        private CategoryHierarchyService $hierarchyService,
        private ImageStorageService $imageStorage,
        private ?EntitySeoRepository $seoRepository = null,
        private ?SeoSlugRedirectHistory $slugRedirects = null,
    ) {}

    public function execute(
        Category $category,
        UpdateCategoryData $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
        ?EntitySeoData $seo = null,
    ): Category {
        $newImagePath = null;

        try {
            if ($image !== null) {
                $newImagePath = $this->imageStorage->store(
                    image: $image,
                    directory: 'catalog/categories',
                );
            }

            [$updatedCategory, $oldImagePath] = app(DurableCacheEpoch::class)->catalogMutation(
                function () use (
                    $category,
                    $data,
                    $newImagePath,
                    $removeImage,
                    $seo,
                ): array {
                    $lockedCategory = Category::query()
                        ->whereKey($category->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $oldSlug = $lockedCategory->slug;
                    $oldImagePath = $lockedCategory->image_path;
                    $finalImagePath = $newImagePath ?? ($removeImage ? null : $oldImagePath);

                    $this->hierarchyService
                        ->ensureCanAssignParent(
                            category: $lockedCategory,
                            parentId: $data->parentId,
                        );

                    $slugSource = $data->slug ?: $data->name;

                    $slug = $this->slugGenerator
                        ->generate(
                            table: 'categories',
                            value: $slugSource,
                            ignoreId: $lockedCategory->id,
                        );

                    $lockedCategory->update([
                        'parent_id' => $data->parentId,
                        'name' => $data->name,
                        'slug' => $slug,
                        'description' => $data->description,
                        'image_path' => $finalImagePath,
                        'position' => $data->position,
                        'is_active' => $data->isActive,
                        'meta_title' => $data->metaTitle,
                        'meta_description' => $data->metaDescription,
                    ]);

                    if ($oldImagePath !== $finalImagePath) {
                        app(CatalogImageDerivativeLifecycle::class)->revoke(CatalogImageOwner::Category, $lockedCategory->id);
                    }

                    if ($seo !== null) {
                        ($this->seoRepository
                            ?? app(EntitySeoRepository::class))
                            ->save(
                                $lockedCategory,
                                $seo,
                            );
                    }

                    ($this->slugRedirects
                        ?? app(SeoSlugRedirectHistory::class))
                        ->record(
                            entityType: SeoSlugRedirectHistory::CATEGORY,
                            entityId: $lockedCategory->id,
                            oldSlug: $oldSlug,
                            newSlug: $slug,
                        );

                    return [$lockedCategory->refresh(), $oldImagePath];
                },
            );
        } catch (Throwable $exception) {
            if ($newImagePath !== null) {
                $this->imageStorage->delete(
                    $newImagePath,
                );
            }

            throw $exception;
        }

        if ($oldImagePath !== null && $oldImagePath !== $updatedCategory->image_path) {
            DB::afterCommit(fn () => $this->imageStorage->delete($oldImagePath));
        }

        if ($oldImagePath !== $updatedCategory->image_path && $updatedCategory->image_path !== null) {
            app(CatalogImageDerivativeLifecycle::class)->afterChange(CatalogImageOwner::Category, $updatedCategory->id);
        }

        return $updatedCategory;
    }
}
