<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Actions;

use App\Domain\PageBuilder\Data\UpdatePageSectionData;
use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionConfigurationValidator;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionImageReferences;
use App\Models\Page;
use App\Models\PageSection;
use Illuminate\Support\Facades\DB;

final readonly class UpdatePageSectionAction
{
    public function __construct(
        private SectionConfigurationValidator $validator,
        private PromotionalBannerDerivativeLifecycle $bannerDerivatives,
        private HeroImageDerivativeLifecycle $heroDerivatives,
        private SectionImageDerivativeLifecycle $sectionDerivatives,
    ) {}

    public function execute(
        PageSection $section,
        UpdatePageSectionData $data,
    ): PageSection {
        return DB::transaction(
            function () use (
                $section,
                $data,
            ): PageSection {
                $lockedPage = Page::query()
                    ->whereKey($section->page_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedSection =
                    PageSection::query()
                        ->whereKey(
                            $section->id,
                        )
                        ->lockForUpdate()
                        ->firstOrFail();

                $config = $this->validator->validate(
                    type: $data->type,
                    template: $data->template,
                    config: $data->config,
                );

                $wasBanner = $lockedSection->type === SectionType::PromotionalBanner;
                $wasHero = $lockedSection->type === SectionType::Hero;
                $wasSectionImage = SectionImageReferences::supports($lockedSection->type);

                $lockedSection->update([
                    'type' => $data->type,
                    'template' => $data->template,
                    'config' => $config,
                    'layout' => $data->layout->toArray(),
                    'is_enabled' => $data->isEnabled,
                ]);

                if ($wasBanner || $data->type === SectionType::PromotionalBanner) {
                    $this->bannerDerivatives->afterChange($lockedPage, $lockedSection);
                }

                if ($wasHero || $data->type === SectionType::Hero) {
                    $this->heroDerivatives->afterChange($lockedPage, $lockedSection);
                }

                if ($wasSectionImage || SectionImageReferences::supports($data->type)) {
                    $this->sectionDerivatives->afterChange($lockedPage, $lockedSection);
                }

                return $lockedSection->refresh();
            },
        );
    }
}
