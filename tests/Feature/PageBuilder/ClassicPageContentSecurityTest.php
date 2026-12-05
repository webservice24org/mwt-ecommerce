<?php

declare(strict_types=1);

namespace Tests\Feature\PageBuilder;

use App\Domain\PageBuilder\Actions\CreatePageAction;
use App\Domain\PageBuilder\Actions\UpdatePageAction;
use App\Domain\PageBuilder\Data\CreatePageData;
use App\Domain\PageBuilder\Data\PageDataFactory;
use App\Domain\PageBuilder\Data\UpdatePageData;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\PageLayout;
use App\Domain\PageBuilder\Enums\PageStatus;
use App\Domain\PageBuilder\Enums\PageType;
use App\Domain\PageBuilder\Queries\StorefrontPageQuery;
use App\Domain\PageBuilder\Services\ClassicPageContentService;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ClassicPageContentSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const SAFE = '<p>বাংলা <strong>Classic page</strong></p>';

    private const UNSAFE = '<p onclick="alert(1)">Classic page</p><script>alert(2)</script><a href="javascript:alert(3)">Link</a>';

    public function test_null_and_blank_content_are_normalized(): void
    {
        $service = app(ClassicPageContentService::class);
        $this->assertNull($service->sanitize(null));
        $this->assertNull($service->sanitize(" \n\t"));
    }

    public function test_safe_rich_text_and_bengali_content_are_preserved(): void
    {
        $clean = app(ClassicPageContentService::class)->sanitize(self::SAFE);
        $this->assertNotNull($clean);
        $this->assertSame(self::SAFE, html_entity_decode($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function test_service_removes_active_html(): void
    {
        $this->assertSafe(app(ClassicPageContentService::class)->sanitize(self::UNSAFE));
    }

    public function test_create_sanitizes_before_persistence(): void
    {
        $page = app(CreatePageAction::class)->execute(new CreatePageData(
            type: PageType::Standard,
            layout: PageLayout::FullWidth,
            showBreadcrumbs: true,
            title: 'Classic security',
            slug: 'classic-security',
            status: PageStatus::Draft,
            contentMode: PageContentMode::Classic,
            content: self::UNSAFE,
            metaTitle: null,
            metaDescription: null,
            publishedAt: null,
        ));

        $this->assertSafe($page->refresh()->content);
    }

    public function test_update_sanitizes_before_persistence(): void
    {
        $page = Page::factory()->create(['content_mode' => PageContentMode::Classic])->refresh();
        $page = app(UpdatePageAction::class)->execute($page, $this->updateData($page, PageContentMode::Classic, self::UNSAFE));
        $this->assertSafe($page->refresh()->content);
    }

    public function test_builder_mode_dormant_content_is_sanitized_without_changing_mode(): void
    {
        $page = Page::factory()->create(['content_mode' => PageContentMode::Builder])->refresh();
        $page = app(UpdatePageAction::class)->execute($page, $this->updateData($page, PageContentMode::Builder, self::UNSAFE));
        $this->assertSame(PageContentMode::Builder, $page->content_mode);
        $this->assertSafe($page->content);
    }

    public function test_public_legacy_html_is_sanitized_without_mutating_database(): void
    {
        $page = $this->legacyPage();
        $dto = app(StorefrontPageQuery::class)->findBySlugOrFail($page->slug);
        $this->assertSafe($dto->content);
        $this->assertSame(self::UNSAFE, $page->refresh()->content);
    }

    public function test_admin_legacy_html_is_sanitized_without_mutating_database(): void
    {
        $page = $this->legacyPage()->refresh()->load(['sections', 'seoMeta']);
        $dto = app(PageDataFactory::class)->fromModel($page);
        $this->assertSafe($dto->content);
        $this->assertSame(self::UNSAFE, $page->refresh()->content);
    }

    public function test_repeated_sanitization_preserves_safe_markup(): void
    {
        $service = app(ClassicPageContentService::class);
        $clean = $service->sanitize(self::UNSAFE);
        $this->assertSafe($clean);
        $this->assertSame($clean, $service->sanitize($clean));
    }

    private function legacyPage(): Page
    {
        return Page::factory()->create([
            'type' => PageType::Standard,
            'status' => PageStatus::Published,
            'published_at' => now()->subDay(),
            'content_mode' => PageContentMode::Classic,
            'content' => self::UNSAFE,
        ]);
    }

    private function updateData(Page $page, PageContentMode $mode, string $html): UpdatePageData
    {
        return new UpdatePageData(
            type: PageType::Standard,
            layout: null,
            showBreadcrumbs: $page->show_breadcrumbs,
            title: $page->title,
            slug: $page->slug,
            status: PageStatus::Draft,
            contentMode: $mode,
            content: $html,
            metaTitle: null,
            metaDescription: null,
            publishedAt: null,
        );
    }

    private function assertSafe(?string $html): void
    {
        $this->assertNotNull($html);
        $this->assertStringContainsString('Classic page', $html);
        $this->assertStringNotContainsString('<script', strtolower($html));
        $this->assertStringNotContainsString('onclick=', strtolower($html));
        $this->assertStringNotContainsString('javascript:', strtolower($html));
    }
}
