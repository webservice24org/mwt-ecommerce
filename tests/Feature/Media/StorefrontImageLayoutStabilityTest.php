<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Services\ClassicPageContentService;
use App\Models\Category;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontImageLayoutStabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_classic_geometry_is_independent_of_delivery_and_preserves_saved_content(): void
    {
        Storage::fake('public');
        config(['tiptap-editor.image_upload.disk' => 'public']);
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $path = 'page-builder/pages/'.$page->id.'/classic-media/classic-page-'.Str::uuid()->toString().'.png';
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);
        self::assertTrue(Storage::disk('public')->put($path, $bytes));
        $info = getimagesizefromstring($bytes);
        self::assertIsArray($info);
        $html = '<figure data-mw-image="true" data-mw-path="'.$path.'"><img src="/storage/'.$path.'" alt="Owned" loading="lazy"><figcaption>Caption</figcaption></figure>';
        $page->update(['content' => $html]);
        $clean = app(ClassicPageContentService::class)->sanitize($html);
        foreach ([false, true] as $enabled) {
            config(['image-derivatives.storefront_delivery_enabled' => $enabled]);
            $this->get(route('frontend.pages.show', $page->slug))->assertOk()->assertInertia(fn (Assert $response) => $response
                ->component('Frontend/Pages/ClassicShow')->where('page.content', $clean)
                ->where('editorImageDimensions', ['/storage/'.$path => ['width' => $info[0], 'height' => $info[1]]])
                ->where('editorImageCandidates', []));
        }
        self::assertSame($html, $page->refresh()->content);
        self::assertSame($bytes, Storage::disk('public')->get($path));
        Storage::disk('public')->delete($path);
        $this->get(route('frontend.pages.show', $page->slug))->assertOk()->assertInertia(fn (Assert $response) => $response->where('editorImageDimensions', []));
        $page->update(['content_mode' => PageContentMode::Builder]);
        $this->get(route('frontend.pages.show', $page->slug))->assertOk()->assertInertia(fn (Assert $response) => $response->component('Frontend/Pages/Show')->where('editorImageDimensions', []));
    }

    public function test_category_geometry_uses_current_original_even_when_delivery_is_off(): void
    {
        Storage::fake('public');
        config(['image-derivatives.storefront_delivery_enabled' => false]);
        $path = 'catalog/categories/layout.png';
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);
        self::assertTrue(Storage::disk('public')->put($path, $bytes));
        $category = Category::factory()->create(['image_path' => $path, 'is_active' => true]);
        $info = getimagesizefromstring($bytes);
        self::assertIsArray($info);
        $this->get('/category/'.$category->slug)->assertOk()->assertInertia(fn (Assert $response) => $response
            ->where('categoryImageDimensions.width', $info[0])->where('categoryImageDimensions.height', $info[1])->missing('category.candidates'));
        Storage::disk('public')->delete($path);
        $this->get('/category/'.$category->slug)->assertOk()->assertInertia(fn (Assert $response) => $response->where('categoryImageDimensions', null));
    }
}
