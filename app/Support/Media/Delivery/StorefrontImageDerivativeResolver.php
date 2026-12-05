<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\Catalog\Services\CatalogImageDerivativeSource;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Domain\Catalog\Services\ProductImageDerivativeSource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use stdClass;
use Throwable;

final readonly class StorefrontImageDerivativeResolver
{
    public const MAX_BATCH_INPUT = 128;

    public const MAX_BATCH_OWNERS = 64;

    public const MAX_BATCH_SOURCE_BYTES = 32 * 1024 * 1024;

    public function __construct(
        private ProductImageDerivativeSource $productSource,
        private CatalogImageDerivativeSource $catalogSource,
    ) {}

    /**
     * Optional enhancement only: callers retain their existing original URL and alt text.
     * Product owner is the saved gallery image ID, not the product ID.
     *
     * @return list<array{url: string, width: int, height: int, profile: string}>
     */
    public function candidates(string $module, int $owner, ?string $expectedPath = null): array
    {
        try {
            $source = $this->publicSource($module, $owner);
            if ($source === null || ($expectedPath !== null && $source['path'] !== $expectedPath)) {
                return [];
            }
            $snapshot = new DerivativeSourceSnapshot($source['path'], $source['bytes']);
            $candidates = [];
            foreach ($source['profiles'] as $profile) {
                $verified = $this->verified($source, $owner, $profile, $snapshot);
                if ($verified === null || isset($candidates[$verified->width])) {
                    continue;
                }
                $candidates[$verified->width] = [
                    'url' => route('media.derivatives.show', ['module' => $module, 'owner' => $owner, 'profile' => $profile->value, 'identity' => $verified->identity], false),
                    'width' => $verified->width,
                    'height' => $verified->height,
                    'profile' => $profile->value,
                ];
            }
            ksort($candidates, SORT_NUMERIC);

            return array_values($candidates);
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * Resolve a bounded set of saved product gallery image IDs for a single page.
     * Never trust publication state or paths supplied by a caller. Two read queries
     * for a nonempty public batch, then at most one original read per eligible owner.
     * Missing entries mean original-only delivery. This is not an authorization cache.
     *
     * @param  list<int>  $owners
     * @param  array<int, string>|null  $expectedUrls  Optional exact public response URLs.
     * @return array<int, list<array{url: string, width: int, height: int, profile: string}>>
     */
    public function productCandidates(array $owners, ?array $expectedUrls = null): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true || count($owners) > self::MAX_BATCH_INPUT) {
            return [];
        }
        $ids = [];
        foreach ($owners as $owner) {
            if ($owner < 1) {
                return [];
            }
            $ids[$owner] = $owner;
        }
        if ($ids === [] || count($ids) > self::MAX_BATCH_OWNERS) {
            return [];
        }

        $profiles = [ImageDerivativeProfile::Thumbnail, ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail];
        try {
            $images = ProductImage::query()->whereIn('id', array_values($ids))
                ->whereIn('product_id', Product::query()->published()->select('id'))
                ->get(['id', 'product_id', 'path'])->keyBy('id');
            if ($images->isEmpty()) {
                return [];
            }
            $rows = DB::table(ProductImageDerivativeLifecycle::TABLE)
                ->whereIn('product_image_id', $images->modelKeys())
                ->where('version', ImageDerivativeProfile::VERSION)
                ->where('status', 'ready')
                ->whereIn('profile', array_map(static fn (ImageDerivativeProfile $profile): string => $profile->value, $profiles))
                ->get();
            /** @var array<int, array<string, stdClass>> $registry */
            $registry = [];
            foreach ($rows as $row) {
                $registry[(int) $row->product_image_id][(string) $row->profile] = $row;
            }
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        $remaining = self::MAX_BATCH_SOURCE_BYTES;
        $result = [];
        foreach ($ids as $id) {
            $image = $images->get($id);
            if ($image === null || ! isset($registry[$id])) {
                continue;
            }
            // Reserve the maximum possible read before starting I/O. A failed read
            // is charged conservatively because its actual bytes are not known.
            $reservation = ImageDerivativeEncoder::MAX_BYTES + 1;
            if ($remaining < $reservation) {
                break;
            }
            $remaining -= $reservation;
            try {
                if ($expectedUrls !== null && ! $this->matchesUrl($image->path, $expectedUrls[$id] ?? null)) {
                    $remaining += $reservation;

                    continue;
                }
                $bytes = $this->productSource->read($image->product_id, $image->path);
                if ($bytes === null) {
                    continue;
                }
                $remaining += $reservation - strlen($bytes);
                $snapshot = new DerivativeSourceSnapshot($image->path, $bytes);
                $candidates = [];
                foreach ($profiles as $profile) {
                    $row = $registry[$id][$profile->value] ?? null;
                    if ($row === null) {
                        continue;
                    }
                    $verified = VerifiedDerivative::read(storage_path(), $image->path, $snapshot, $profile, $row);
                    if ($verified === null || isset($candidates[$verified->width])) {
                        continue;
                    }
                    $candidates[$verified->width] = [
                        'url' => route('media.derivatives.show', ['module' => 'product', 'owner' => $id, 'profile' => $profile->value, 'identity' => $verified->identity], false),
                        'width' => $verified->width,
                        'height' => $verified->height,
                        'profile' => $profile->value,
                    ];
                }
                ksort($candidates, SORT_NUMERIC);
                if ($candidates !== []) {
                    $result[$id] = array_values($candidates);
                }
            } catch (Throwable $exception) {
                // An optional enhancement for one owner must not suppress the page.
                report($exception);
            }
        }

        return $result;
    }

    /**
     * One active-owner query and one ready registry query per catalog module.
     * Exact response URL matching prevents enrichment of stale cached references.
     *
     * @param  array<int, string>  $expectedUrls
     * @return array<int, list<array{url: string, width: int, height: int, profile: string}>>
     */
    public function catalogCandidates(string $module, array $expectedUrls): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true || ! in_array($module, ['category', 'brand'], true)
            || $expectedUrls === [] || count($expectedUrls) > self::MAX_BATCH_OWNERS) {
            return [];
        }
        foreach ($expectedUrls as $id => $url) {
            if ($id < 1 || $url === '') {
                return [];
            }
        }
        $catalog = $module === 'category' ? CatalogImageOwner::Category : CatalogImageOwner::Brand;
        $paths = [];
        try {
            if ($catalog === CatalogImageOwner::Category) {
                foreach (Category::query()->whereIn('id', array_keys($expectedUrls))->where('is_active', true)->get(['id', 'image_path']) as $category) {
                    if ($category->image_path !== null && $this->matchesUrl($category->image_path, $expectedUrls[$category->id] ?? null)) {
                        $paths[$category->id] = $category->image_path;
                    }
                }
            } else {
                foreach (Brand::query()->whereIn('id', array_keys($expectedUrls))->where('is_active', true)->get(['id', 'logo_path']) as $brand) {
                    if ($brand->logo_path !== null && $this->matchesUrl($brand->logo_path, $expectedUrls[$brand->id] ?? null)) {
                        $paths[$brand->id] = $brand->logo_path;
                    }
                }
            }
            if ($paths === []) {
                return [];
            }
            $foreign = $catalog->foreignKey();
            $rows = DB::table($catalog->table())->whereIn($foreign, array_keys($paths))
                ->where('version', ImageDerivativeProfile::VERSION)->where('status', 'ready')
                ->whereIn('profile', ['thumbnail', 'card'])->get();
            /** @var array<int, array<string, stdClass>> $registry */
            $registry = [];
            foreach ($rows as $row) {
                $registry[(int) $row->{$foreign}][(string) $row->profile] = $row;
            }
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        $remaining = self::MAX_BATCH_SOURCE_BYTES;
        $result = [];
        foreach ($expectedUrls as $id => $url) {
            if (! isset($paths[$id], $registry[$id])) {
                continue;
            }
            $reservation = ImageDerivativeEncoder::MAX_BYTES + 1;
            if ($remaining < $reservation) {
                break;
            }
            $remaining -= $reservation;
            try {
                $path = $paths[$id];
                $bytes = $this->catalogSource->read($catalog, $path);
                if ($bytes === null) {
                    continue;
                }
                $remaining += $reservation - strlen($bytes);
                $snapshot = new DerivativeSourceSnapshot($path, $bytes);
                $candidates = [];
                foreach ([ImageDerivativeProfile::Thumbnail, ImageDerivativeProfile::Card] as $profile) {
                    $row = $registry[$id][$profile->value] ?? null;
                    if ($row === null) {
                        continue;
                    }
                    $verified = VerifiedDerivative::read(storage_path(), $path, $snapshot, $profile, $row);
                    if ($verified === null || isset($candidates[$verified->width])) {
                        continue;
                    }
                    $candidates[$verified->width] = [
                        'url' => route('media.derivatives.show', ['module' => $module, 'owner' => $id, 'profile' => $profile->value, 'identity' => $verified->identity], false),
                        'width' => $verified->width,
                        'height' => $verified->height,
                        'profile' => $profile->value,
                    ];
                }
                ksort($candidates, SORT_NUMERIC);
                if ($candidates !== []) {
                    $result[$id] = array_values($candidates);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $result;
    }

    private function matchesUrl(string $path, ?string $expected): bool
    {
        if ($expected === null || $expected === '') {
            return false;
        }

        return $this->matchesDiskUrl(Storage::disk('public'), $path, $expected);
    }

    /** Validate the actual adapter at the runtime boundary, including custom disks. */
    private function matchesDiskUrl(mixed $disk, string $path, string $expected): bool
    {
        return $disk instanceof FilesystemAdapter && $disk->url($path) === $expected;
    }

    /** Resolve authorization and current source again for every HTTP request. */
    public function bytes(string $module, int $owner, string $profileName, string $identity): ?string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $identity) !== 1) {
            return null;
        }
        $profile = ImageDerivativeProfile::tryFrom($profileName);
        if ($profile === null) {
            return null;
        }
        try {
            $source = $this->publicSource($module, $owner);
            if ($source === null || ! in_array($profile, $source['profiles'], true)) {
                return null;
            }
            $verified = $this->verified($source, $owner, $profile);

            return $verified !== null && hash_equals($verified->identity, $identity) ? $verified->bytes : null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /** @return array{path: string, bytes: string, table: string, foreign: string, profiles: list<ImageDerivativeProfile>}|null */
    private function publicSource(string $module, int $owner): ?array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true || $owner < 1) {
            return null;
        }
        $profiles = [ImageDerivativeProfile::Thumbnail, ImageDerivativeProfile::Card];
        if ($module === 'product') {
            $image = ProductImage::query()->whereKey($owner)->first();
            if ($image === null || ! Product::query()->published()->whereKey($image->product_id)->exists()) {
                return null;
            }
            $path = $image->path;
            $bytes = $this->productSource->read($image->product_id, $path);
            $table = ProductImageDerivativeLifecycle::TABLE;
            $foreign = 'product_image_id';
            $profiles[] = ImageDerivativeProfile::Detail;
        } elseif ($module === 'category' || $module === 'brand') {
            $catalog = $module === 'category' ? CatalogImageOwner::Category : CatalogImageOwner::Brand;
            $path = $catalog === CatalogImageOwner::Category
                ? Category::query()->whereKey($owner)->where('is_active', true)->first()?->image_path
                : Brand::query()->whereKey($owner)->where('is_active', true)->first()?->logo_path;
            if ($path === null) {
                return null;
            }
            $bytes = $this->catalogSource->read($catalog, $path);
            $table = $catalog->table();
            $foreign = $catalog->foreignKey();
        } else {
            // Branding, Page Builder, and editor content require their own publication policy.
            return null;
        }

        return $bytes === null ? null : ['path' => $path, 'bytes' => $bytes, 'table' => $table, 'foreign' => $foreign, 'profiles' => $profiles];
    }

    /** @param  array{path: string, bytes: string, table: string, foreign: string, profiles: list<ImageDerivativeProfile>}  $source */
    private function verified(array $source, int $owner, ImageDerivativeProfile $profile, ?DerivativeSourceSnapshot $snapshot = null): ?VerifiedDerivative
    {
        $row = DB::table($source['table'])->where($source['foreign'], $owner)
            ->where('version', ImageDerivativeProfile::VERSION)->where('profile', $profile->value)->first();

        return $row === null ? null : VerifiedDerivative::read(storage_path(), $source['path'], $snapshot ?? $source['bytes'], $profile, $row);
    }
}
