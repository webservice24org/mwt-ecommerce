<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Models\Page;
use App\Models\Product;
use App\Support\Media\Derivatives\EditorImageDerivativeSource;
use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\EditorImageReferences;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The persisted public HTML, not a supplied path or candidate, authorizes delivery.
 *
 * @phpstan-type Candidate array{url: string, width: int, height: int, profile: string}
 */
final readonly class StorefrontEditorDerivativeResolver
{
    public const MAX_SOURCE_BYTES = 32 * 1024 * 1024;

    private const PROFILES = [ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail];

    public function __construct(private EditorImageDerivativeSource $source) {}

    /**
     * One authoritative owner query and at most one registry query. Missing entries
     * retain original rendering. Never persist candidates or use them in previews.
     *
     * @return array<string, list<Candidate>>
     */
    public function candidates(EditorImageOwner $owner, int $id): array
    {
        if (! $this->enabled($owner, $id)) {
            return [];
        }
        try {
            $paths = $this->publicPaths($owner, $id);
            if ($paths === []) {
                return [];
            }
            $limit = EditorImageReferences::MAX_SOURCES * count(self::PROFILES);
            $rows = DB::table($owner->table())->where($owner->foreignKey(), $id)
                ->whereIn('source_key', array_map(static fn (string $path): string => hash('sha256', $path), $paths))
                ->whereIn('profile', ['card', 'detail'])->where('version', ImageDerivativeProfile::VERSION)
                ->where('status', 'ready')->limit($limit + 1)->get();
            if ($rows->count() > $limit) {
                return [];
            }
            $registry = [];
            foreach ($rows as $row) {
                $registry[(string) $row->source_key][(string) $row->profile] = $row;
            }
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
        $result = [];
        $remaining = self::MAX_SOURCE_BYTES;
        foreach ($paths as $path) {
            $key = hash('sha256', $path);
            $profiles = $registry[$key] ?? [];
            if ($profiles === []) {
                continue;
            }
            $reservation = ImageDerivativeEncoder::MAX_BYTES + 1;
            if ($remaining < $reservation) {
                break;
            }
            $remaining -= $reservation;
            try {
                $bytes = $this->source->read($owner, $id, $path);
                if ($bytes === null) {
                    continue;
                }
                $remaining += $reservation - strlen($bytes);
                $snapshot = new DerivativeSourceSnapshot($path, $bytes);
                $candidates = [];
                foreach (self::PROFILES as $profile) {
                    $row = $profiles[$profile->value] ?? null;
                    if ($row === null) {
                        continue;
                    }
                    $verified = VerifiedDerivative::read(storage_path(), $path, $snapshot, $profile, $row);
                    if ($verified === null || isset($candidates[$verified->width])) {
                        continue;
                    }
                    $candidates[$verified->width] = [
                        'url' => route('media.editor-derivatives.show', ['module' => $owner->value, 'owner' => $id, 'source' => $key, 'profile' => $profile->value, 'identity' => $verified->identity], false),
                        'width' => $verified->width,
                        'height' => $verified->height,
                        'profile' => $profile->value,
                    ];
                }
                ksort($candidates, SORT_NUMERIC);
                if ($candidates !== []) {
                    $result['/storage/'.$path] = array_values($candidates);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $result;
    }

    public function bytes(EditorImageOwner $owner, int $id, string $sourceKey, string $profileName, string $identity): ?string
    {
        if (! $this->enabled($owner, $id) || preg_match('/\A[a-f0-9]{64}\z/D', $sourceKey) !== 1
            || preg_match('/\A[a-f0-9]{64}\z/D', $identity) !== 1) {
            return null;
        }
        $profile = ImageDerivativeProfile::tryFrom($profileName);
        if ($profile === null || ! in_array($profile, self::PROFILES, true)) {
            return null;
        }
        try {
            foreach ($this->publicPaths($owner, $id) as $path) {
                if (! hash_equals(hash('sha256', $path), $sourceKey)) {
                    continue;
                }
                $row = DB::table($owner->table())->where($owner->foreignKey(), $id)
                    ->where('source_key', $sourceKey)->where('source_path', $path)->where('profile', $profileName)
                    ->where('version', ImageDerivativeProfile::VERSION)->where('status', 'ready')->first();
                if ($row === null || ($bytes = $this->source->read($owner, $id, $path)) === null) {
                    return null;
                }
                $verified = VerifiedDerivative::read(storage_path(), $path, $bytes, $profile, $row);

                return $verified !== null && hash_equals($verified->identity, $identity) ? $verified->bytes : null;
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return null;
    }

    private function enabled(EditorImageOwner $owner, int $id): bool
    {
        return config('image-derivatives.storefront_delivery_enabled') === true && $id > 0 && $owner->usesSupportedDisk();
    }

    /** @return list<string> */
    private function publicPaths(EditorImageOwner $owner, int $id): array
    {
        if ($owner === EditorImageOwner::ClassicPage) {
            $page = Page::query()->published()->where('content_mode', PageContentMode::Classic->value)->whereKey($id)->first();
            $html = $page?->content;
        } else {
            $product = Product::query()->published()->whereKey($id)->first();
            $html = $product?->description;
        }

        return EditorImageReferences::paths($owner, $id, $html);
    }
}
