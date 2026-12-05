<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Services\ProductShortDescriptionContent;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontCardExcerptPayloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_null_and_short_text_are_preserved(): void
    {
        $this->assertNull(ProductShortDescriptionContent::cardExcerpt(null));
        $this->assertNull(ProductShortDescriptionContent::cardExcerpt('  '));
        $this->assertSame('Legacy & plain', ProductShortDescriptionContent::cardExcerpt('Legacy & plain'));
        $this->assertSame(str_repeat('a', 240), ProductShortDescriptionContent::cardExcerpt(str_repeat('a', 240)));
    }

    public function test_long_text_is_truncated_without_changing_plain_text_contract(): void
    {
        $text = str_repeat('a', 241);

        $this->assertSame(str_repeat('a', 239).'…', ProductShortDescriptionContent::cardExcerpt($text));
        $this->assertSame($text, ProductShortDescriptionContent::plainText($text));
    }

    public function test_combining_characters_are_not_split(): void
    {
        $cluster = "a\u{0301}";
        $text = str_repeat($cluster, 241);

        $this->assertSame(str_repeat($cluster, 239).'…', ProductShortDescriptionContent::cardExcerpt($text));
    }

    public function test_card_excerpt_preserves_existing_html_sanitization(): void
    {
        $html = '<p><strong>Short &amp; safe</strong></p><script>bad()</script><img src="x">';

        $this->assertSame('Short & safe', ProductShortDescriptionContent::cardExcerpt($html));
        $this->assertNull(ProductShortDescriptionContent::cardExcerpt('<p><br></p>'));
    }

    public function test_shop_card_is_bounded_but_product_detail_and_storage_are_unchanged(): void
    {
        $full = str_repeat('a', 1000);
        $product = Product::factory()->create([
            'slug' => 'card-excerpt-payload-product',
            'type' => ProductType::Simple,
            'price' => 15000,
            'status' => ProductStatus::Published,
            'published_at' => now()->subMinute(),
            'short_description' => $full,
        ]);

        $this->get('/products')->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('Frontend/Products/Index')
                ->where('products.data.0.id', $product->id)
                ->where('products.data.0.short_description', str_repeat('a', 239).'…')
                ->where('products.data.0.pricing.min_price', 15000),
        );

        $this->get('/products/'.$product->slug)->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('Frontend/Products/Show')
                ->where('product.short_description', $full)
                ->where('shortDescriptionHtml', null),
        );

        $this->assertSame($full, $product->refresh()->short_description);
    }
}
