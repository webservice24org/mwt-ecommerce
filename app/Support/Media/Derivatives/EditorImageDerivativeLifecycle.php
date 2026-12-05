<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final readonly class EditorImageDerivativeLifecycle
{
    public function __construct(
        private EditorImageDerivativeSource $source,
        private PrivateImageDerivativeStore $store,
    ) {}

    /** Call only after the sanitized and finalized content has been saved, within its transaction. */
    public function afterPageChange(Page $page): void
    {
        $this->afterChange(EditorImageOwner::ClassicPage, $page->id, $page->content_mode === PageContentMode::Classic ? $page->content : null);
    }

    /** Call only after the sanitized and finalized description has been saved. */
    public function afterProductChange(Product $product): void
    {
        $this->afterChange(EditorImageOwner::ProductDescription, $product->id, $product->description);
    }

    private function afterChange(EditorImageOwner $owner, int $id, ?string $html): void
    {
        $paths = $this->paths($owner, $id, $html);
        $query = DB::table($owner->table())->where($owner->foreignKey(), $id);
        if ($paths !== []) {
            $query->whereNotIn('source_key', array_map(static fn (string $path): string => hash('sha256', $path), $paths));
        }
        $query->delete();
        if ($paths !== [] && $owner->enabled()) {
            DB::afterCommit(function () use ($owner, $id): void {
                try {
                    if (ImageDerivativeQueue::enabled()) {
                        ImageDerivativeQueue::enqueue(new ImageDerivativeWork($owner->value, $id));
                    } else {
                        $this->refresh($owner, $id);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }
    }

    /** @return list<string> */
    private function paths(EditorImageOwner $owner, int $id, ?string $html): array
    {
        return $owner->usesSupportedDisk() ? EditorImageReferences::paths($owner, $id, $html) : [];
    }

    /** @return array<string, array<string, string>> */
    public function refresh(EditorImageOwner $owner, int $id): array
    {
        return DB::transaction(function () use ($owner, $id): array {
            if ($owner === EditorImageOwner::ClassicPage) {
                $page = Page::query()->whereKey($id)->lockForUpdate()->first();
                if ($page === null) {
                    return ['owner' => ['status' => 'owner_unavailable']];
                }
                $html = $page->content_mode === PageContentMode::Classic ? $page->content : null;
            } else {
                $product = Product::query()->whereKey($id)->lockForUpdate()->first();
                if ($product === null) {
                    return ['owner' => ['status' => 'owner_unavailable']];
                }
                $html = $product->description;
            }
            $paths = $this->paths($owner, $id, $html);
            DB::table($owner->table())->where($owner->foreignKey(), $id)->delete();
            if ($paths === []) {
                return ['owner' => ['status' => 'source_unavailable']];
            }
            $results = [];
            foreach ($paths as $path) {
                $results[$path] = $this->refreshPath($owner, $id, $path);
            }

            return $results;
        });
    }

    /** @return array<string, string> */
    private function refreshPath(EditorImageOwner $owner, int $id, string $path): array
    {
        $bytes = $this->source->read($owner, $id, $path);
        if ($bytes === null) {
            return ['source' => 'source_unavailable'];
        }
        $key = hash('sha256', $path);
        $digest = hash('sha256', $bytes);
        $statuses = [];
        foreach ([ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail] as $profile) {
            try {
                $result = $this->store->stageEditorImage($owner, $id, $path, $bytes, $profile);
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
                'source_key' => $key,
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
        $current = $this->source->read($owner, $id, $path);
        if ($current === null || ! hash_equals($digest, hash('sha256', $current))) {
            DB::table($owner->table())->where($owner->foreignKey(), $id)->where('source_key', $key)->delete();

            return ['source' => 'source_changed'];
        }

        return $statuses;
    }
}
