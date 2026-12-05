<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Queries\StorefrontPageQuery;
use App\Domain\Seo\Services\CanonicalUrlResolver;
use App\Domain\Seo\Services\SeoSettingsService;
use App\Domain\Seo\Services\StorefrontSeoResolver;
use App\Domain\Seo\StructuredData\Data\BreadcrumbStructuredDataItemData;
use App\Domain\Seo\StructuredData\Services\BreadcrumbStructuredDataResolver;
use App\Http\Controllers\Controller;
use App\Support\Media\Delivery\StorefrontBuilderImageProps;
use App\Support\Media\Delivery\StorefrontCollectionImageProps;
use App\Support\Media\Delivery\StorefrontCriticalImagePreload;
use App\Support\Media\Delivery\StorefrontEditorImageProps;
use App\Support\Media\Delivery\StorefrontImageLayoutProps;
use App\Support\Media\Derivatives\EditorImageOwner;
use Inertia\Inertia;
use Inertia\Response;

final class PageController extends Controller
{
    public function __invoke(
        string $slug,
        StorefrontPageQuery $query,
        StorefrontSeoResolver $seo,
        SeoSettingsService $seoSettings,
        CanonicalUrlResolver $canonical,
        BreadcrumbStructuredDataResolver $breadcrumbs,
        StorefrontBuilderImageProps $builderImages,
        StorefrontCollectionImageProps $collectionImages,
        StorefrontEditorImageProps $editorImages,
        StorefrontImageLayoutProps $imageLayout,
    ): Response {
        $pageModel =
            $query
                ->findModelBySlugOrFail(
                    $slug,
                );

        $page =
            $query->data(
                $pageModel,
            );

        $settings =
            $seoSettings->get();

        $resolvedSeo =
            $seo->resolve(
                entity: $pageModel,

                settings: $settings,
            );

        $resolvedSeo =
            $resolvedSeo
                ->withCanonicalUrl(
                    $canonical->resolve(
                        canonicalOverride: $resolvedSeo
                            ->canonicalOverride,

                        path: "/pages/{$pageModel->slug}",

                        canonicalHost: $settings
                            ->canonicalHost,
                    ),
                );

        $breadcrumbStructuredData =
            $pageModel->show_breadcrumbs
                ? $breadcrumbs->resolve(
                    settings: $settings,

                    items: [
                        new BreadcrumbStructuredDataItemData(
                            name: 'Home',

                            path: '/',
                        ),

                        new BreadcrumbStructuredDataItemData(
                            name: $pageModel
                                ->title,
                        ),
                    ],
                )
                : null;

        $pageData = $page->toArray();
        $pageData['sections'] = $collectionImages->sections($pageData['sections']);

        $candidates = $builderImages->resolve($page->id, $pageData['sections']);

        return Inertia::render(
            $page->contentMode === PageContentMode::Classic
                ? 'Frontend/Pages/ClassicShow'
                : 'Frontend/Pages/Show',
            [
                'page' => $pageData,
                'builderImageCandidates' => $candidates,
                'editorImageCandidates' => $page->contentMode === PageContentMode::Classic
                    ? $editorImages->resolve(EditorImageOwner::ClassicPage, $page->id, $page->content)
                    : [],

                'editorImageDimensions' => $page->contentMode === PageContentMode::Classic
                    ? $imageLayout->classic($page->id, $page->content)
                    : [],

                'seo' => $resolvedSeo
                    ->toArray(),

                'breadcrumbStructuredData' => $breadcrumbStructuredData
                    ?->toArray(),
            ],
        )->withViewData(['mwtCriticalImagePreload' => $page->contentMode === PageContentMode::Builder ? StorefrontCriticalImagePreload::hero($page->id, $pageData['sections'], $candidates) : null]);
    }
}
