<?php

declare(strict_types=1);

namespace Tests\Feature\WebsiteSettings;

use App\Domain\Auth\Admin\Enums\AdminRole;
use App\Domain\WebsiteSettings\AdminBrandingSchema;
use App\Domain\WebsiteSettings\BrandingImageDerivativeLifecycle;
use App\Domain\WebsiteSettings\BrandingImageSlot;
use App\Models\Admin;
use App\Models\FooterSetting;
use App\Models\HeaderSetting;
use App\Models\InvoiceSetting;
use App\Models\ThemeSetting;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class BrandingImageDerivativeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a4b-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config(['image-derivatives.branding_upload_enabled' => false]);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function lifecycle(): BrandingImageDerivativeLifecycle
    {
        return app(BrandingImageDerivativeLifecycle::class);
    }

    private function original(BrandingImageSlot $slot, string $name = 'a', string $fixture = 'alpha.png'): string
    {
        $path = $slot->directory().'/'.str_repeat($name, 40).'.png';
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/'.$fixture);
        self::assertIsString($bytes);
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    private function saveHeader(string $url, bool $enabled = true, string $mode = 'logo'): void
    {
        $header = HeaderSetting::singleton();
        $config = $header->config;
        $config['brand']['logo_url'] = $url;
        $config['brand']['display_mode'] = $mode;
        $header->update(['config' => $config, 'is_enabled' => $enabled]);
    }

    public function test_saved_slots_generate_independent_private_derivatives(): void
    {
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
        $header = $this->original(BrandingImageSlot::Header);
        $footer = $this->original(BrandingImageSlot::Footer);
        $login = $this->original(BrandingImageSlot::Login);
        $sidebar = $this->original(BrandingImageSlot::Sidebar);
        $background = $this->original(BrandingImageSlot::Background);
        $invoice = $this->original(BrandingImageSlot::Invoice);
        $this->saveHeader('/storage/'.$header);
        $setting = FooterSetting::singleton();
        $config = $setting->getAttribute('config');
        $config['brand']['logo_url'] = '/storage/'.$footer;
        $config['brand']['display_mode'] = 'logo';
        $setting->update(['config' => $config, 'is_enabled' => true]);
        ThemeSetting::query()->create(['section' => AdminBrandingSchema::SECTION, 'config' => [
            'login_logo' => '/storage/'.$login,
            'sidebar_logo' => '/storage/'.$sidebar,
            'background_mode' => 'image',
            'background_image' => '/storage/'.$background,
        ]]);
        InvoiceSetting::current()->update(['logo_path' => $invoice]);
        foreach (BrandingImageSlot::cases() as $slot) {
            $result = $this->lifecycle()->refresh($slot);
            self::assertSame(array_map(static fn ($profile) => $profile->value, $slot->profiles()), array_keys($result));
            $this->assertDatabaseHas('branding_image_derivatives', ['slot' => $slot->value]);
            self::assertSame($result, $this->lifecycle()->refresh($slot));
        }
        $this->assertDatabaseCount('branding_image_derivatives', 12);
        $row = DB::table('branding_image_derivatives')->where('slot', 'header_logo')->where('profile', 'thumbnail')->first();
        self::assertNotNull($row);
        self::assertSame('ready', $row->status);
        self::assertSame(320, (int) $row->width);
        self::assertSame($row->derivative_sha256, hash_file('sha256', storage_path('app/private/'.$row->derivative_path)));
        Storage::disk('public')->assertMissing($row->derivative_path);
        self::assertSame($row->source_sha256, hash('sha256', (string) Storage::disk('public')->get($header)));
        $this->assertDatabaseCount('product_image_derivatives', 0);
        $this->assertDatabaseCount('brand_image_derivatives', 0);
    }

    public function test_uncommitted_uploads_remote_urls_and_cross_slot_paths_are_not_owned(): void
    {
        $path = $this->original(BrandingImageSlot::Header);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh(BrandingImageSlot::Header));
        foreach (['https://example.com/a.png', '/storage/'.$this->original(BrandingImageSlot::Footer), '/storage/branding/header/../a.png', '/storage/'.$path.'?v=1'] as $url) {
            $this->saveHeader($url);
            self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh(BrandingImageSlot::Header));
        }
        $this->assertDatabaseCount('branding_image_derivatives', 0);
    }

    public function test_disabled_or_text_mode_revokes_and_missing_source_falls_back(): void
    {
        $path = $this->original(BrandingImageSlot::Header);
        $this->saveHeader('/storage/'.$path);
        $this->lifecycle()->refresh(BrandingImageSlot::Header);
        $this->assertDatabaseCount('branding_image_derivatives', 2);
        DB::transaction(function () use ($path): void {
            $this->saveHeader('/storage/'.$path, false);
            $this->lifecycle()->afterChange(BrandingImageSlot::Header);
        });
        $this->assertDatabaseCount('branding_image_derivatives', 0);
        $this->saveHeader('/storage/'.$path, true, 'text');
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh(BrandingImageSlot::Header));
        $this->saveHeader('/storage/'.$path);
        Storage::disk('public')->delete($path);
        self::assertSame(['source' => 'source_unavailable'], $this->lifecycle()->refresh(BrandingImageSlot::Header));
    }

    public function test_admin_settings_replacement_and_removal_with_opt_in(): void
    {
        $this->actingAs(Admin::factory()->create(['role' => AdminRole::SuperAdmin, 'is_active' => true]), 'admin');
        $route = route('admin.website-settings.theme-settings.admin-branding.update');
        $old = $this->original(BrandingImageSlot::Login);
        $new = $this->original(BrandingImageSlot::Login, 'b');
        config(['image-derivatives.branding_upload_enabled' => true]);
        $this->put($route, ['admin_branding' => ['login_logo' => '/storage/'.$old]])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('branding_image_derivatives', ['slot' => 'login_logo', 'source_path' => $old]);
        config(['image-derivatives.branding_upload_enabled' => false]);
        $this->put($route, ['admin_branding' => ['login_logo' => '/storage/'.$old]])->assertRedirect();
        $this->assertDatabaseCount('branding_image_derivatives', 2);
        $this->put($route, ['admin_branding' => ['login_logo' => '/storage/'.$new]])->assertRedirect();
        $this->assertDatabaseCount('branding_image_derivatives', 0);
        $this->lifecycle()->refresh(BrandingImageSlot::Login);
        $this->put($route, ['admin_branding' => []])->assertRedirect();
        $this->assertDatabaseCount('branding_image_derivatives', 0);
        Storage::disk('public')->assertExists($old);
        Storage::disk('public')->assertExists($new);
    }

    public function test_builder_save_and_invoice_removal_revoke_metadata(): void
    {
        $this->actingAs(Admin::factory()->create(['role' => AdminRole::SuperAdmin, 'is_active' => true]), 'admin');
        foreach ([BrandingImageSlot::Header, BrandingImageSlot::Footer] as $slot) {
            $record = $slot === BrandingImageSlot::Header ? HeaderSetting::singleton() : FooterSetting::singleton();
            $path = $this->original($slot);
            $config = $record->getAttribute('config');
            $config['brand']['logo_url'] = '/storage/'.$path;
            $config['brand']['display_mode'] = 'logo';
            $record->update(['config' => $config, 'is_enabled' => true]);
            $this->lifecycle()->refresh($slot);
            $this->assertDatabaseCount('branding_image_derivatives', 2);
            $builder = $slot === BrandingImageSlot::Header ? 'header-builder' : 'footer-builder';
            $template = $slot === BrandingImageSlot::Header ? 'mega_menu' : 'luxe_newsletter';
            $this->put(route('admin.website-settings.'.$builder.'.update'), [
                'template' => $template, 'is_enabled' => false, 'config' => $config,
            ])->assertRedirect()->assertSessionHas('success');
            $this->assertDatabaseCount('branding_image_derivatives', 0);
            Storage::disk('public')->assertExists($path);
        }
        $invoice = $this->original(BrandingImageSlot::Invoice);
        InvoiceSetting::current()->update(['logo_path' => $invoice]);
        $this->lifecycle()->refresh(BrandingImageSlot::Invoice);
        $this->assertDatabaseCount('branding_image_derivatives', 2);
        $this->post(route('admin.website-settings.invoice.update'), [
            'company_name' => 'MWT', 'company_tagline' => 'Store', 'remove_logo' => true,
            'header_start_color' => '#123456', 'header_end_color' => '#234567',
            'footer_color' => '#345678', 'footer_credit' => 'Thank you',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseCount('branding_image_derivatives', 0);
        self::assertNull(InvoiceSetting::current()->getAttribute('logo_path'));
        Storage::disk('public')->assertMissing($invoice);
    }

    public function test_background_mode_and_same_path_source_reconciliation(): void
    {
        $path = $this->original(BrandingImageSlot::Background);
        $setting = ThemeSetting::query()->create(['section' => AdminBrandingSchema::SECTION, 'config' => [
            'background_mode' => 'image', 'background_image' => '/storage/'.$path,
        ]]);
        $this->lifecycle()->refresh(BrandingImageSlot::Background);
        $this->assertDatabaseCount('branding_image_derivatives', 2);
        Storage::disk('public')->put($path, 'invalid image');
        $result = $this->lifecycle()->refresh(BrandingImageSlot::Background);
        self::assertSame('unsupported_or_invalid', $result['detail']);
        $this->assertDatabaseHas('branding_image_derivatives', [
            'slot' => 'background_image', 'source_sha256' => hash('sha256', 'invalid image'), 'derivative_path' => null,
        ]);
        DB::transaction(function () use ($setting, $path): void {
            $setting->update(['config' => ['background_mode' => 'default', 'background_image' => '/storage/'.$path]]);
            $this->lifecycle()->afterChange(BrandingImageSlot::Background);
        });
        $this->assertDatabaseCount('branding_image_derivatives', 0);
        Storage::disk('public')->assertExists($path);
    }

    public function test_rollback_preserves_old_setting_and_metadata(): void
    {
        $old = $this->original(BrandingImageSlot::Header);
        $new = $this->original(BrandingImageSlot::Header, 'b');
        $this->saveHeader('/storage/'.$old);
        $this->lifecycle()->refresh(BrandingImageSlot::Header);
        config(['image-derivatives.branding_upload_enabled' => true]);
        try {
            DB::transaction(function () use ($new): void {
                $this->saveHeader('/storage/'.$new);
                $this->lifecycle()->afterChange(BrandingImageSlot::Header);
                $this->assertDatabaseCount('branding_image_derivatives', 0);
                throw new RuntimeException('rollback');
            });
            self::fail('Expected rollback.');
        } catch (RuntimeException $exception) {
            self::assertSame('rollback', $exception->getMessage());
        }
        $this->assertDatabaseHas('branding_image_derivatives', ['slot' => 'header_logo', 'source_path' => $old]);
        self::assertSame('/storage/'.$old, HeaderSetting::singleton()->config['brand']['logo_url']);
        Storage::disk('public')->assertExists($old);
    }
}
