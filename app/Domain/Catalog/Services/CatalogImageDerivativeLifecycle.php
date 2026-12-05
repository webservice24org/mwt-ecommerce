<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\PrivateImageDerivativeStore;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final readonly class CatalogImageDerivativeLifecycle
{
    public function __construct(
        private CatalogImageDerivativeSource $source,
        private PrivateImageDerivativeStore $store,
    ) {}

    /** Revoke all versions inside the authoritative owner mutation transaction. */
    public function revoke(CatalogImageOwner $owner, int $id): void
    {
        DB::table($owner->table())->where($owner->foreignKey(), $id)->delete();
    }

    public function afterChange(CatalogImageOwner $owner, int $id): void
    {
        if (config('image-derivatives.catalog_upload_enabled') !== true) {
            return;
        }

        DB::afterCommit(function () use ($owner, $id): void {
            try {
                if (ImageDerivativeQueue::enabled()) {
                    ImageDerivativeQueue::enqueue(new ImageDerivativeWork($owner === CatalogImageOwner::Category ? 'category' : 'brand', $id));
                } else {
                    $this->refresh($owner, $id);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /**
     * Internal invocation only. A locked database owner determines the path;
     * no caller-supplied media path or public serving contract is accepted.
     *
     * @return array<string, string>
     */
    public function refresh(CatalogImageOwner $owner, int $id): array
    {
        return DB::transaction(function () use ($owner, $id): array {
            $record = match ($owner) {
                CatalogImageOwner::Category => Category::query()->whereKey($id)->lockForUpdate()->first(),
                CatalogImageOwner::Brand => Brand::query()->whereKey($id)->lockForUpdate()->first(),
            };
            if ($record === null) {
                return ['source' => 'not_owned'];
            }
            $path = $record instanceof Category ? $record->image_path : $record->logo_path;
            $this->revoke($owner, $id);
            if ($path === null || ($bytes = $this->source->read($owner, $path)) === null) {
                return ['source' => 'source_unavailable'];
            }

            $digest = hash('sha256', $bytes);
            $statuses = [];
            foreach ([ImageDerivativeProfile::Thumbnail, ImageDerivativeProfile::Card] as $profile) {
                try {
                    $result = $this->store->stageCatalogImage($path, $bytes, $profile);
                } catch (RuntimeException $exception) {
                    report($exception);
                    $result = ['status' => 'storage_failed'];
                }
                $metadata = $result['metadata'] ?? null;
                $status = $result['status'];
                if ($status === 'ready' && $metadata === null) {
                    $status = 'storage_failed';
                }
                DB::table($owner->table())->insert([
                    $owner->foreignKey() => $id,
                    'version' => ImageDerivativeProfile::VERSION,
                    'profile' => $profile->value,
                    'source_path' => $path,
                    'source_sha256' => $digest,
                    'source_bytes' => strlen($bytes),
                    'status' => $status,
                    'derivative_path' => $metadata['path'] ?? null,
                    'derivative_sha256' => $metadata['sha256'] ?? null,
                    'derivative_bytes' => $metadata['bytes'] ?? null,
                    'width' => $metadata['width'] ?? null,
                    'height' => $metadata['height'] ?? null,
                    'updated_at' => now(),
                ]);
                $statuses[$profile->value] = $status;
            }

            // Refuse to retain metadata if the source disappeared or changed while encoding.
            $current = $this->source->read($owner, $path);
            if ($current === null || ! hash_equals($digest, hash('sha256', $current))) {
                $this->revoke($owner, $id);

                return ['source' => 'source_changed'];
            }

            return $statuses;
        });
    }
}
