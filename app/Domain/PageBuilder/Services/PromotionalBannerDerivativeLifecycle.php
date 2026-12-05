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

final readonly class PromotionalBannerDerivativeLifecycle
{
    public function __construct(
        private PromotionalBannerDerivativeSource $source,
        private PrivateImageDerivativeStore $store,
    ) {}

    /** Call after saving the section while holding the page and section locks. */
    public function afterChange(Page $page, PageSection $section): void
    {
        $path = $this->currentPath($page, $section);
        $query = DB::table('promotional_banner_derivatives')->where('page_section_id', $section->id);
        if ($path !== null) {
            $query->where('source_path', '!=', $path);
        }
        $query->delete();
        if ($path !== null && config('image-derivatives.banner_upload_enabled') === true) {
            $pageId = $page->id;
            $sectionId = $section->id;
            DB::afterCommit(function () use ($pageId, $sectionId): void {
                try {
                    if (ImageDerivativeQueue::enabled()) {
                        ImageDerivativeQueue::enqueue(new ImageDerivativeWork('banner', $sectionId, $pageId));
                    } else {
                        $this->refresh($pageId, $sectionId);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }
    }

    /** Called inside the locked page update transaction when leaving builder mode. */
    public function revokeForPage(int $pageId): void
    {
        DB::table('promotional_banner_derivatives')->whereIn('page_section_id', static function (Builder $query) use ($pageId): void {
            $query->select('id')->from('page_sections')->where('page_id', $pageId);
        })->delete();
    }

    /** @return array<string, string> */
    public function refresh(int $pageId, int $sectionId): array
    {
        return DB::transaction(function () use ($pageId, $sectionId): array {
            // Same page-first lock ordering as the existing section actions.
            $page = Page::query()->whereKey($pageId)->lockForUpdate()->first();
            if ($page === null) {
                return ['source' => 'owner_unavailable'];
            }
            $section = PageSection::query()->whereKey($sectionId)->where('page_id', $pageId)->lockForUpdate()->first();
            if ($section === null) {
                return ['source' => 'owner_unavailable'];
            }
            $path = $this->currentPath($page, $section);
            $this->revoke($sectionId);
            if ($path === null || ($bytes = $this->source->read($pageId, $path)) === null) {
                return ['source' => 'source_unavailable'];
            }
            $digest = hash('sha256', $bytes);
            $statuses = [];
            foreach ([ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail, ImageDerivativeProfile::Hero] as $profile) {
                try {
                    $result = $this->store->stagePromotionalBanner($pageId, $path, $bytes, $profile);
                } catch (RuntimeException $exception) {
                    report($exception);
                    $result = ['status' => 'storage_failed'];
                }
                $metadata = $result['metadata'] ?? null;
                $status = $result['status'];
                if ($status === 'ready' && $metadata === null) {
                    $status = 'storage_failed';
                }
                DB::table('promotional_banner_derivatives')->insert([
                    'page_section_id' => $sectionId,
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
                $this->revoke($sectionId);

                return ['source' => 'source_changed'];
            }

            return $statuses;
        });
    }

    private function revoke(int $sectionId): void
    {
        DB::table('promotional_banner_derivatives')->where('page_section_id', $sectionId)->delete();
    }

    private function currentPath(Page $page, PageSection $section): ?string
    {
        // Publication is intentionally not a staging gate: drafts stay private.
        if ($page->id !== $section->page_id || $page->content_mode !== PageContentMode::Builder
            || ! $section->is_enabled || $section->type !== SectionType::PromotionalBanner
            || ! in_array($section->template, ['image_banner', 'split_banner'], true)) {
            return null;
        }

        return PromotionalBannerDerivativeSource::path($page->id, $section->config['image'] ?? null);
    }
}
