<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Models\Category;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Media\ImageStorageService;
use Illuminate\Support\Facades\DB;

final readonly class DeleteCategoryAction
{
    public function __construct(
        private ImageStorageService $imageStorage,
    ) {}

    public function execute(
        Category $category,
    ): void {
        $imagePath = app(DurableCacheEpoch::class)->catalogMutation(
            static function () use ($category): ?string {
                $locked = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
                $path = $locked->image_path;
                $locked->delete();

                return $path;
            },
        );

        DB::afterCommit(fn () => $this->imageStorage->delete($imagePath));
    }
}
