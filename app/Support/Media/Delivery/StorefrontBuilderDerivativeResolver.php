<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeSource;
use App\Models\Page;
use App\Models\PageSection;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/**
 * Optional enhancement only. Publication and exact saved source membership are
 * rechecked for each request; candidates are not an authorization cache.
 *
 * @phpstan-type Candidate array{url: string, width: int, height: int, profile: string}
 * @phpstan-type ReferencePlan array{table: string, paths: list<string>, profiles: list<ImageDerivativeProfile>}
 */
final readonly class StorefrontBuilderDerivativeResolver
{
    public const MAX_SECTIONS = 32;

    public const MAX_SOURCES = 64;

    public const MAX_SOURCE_BYTES = 32 * 1024 * 1024;

    private const MAX_ROWS = self::MAX_SECTIONS * 12 * 3;

    public function __construct(private PromotionalBannerDerivativeSource $source) {}

    /**
     * One public owner query and at most three registry queries. Call only on a
     * public response, outside caches; missing entries retain the original URL.
     *
     * @param  list<int>  $sectionIds
     * @return array<int, array<string, list<Candidate>>>
     */
    public function pageCandidates(int $pageId, array $sectionIds): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true || $pageId < 1 || count($sectionIds) > self::MAX_SECTIONS) {
            return [];
        }
        $ids = [];
        foreach ($sectionIds as $id) {
            if ($id < 1) {
                return [];
            }
            $ids[$id] = $id;
        }
        if ($ids === []) {
            return [];
        }
        /** @var array<int, ReferencePlan> $plans */
        $plans = [];
        $groups = [];
        /** @var array<int, array<string, array<string, stdClass>>> $registry */
        $registry = [];
        try {
            $sections = $this->publicSections()->where('page_id', $pageId)->whereIn('id', array_values($ids))->get()->keyBy('id');
            foreach ($ids as $id) {
                $section = $sections->get($id);
                if ($section === null) {
                    continue;
                }
                $plan = StorefrontBuilderImagePolicy::references($pageId, $section->type, $section->template, $section->config);
                if ($plan === null || $plan['paths'] === []) {
                    continue;
                }
                $plans[$id] = $plan;
                $groups[$plan['table']][] = $id;
            }
            foreach ($groups as $table => $owners) {
                $rows = DB::table($table)->whereIn('page_section_id', $owners)
                    ->where('version', ImageDerivativeProfile::VERSION)->where('status', 'ready')
                    ->limit(self::MAX_ROWS + 1)->get();
                if ($rows->count() > self::MAX_ROWS) {
                    return [];
                }
                foreach ($rows as $row) {
                    $registry[(int) $row->page_section_id][(string) $row->source_path][(string) $row->profile] = $row;
                }
            }
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
        $remaining = self::MAX_SOURCE_BYTES;
        $sources = 0;
        $result = [];
        foreach ($plans as $id => $plan) {
            foreach ($plan['paths'] as $path) {
                $rows = $registry[$id][$path] ?? [];
                if ($rows === []) {
                    continue;
                }
                $reservation = ImageDerivativeEncoder::MAX_BYTES + 1;
                if ($sources >= self::MAX_SOURCES || $remaining < $reservation) {
                    return $result;
                }
                $sources++;
                $remaining -= $reservation;
                try {
                    $bytes = $this->source->read($pageId, $path);
                    if ($bytes === null) {
                        continue;
                    }
                    $remaining += $reservation - strlen($bytes);
                    $snapshot = new DerivativeSourceSnapshot($path, $bytes);
                    $candidates = [];
                    foreach ($plan['profiles'] as $profile) {
                        $row = $rows[$profile->value] ?? null;
                        if ($row === null) {
                            continue;
                        }
                        $verified = VerifiedDerivative::read(storage_path(), $path, $snapshot, $profile, $row);
                        if ($verified === null || isset($candidates[$verified->width])) {
                            continue;
                        }
                        $candidates[$verified->width] = [
                            'url' => route('media.builder-derivatives.show', ['owner' => $id, 'source' => hash('sha256', $path), 'profile' => $profile->value, 'identity' => $verified->identity], false),
                            'width' => $verified->width,
                            'height' => $verified->height,
                            'profile' => $profile->value,
                        ];
                    }
                    ksort($candidates, SORT_NUMERIC);
                    if ($candidates !== []) {
                        $result[$id]['/storage/'.$path] = array_values($candidates);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        return $result;
    }

    public function bytes(int $owner, string $sourceKey, string $profileName, string $identity): ?string
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true || $owner < 1
            || preg_match('/\A[a-f0-9]{64}\z/D', $sourceKey) !== 1 || preg_match('/\A[a-f0-9]{64}\z/D', $identity) !== 1) {
            return null;
        }
        $profile = ImageDerivativeProfile::tryFrom($profileName);
        if ($profile === null) {
            return null;
        }
        try {
            $section = $this->publicSections()->whereKey($owner)->first();
            if ($section === null) {
                return null;
            }
            $plan = StorefrontBuilderImagePolicy::references($section->page_id, $section->type, $section->template, $section->config);
            if ($plan === null || ! in_array($profile, $plan['profiles'], true)) {
                return null;
            }
            foreach ($plan['paths'] as $path) {
                if (! hash_equals(hash('sha256', $path), $sourceKey)) {
                    continue;
                }
                $row = DB::table($plan['table'])->where('page_section_id', $owner)->where('source_path', $path)
                    ->where('profile', $profileName)->where('version', ImageDerivativeProfile::VERSION)->where('status', 'ready')->first();
                if ($row === null || ($bytes = $this->source->read($section->page_id, $path)) === null) {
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

    /** @return Builder<PageSection> */
    private function publicSections(): Builder
    {
        return PageSection::query()->where('is_enabled', true)
            ->whereIn('page_id', Page::query()->published()->where('content_mode', PageContentMode::Builder->value)->select('id'));
    }
}
