<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Domain\Catalog\Queries\Storefront\StorefrontHomeQuery;
use App\Domain\PageBuilder\Queries\GetStorefrontHomepageQuery;
use App\Http\Controllers\Controller;
use App\Support\Media\Delivery\StorefrontBuilderImageProps;
use App\Support\Media\Delivery\StorefrontCollectionImageProps;
use App\Support\Media\Delivery\StorefrontCriticalImagePreload;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function index(
        StorefrontHomeQuery $homeQuery,
        GetStorefrontHomepageQuery $homepageQuery,
        StorefrontBuilderImageProps $builderImages,
        StorefrontCollectionImageProps $collectionImages,
    ): Response {
        $builderPage = $homepageQuery->get();
        if ($builderPage !== null) {
            $builderPage['sections'] = $collectionImages->sections($builderPage['sections']);
        }

        $candidates = $builderPage === null ? [] : $builderImages->resolve($builderPage['id'], $builderPage['sections']);

        return Inertia::render(
            'Frontend/Home',
            [
                'home' => $builderPage === null
                    ? $collectionImages->home($homeQuery->get()->toArray())
                    : null,
                'builderPage' => $builderPage,
                'builderImageCandidates' => $candidates,
            ],
        )->withViewData(['mwtCriticalImagePreload' => $builderPage === null ? null : StorefrontCriticalImagePreload::hero($builderPage['id'], $builderPage['sections'], $candidates)]);
    }
}
