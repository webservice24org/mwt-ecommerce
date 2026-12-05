<?php

declare(strict_types=1);

namespace App\Domain\Reviews\Queries;

use App\Domain\Reviews\Data\StorefrontProductReviewAggregateData;
use App\Domain\Reviews\Enums\ProductReviewStatus;
use App\Models\Product;
use App\Models\ProductReview;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @phpstan-type PublicReviewPage array{
 *     summary: array{
 *         average_rating: float,
 *         review_count: int,
 *         distribution: array<int, array{
 *             rating: int,
 *             count: int,
 *             percentage: float
 *         }>
 *     },
 *     reviews: array{
 *         data: list<array{
 *             id: int,
 *             rating: int,
 *             title: string|null,
 *             body: string,
 *             is_verified_purchase: bool,
 *             author_name: string,
 *             created_at: string|null
 *         }>,
 *         current_page: int,
 *         last_page: int,
 *         per_page: int,
 *         total: int
 *     }
 * }
 */
final readonly class StorefrontProductReviewsQuery
{
    public const STOREFRONT_PAGE_SIZE = 3;

    /**
     * @return PublicReviewPage
     */
    public function get(
        Product $product,
        int $perPage = 10,
        ?int $page = null,
    ): array {
        return $this->getWithAggregate($product, $perPage, $page)['page'];
    }

    /**
     * Return the public payload and a separate server-only SEO aggregate.
     * Both use the same approved-only database snapshot of the summary.
     *
     * @return array{page: PublicReviewPage, aggregate: StorefrontProductReviewAggregateData|null}
     */
    public function getWithAggregate(
        Product $product,
        int $perPage = 10,
        ?int $page = null,
    ): array {
        /*
         * ==================================================
         * APPROVED-ONLY PUBLIC BOUNDARY
         * ==================================================
         */
        $approvedQuery =
            ProductReview::query()
                ->where(
                    'product_id',
                    $product->id,
                )
                ->where(
                    'status',
                    ProductReviewStatus::Approved
                        ->value,
                );

        /*
         * One approved-only aggregate supplies the complete summary.
         * Keep the database AVG semantics and the existing PHP rounding.
         */
        $row = (clone $approvedQuery)
            ->selectRaw(
                'COUNT(*) AS review_count, AVG(rating) AS average_rating, '
                .'COUNT(CASE WHEN rating = 5 THEN 1 END) AS rating_5, '
                .'COUNT(CASE WHEN rating = 4 THEN 1 END) AS rating_4, '
                .'COUNT(CASE WHEN rating = 3 THEN 1 END) AS rating_3, '
                .'COUNT(CASE WHEN rating = 2 THEN 1 END) AS rating_2, '
                .'COUNT(CASE WHEN rating = 1 THEN 1 END) AS rating_1',
            )
            ->toBase()
            ->first();

        $values = $row === null ? [] : get_object_vars($row);

        $reviewCount = (int) ($values['review_count'] ?? 0);
        $rawAverageRating = $values['average_rating'] ?? null;
        $averageRating = (float) ($rawAverageRating ?? 0);

        $distribution = [];

        for (
            $rating = 5;
            $rating >= 1;
            $rating--
        ) {
            $count = (int) ($values['rating_'.$rating] ?? 0);

            $distribution[] = [
                'rating' => $rating,

                'count' => $count,

                'percentage' => $reviewCount > 0
                    ? round(
                        (
                            $count /
                            $reviewCount
                        ) * 100,
                        1,
                    )
                    : 0.0,
            ];
        }

        /*
         * ==================================================
         * PAGINATED APPROVED REVIEWS
         * ==================================================
         *
         * Separate page name prevents collisions with
         * other paginated data on the product page.
         */
        $paginator =
            (clone $approvedQuery)
                ->with([
                    'user:id,name',
                ])
                ->latest(
                    'created_at',
                )
                ->latest(
                    'id',
                )
                ->paginate(
                    perPage: $perPage,

                    pageName: 'reviews_page',

                    page: $page,

                    total: $reviewCount,
                );

        return [
            'page' => [
                'summary' => [
                    'average_rating' => round(
                        $averageRating,
                        1,
                    ),

                    'review_count' => $reviewCount,

                    'distribution' => $distribution,
                ],

                'reviews' => $this->reviews(
                    $paginator,
                ),
            ],
            'aggregate' => StorefrontProductReviewAggregateData::fromAggregateValues(
                reviewCount: $reviewCount,
                averageRating: $rawAverageRating,
            ),
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, ProductReview>  $paginator
     * @return array{
     *     data: list<array{
     *         id: int,
     *         rating: int,
     *         title: string|null,
     *         body: string,
     *         is_verified_purchase: bool,
     *         author_name: string,
     *         created_at: string|null
     *     }>,
     *     current_page: int,
     *     last_page: int,
     *     per_page: int,
     *     total: int
     * }
     */
    private function reviews(
        LengthAwarePaginator $paginator,
    ): array {
        $data =
            $paginator
                ->getCollection()
                ->map(
                    static function (ProductReview $review): array {
                        return [
                            'id' => $review->id,

                            'rating' => $review->rating,

                            'title' => $review->title,

                            'body' => $review->body,

                            'is_verified_purchase' => $review
                                ->is_verified_purchase,

                            /*
                             * Never expose customer email
                             * or other private profile data.
                             */
                            'author_name' => $review
                                ->user
                                ->name,

                            'created_at' => $review
                                ->created_at
                                ?->toISOString(),
                        ];
                    },
                )
                ->values()
                ->all();

        return [
            'data' => $data,

            'current_page' => $paginator
                ->currentPage(),

            'last_page' => $paginator
                ->lastPage(),

            'per_page' => $paginator
                ->perPage(),

            'total' => $paginator
                ->total(),
        ];
    }
}
