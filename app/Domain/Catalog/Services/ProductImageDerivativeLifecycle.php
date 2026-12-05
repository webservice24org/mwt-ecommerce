<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\PrivateImageDerivativeStore;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final readonly class ProductImageDerivativeLifecycle
{
    public const TABLE = 'product_image_derivatives';

    public function __construct(
        private ProductImageDerivativeSource $source,
        private PrivateImageDerivativeStore $store,
    ) {}

    /**
     * Called only after the upload transaction succeeds. Existing originals remain
     * authoritative even when optional derivative processing fails.
     */
    public function afterUpload(int $productId, int $imageId): void
    {
        if (config('image-derivatives.product_upload_enabled') !== true) {
            return;
        }
        DB::afterCommit(function () use ($productId, $imageId): void {
            try {
                if (ImageDerivativeQueue::enabled()) {
                    ImageDerivativeQueue::enqueue(new ImageDerivativeWork('product', $imageId, $productId));
                } else {
                    $this->refresh($productId, $imageId);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /**
     * Internal trusted invocation only; no route or public serving contract.
     * Product-first locking serializes supported catalog image mutations.
     * Private blobs are immutable; unreferenced blobs are retained for future GC.
     *
     * @return array<string, string> Profile statuses, or a source-level status.
     */
    public function refresh(int $productId, int $imageId): array
    {
        return DB::transaction(function () use ($productId, $imageId): array {
            $product = Product::query()->whereKey($productId)->lockForUpdate()->first();
            if ($product === null) {
                return ['source' => 'not_owned'];
            }
            $image = ProductImage::query()->where('product_id', $product->id)->whereKey($imageId)->lockForUpdate()->first();
            if ($image === null) {
                return ['source' => 'not_owned'];
            }
            $bytes = $this->source->read($product->id, $image->path);
            // Rebuild the authoritative v1 registry as one DB transaction.
            DB::table(self::TABLE)->where('product_image_id', $image->id)->where('version', ImageDerivativeProfile::VERSION)->delete();
            if ($bytes === null) {
                return ['source' => 'source_unavailable'];
            }

            $digest = hash('sha256', $bytes);
            $statuses = [];
            foreach ([ImageDerivativeProfile::Thumbnail, ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail] as $profile) {
                try {
                    $result = $this->store->stage($image->path, $bytes, $profile);
                } catch (RuntimeException $exception) {
                    report($exception);
                    $result = ['status' => 'storage_failed'];
                }
                $metadata = $result['metadata'] ?? null;
                $status = $result['status'];
                if ($status === 'ready' && $metadata === null) {
                    $status = 'storage_failed';
                }
                DB::table(self::TABLE)->insert([
                    'product_image_id' => $image->id,
                    'version' => ImageDerivativeProfile::VERSION,
                    'profile' => $profile->value,
                    'source_path' => $image->path,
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
            $current = $this->source->read($product->id, $image->path);
            if ($current === null || ! hash_equals($digest, hash('sha256', $current))) {
                DB::table(self::TABLE)->where('product_image_id', $image->id)->where('version', ImageDerivativeProfile::VERSION)->delete();

                return ['source' => 'source_changed'];
            }

            return $statuses;
        });
    }
}
