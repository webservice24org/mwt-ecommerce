<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Actions;

use App\Domain\PageBuilder\Data\CreatePageSectionData;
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

final readonly class CreatePageSectionAction
{
    public function __construct(
        private SectionConfigurationValidator $validator,
        private PageSectionPositionService $positions,
        private PromotionalBannerDerivativeLifecycle $bannerDerivatives,
        private HeroImageDerivativeLifecycle $heroDerivatives,
        private SectionImageDerivativeLifecycle $sectionDerivatives,
    ) {}

    public function execute(
        Page $page,
        CreatePageSectionData $data,
    ): PageSection {
        return DB::transaction(
            function () use (
                $page,
                $data,
            ): PageSection {
                $lockedPage = Page::query()
                    ->whereKey($page->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $config = $this->validator->validate(
                    type: $data->type,
                    template: $data->template,
                    config: $data->config,
                );

                $position = $this->positions
                    ->nextPosition(
                        $lockedPage,
                    );

                $created = PageSection::query()->create([
                    'page_id' => $lockedPage->id,
                    'type' => $data->type,
                    'template' => $data->template,
                    'config' => $config,
                    'layout' => $data->layout->toArray(),
                    'position' => $position,
                    'is_enabled' => $data->isEnabled,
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
