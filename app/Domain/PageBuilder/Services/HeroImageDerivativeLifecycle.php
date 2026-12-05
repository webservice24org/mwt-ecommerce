<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Services;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Models\Page;
use App\Models\PageSection;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\PrivateImageDerivativeStore;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final readonly class HeroImageDerivativeLifecycle
{
    public function __construct(
        private PromotionalBannerDerivativeSource $source,
        private PrivateImageDerivativeStore $store,
    ) {}

    /** Call after saving while holding page and section locks. */
    public function afterChange(Page $page, PageSection $section): void
    {
        $paths = $this->currentPaths($page, $section);
        $query = DB::table('hero_image_derivatives')->where('page_section_id', $section->id);
        if ($paths !== []) {
            $query->whereNotIn('source_key', array_map(static fn (string $path): string => hash('sha256', $path), $paths));
        }
        $query->delete();
        if ($paths !== [] && config('image-derivatives.hero_upload_enabled') === true) {
            $pageId = $page->id;
            $sectionId = $section->id;
            DB::afterCommit(function () use ($pageId, $sectionId): void {
                try {
                    if (ImageDerivativeQueue::enabled()) {
                        ImageDerivativeQueue::enqueue(new ImageDerivativeWork('hero', $sectionId, $pageId));
                    } else {
                        $this->refresh($pageId, $sectionId);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }
    }

    public function revokeForPage(int $pageId): void
    {
        DB::table('hero_image_derivatives')->whereIn('page_section_id', static function (Builder $query) use ($pageId): void {
            $query->select('id')->from('page_sections')->where('page_id', $pageId);
        })->delete();
    }

    /** @return array<string, array<string, string>> */
    public function refresh(int $pageId, int $sectionId): array
    {
        return DB::transaction(function () use ($pageId, $sectionId): array {
            $page = Page::query()->whereKey($pageId)->lockForUpdate()->first();
            if ($page === null) {
                return ['section' => ['status' => 'owner_unavailable']];
            }
            $section = PageSection::query()->whereKey($sectionId)->where('page_id', $pageId)->lockForUpdate()->first();
            if ($section === null) {
                return ['section' => ['status' => 'owner_unavailable']];
            }
            $paths = $this->currentPaths($page, $section);
            DB::table('hero_image_derivatives')->where('page_section_id', $sectionId)->delete();
            if ($paths === []) {
                return ['section' => ['status' => 'source_unavailable']];
            }
            $results = [];
            foreach ($paths as $path) {
                $results[$path] = $this->refreshPath($pageId, $sectionId, $path);
            }

            return $results;
        });
    }

    /** @return array<string, string> */
    private function refreshPath(int $pageId, int $sectionId, string $path): array
    {
        $bytes = $this->source->read($pageId, $path);
        if ($bytes === null) {
            return ['source' => 'source_unavailable'];
        }
        $key = hash('sha256', $path);
        $digest = hash('sha256', $bytes);
        $statuses = [];
        foreach ([ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail, ImageDerivativeProfile::Hero] as $profile) {
            try {
                $result = $this->store->stageHeroImage($pageId, $path, $bytes, $profile);
            } catch (RuntimeException $exception) {
                report($exception);
                $result = ['status' => 'storage_failed'];
            }
            $metadata = $result['metadata'] ?? null;
            $status = $result['status'];
            if ($status === 'ready' && $metadata === null) {
                $status = 'storage_failed';
            }
            DB::table('hero_image_derivatives')->insert([
                'page_section_id' => $sectionId,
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
        $current = $this->source->read($pageId, $path);
        if ($current === null || ! hash_equals($digest, hash('sha256', $current))) {
            DB::table('hero_image_derivatives')->where('page_section_id', $sectionId)->where('source_key', $key)->delete();

            return ['source' => 'source_changed'];
        }

        return $statuses;
    }

    /** @return list<string> */
    private function currentPaths(Page $page, PageSection $section): array
    {
        if ($page->id !== $section->page_id || $page->content_mode !== PageContentMode::Builder
            || ! $section->is_enabled || $section->type !== SectionType::Hero) {
            return [];
        }

        return HeroImageReferences::paths($page->id, $section->template, $section->config);
    }
}
