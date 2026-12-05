<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Domain\Auth\Admin\Enums\AdminRole;
use App\Models\Admin;
use App\Models\Category;
use App\Models\HeaderSetting;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StorefrontSharedPropScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_does_not_resolve_storefront_props_or_create_header(): void
    {
        $this->get(route('admin.login'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->component('Admin/Auth/Login')
                ->where('storefrontHeader', null)
                ->where('storefrontCategoryMenu', null)
                ->where('storefrontCart', null)
                ->where('storefrontWishlist', null),
        );

        $this->assertDatabaseCount('header_settings', 0);
    }

    public function test_authenticated_admin_pages_keep_editor_data_but_not_storefront_state(): void
    {
        $admin = Admin::factory()->create(['role' => AdminRole::Admin, 'is_active' => true]);

        HeaderSetting::singleton();

        $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->where('storefrontHeader', null)
                ->where('storefrontCategoryMenu', null)
                ->where('storefrontCart', null)
                ->where('storefrontWishlist', null),
        );

        $this->actingAs($admin, 'admin')->get(route('admin.website-settings.header-builder.edit'))
            ->assertOk()->assertInertia(
                fn (Assert $page) => $page
                    ->where('header.template', 'mega_menu')
                    ->has('header.config')
                    ->where('storefrontHeader', null),
            );
    }

    public function test_admin_visit_does_not_discard_guest_cart_or_wishlist(): void
    {
        $product = Product::factory()->published()->create(['price' => 5000]);

        $this->postJson(route('cart.items.store'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertOk()->assertJsonPath('grand_total', 10000);

        $this->postJson(route('wishlist.toggle', $product))->assertOk();

        $this->get(route('admin.login'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->where('storefrontCart', null)
                ->where('storefrontWishlist', null),
        );

        $this->get(route('cart.show'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->where('storefrontCart.item_count', 2)
                ->where('storefrontCart.items.0.product_id', $product->id)
                ->where('storefrontCart.grand_total', 10000)
                ->where('storefrontWishlist.product_ids', [$product->id])
                ->where('storefrontWishlist.count', 1),
        );
    }

    public function test_public_navigation_receives_current_header_and_category_data(): void
    {
        $header = HeaderSetting::singleton();
        $category = Category::factory()->create([
            'name' => 'Original category',
            'parent_id' => null,
            'is_active' => true,
        ]);

        $this->get(route('home'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->where('storefrontHeader.is_enabled', true)
                ->where('storefrontCategoryMenu.0.name', 'Original category'),
        );

        $header->update(['is_enabled' => false]);
        $category->update(['name' => 'Updated category']);

        $this->get(route('products.index'))->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->where('storefrontHeader.is_enabled', false)
                ->where('storefrontCategoryMenu.0.name', 'Updated category')
                ->has('storefrontCart.items')
                ->has('storefrontWishlist.product_ids'),
        );
    }
}
