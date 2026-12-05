<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Actions;

use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\PageSectionPositionService;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionConfigurationValidator;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionImageReferences;
use App\Models\Page;
use App\Models\PageSection;
use Illuminate\Support\Facades\DB;

final readonly class DuplicatePageSectionAction
{
    public function __construct(
        private SectionConfigurationValidator $validator,
        private PromotionalBannerDerivativeLifecycle $bannerDerivatives,
        private HeroImageDerivativeLifecycle $heroDerivatives,
        private SectionImageDerivativeLifecycle $sectionDerivatives,
    ) {}

    public function execute(
        Page $page,
        PageSection $section,
    ): PageSection {
        return DB::transaction(
            function () use ($page, $section): PageSection {
                $lockedPage = Page::query()
                    ->whereKey($page->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedSection = PageSection::query()
                    ->whereKey($section->id)
                    ->where('page_id', $lockedPage->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $followingSections = PageSection::query()
                    ->where('page_id', $lockedPage->id)
                    ->where(
                        'position',
                        '>',
                        $lockedSection->position,
                    )
                    ->orderByDesc('position')
                    ->lockForUpdate()
                    ->get([
                        'id',
                        'position',
                    ]);

                foreach ($followingSections as $followingSection) {
                    PageSection::query()
                        ->whereKey($followingSection->id)
                        ->update([
                            'position' => (
                                (int) $followingSection->position
                            ) + PageSectionPositionService::STEP,
                        ]);
                }

                $config = $this->validator->validate(
                    type: $lockedSection->type,
                    template: $lockedSection->template,
                    config: $lockedSection->config,
                );

                $created = PageSection::query()->create([
                    'page_id' => $lockedPage->id,
                    'type' => $lockedSection->type,
                    'template' => $lockedSection->template,
                    'config' => $config,
                    'position' => (
                        (int) $lockedSection->position
                    ) + PageSectionPositionService::STEP,
                    'is_enabled' => $lockedSection->is_enabled,
                ]);

                if ($created->type === SectionType::PromotionalBanner) {
                    $this->bannerDerivatives->afterChange($lockedPage, $created);
                }

                if ($created->type === SectionType::Hero) {
                    $this->heroDerivatives->afterChange($lockedPage, $created);
                }

                if (SectionImageReferences::supports($created->type)) {
                    $this->sectionDerivatives->afterChange($lockedPage, $created);
                }

                return $created;
            },
        );
    }
}
