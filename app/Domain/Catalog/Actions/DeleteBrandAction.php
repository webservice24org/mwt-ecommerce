<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Models\Brand;
use App\Support\Cache\DurableCacheEpoch;
use App\Support\Media\ImageStorageService;
use Illuminate\Support\Facades\DB;

final readonly class DeleteBrandAction
{
    public function __construct(
        private ImageStorageService $imageStorage,
    ) {}

    public function execute(Brand $brand): void
    {
        $logoPath = app(DurableCacheEpoch::class)->catalogMutation(
            static function () use ($brand): ?string {
                $locked = Brand::query()->whereKey($brand->id)->lockForUpdate()->firstOrFail();
                $path = $locked->logo_path;
                $locked->delete();

                return $path;
            },
        );

        DB::afterCommit(fn () => $this->imageStorage->delete($logoPath));
    }
}
