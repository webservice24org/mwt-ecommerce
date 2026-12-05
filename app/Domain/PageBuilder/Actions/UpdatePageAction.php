<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Actions;

use App\Domain\PageBuilder\Data\UpdatePageData;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Services\ClassicPageContentService;
use App\Domain\PageBuilder\Services\ClassicPageMediaService;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\PageIntegrityService;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Domain\Seo\Data\EntitySeoData;
use App\Domain\Seo\Repositories\EntitySeoRepository;
use App\Models\Page;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Slugs\UniqueSlugGenerator;
use Illuminate\Support\Facades\DB;

final readonly class UpdatePageAction
{
    public function __construct(
        private UniqueSlugGenerator $slugGenerator,
        private PageIntegrityService $integrity,
        private EntitySeoRepository $seoRepository,
        private ClassicPageContentService $classicContent,
        private ClassicPageMediaService $classicMedia,
        private PromotionalBannerDerivativeLifecycle $bannerDerivatives,
        private HeroImageDerivativeLifecycle $heroDerivatives,
        private SectionImageDerivativeLifecycle $sectionDerivatives,
    ) {}

    public function execute(
        Page $page,
        UpdatePageData $data,
        ?EntitySeoData $seo = null,
    ): Page {
        return DB::transaction(
            function () use ($page, $data, $seo): Page {
                $lockedPage =
                    Page::query()
                        ->whereKey(
                            $page->id,
                        )
                        ->lockForUpdate()
                        ->firstOrFail();

                $this
                    ->integrity
                    ->assertTypeIsAvailable(
                        type: $data->type,

                        ignorePageId: $lockedPage->id,
                    );

                $slug =
                    $this
                        ->slugGenerator
                        ->generate(
                            table: 'pages',

                            column: 'slug',

                            value: $data->slug ??
                            $data->title,

                            ignoreId: $lockedPage->id,
                        );

                $attributes = [
                    'type' => $data->type,

                    'show_breadcrumbs' => $data->showBreadcrumbs,

                    'title' => $data->title,

                    'slug' => $slug,

                    'status' => $data->status,

                    'content_mode' => $data->contentMode,

                    'content' => $this->classicMedia->persist(
                        $this->classicContent->sanitize($data->content),
                        $lockedPage->id,
                        $lockedPage->content,
                    ),

                    'meta_title' => $data->metaTitle,

                    'meta_description' => $data->metaDescription,

                    'published_at' => $data->publishedAt,
                ];

                if (
                    $data->layout !== null
                ) {
                    $attributes[
                        'layout'
                    ] =
                        $data->layout;
                }

                $wasBuilder = $lockedPage->content_mode === PageContentMode::Builder;

                $lockedPage->update(
                    $attributes,
                );

                if ($wasBuilder && $data->contentMode !== PageContentMode::Builder) {
                    $this->bannerDerivatives->revokeForPage($lockedPage->id);
                    $this->heroDerivatives->revokeForPage($lockedPage->id);
                    $this->sectionDerivatives->revokeForPage($lockedPage->id);
                }

                if (
                    $seo !== null
                ) {
                    $this
                        ->seoRepository
                        ->save(
                            $lockedPage,
                            $seo,
                        );
                }

                app(EditorImageDerivativeLifecycle::class)->afterPageChange($lockedPage);

                return $lockedPage
                    ->refresh()
                    ->load([
                        'seoMeta',
                    ]);
            },
        );
    }
}
