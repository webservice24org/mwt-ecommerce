<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Actions;

use App\Domain\PageBuilder\Data\CreatePageData;
use App\Domain\PageBuilder\Services\ClassicPageContentService;
use App\Domain\PageBuilder\Services\ClassicPageMediaService;
use App\Domain\PageBuilder\Services\PageIntegrityService;
use App\Domain\Seo\Data\EntitySeoData;
use App\Domain\Seo\Repositories\EntitySeoRepository;
use App\Models\Page;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Slugs\UniqueSlugGenerator;
use Illuminate\Support\Facades\DB;

final readonly class CreatePageAction
{
    public function __construct(
        private UniqueSlugGenerator $slugGenerator,
        private PageIntegrityService $integrity,
        private EntitySeoRepository $seoRepository,
        private ClassicPageContentService $classicContent,
        private ClassicPageMediaService $classicMedia,
    ) {}

    public function execute(
        CreatePageData $data,
        ?EntitySeoData $seo = null,
    ): Page {
        return DB::transaction(
            function () use ($data, $seo): Page {
                $this
                    ->integrity
                    ->assertTypeIsAvailable(
                        $data->type,
                    );

                $slug =
                    $this
                        ->slugGenerator
                        ->generate(
                            table: 'pages',

                            column: 'slug',

                            value: $data->slug ??
                            $data->title,
                        );

                $content = $this->classicContent->sanitize($data->content);
                $inspect = $this->classicMedia->needsInspection($content);

                $page =
                    Page::query()
                        ->create([
                            'type' => $data->type,

                            'layout' => $data->layout,

                            'show_breadcrumbs' => $data->showBreadcrumbs,

                            'title' => $data->title,

                            'slug' => $slug,

                            'status' => $data->status,

                            'content_mode' => $data->contentMode,

                            'content' => $inspect ? null : $content,

                            'meta_title' => $data->metaTitle,

                            'meta_description' => $data->metaDescription,

                            'published_at' => $data->publishedAt,
                        ]);

                if ($inspect) {
                    $page->update([
                        'content' => $this->classicMedia->persist($content, $page->id),
                    ]);
                }

                if (
                    $seo !== null
                ) {
                    $this
                        ->seoRepository
                        ->save(
                            $page,
                            $seo,
                        );
                }

                app(EditorImageDerivativeLifecycle::class)->afterPageChange($page);

                return $page
                    ->refresh()
                    ->load([
                        'seoMeta',
                    ]);
            },
        );
    }
}
