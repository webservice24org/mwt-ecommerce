<?php

declare(strict_types=1);

namespace Tests\Feature\PageBuilder;

use App\Domain\Auth\Admin\Enums\AdminRole;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use MicroWeb\TiptapEditor\Support\TemporaryMediaOwner;
use Tests\TestCase;

final class ClassicPageMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tiptap-editor.image_upload.enabled' => false,
            'tiptap-editor.image_upload.disk' => 'public',
            'tiptap-editor.image_upload.temporary_directory' => 'editor/tmp',
            'tiptap-editor.image_upload.permanent_directory' => 'editor/images',
        ]);
        Storage::fake('public');
    }

    public function test_guest_cannot_upload(): void
    {
        $this->postJson(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->image('guest.jpg'),
        ])->assertUnauthorized();
        $this->assertSame([], Storage::disk('public')->allFiles('editor/tmp'));
    }

    public function test_customer_cannot_upload(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->postJson(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->image('customer.jpg'),
        ])->assertUnauthorized();
        $this->assertSame([], Storage::disk('public')->allFiles('editor/tmp'));
    }

    public function test_inactive_admin_cannot_upload(): void
    {
        $admin = Admin::factory()->create(['role' => AdminRole::Admin, 'is_active' => false]);
        $this->actingAs($admin, 'admin')->post(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->image('inactive.jpg'),
        ])->assertRedirect(route('admin.login'));
        $this->assertSame([], Storage::disk('public')->allFiles('editor/tmp'));
    }

    public function test_editor_can_upload_before_a_page_exists(): void
    {
        $admin = Admin::factory()->create(['role' => AdminRole::Editor]);
        $this->actingAs($admin, 'admin');
        $path = $this->upload();
        $this->assertStringStartsWith(TemporaryMediaOwner::directory('admin').'/classic-page-', $path);
        $this->assertMatchesRegularExpression('~classic-page-[a-f0-9-]{36}\.jpg$~', $path);
        $this->assertSame([], Storage::disk('public')->allFiles('editor/images'));
    }

    public function test_two_admins_have_different_owner_directories(): void
    {
        $this->actingAs(Admin::factory()->create(['role' => AdminRole::Admin]), 'admin');
        $first = $this->upload();
        $this->actingAs(Admin::factory()->create(['role' => AdminRole::Admin]), 'admin');
        $second = $this->upload();
        $this->assertNotSame(dirname($first), dirname($second));
        $this->assertStringStartsWith(TemporaryMediaOwner::directory('admin').'/', $second);
        Storage::disk('public')->assertExists($first);
    }

    public function test_required_and_invalid_files_are_rejected(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->postJson(route('admin.pages.classic-media.store'), [])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->create('unsafe.svg', 10, 'image/svg+xml'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->assertSame([], Storage::disk('public')->allFiles('editor/tmp'));
    }

    public function test_dimension_and_size_limits_are_enforced(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        config(['tiptap-editor.image_upload.max_width' => 100]);
        $this->postJson(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->image('wide.png', 101, 20),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->image('large.jpg')->size(5121),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->assertSame([], Storage::disk('public')->allFiles('editor/tmp'));
    }

    public function test_repeated_uploads_do_not_overwrite_previous_media(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $first = $this->upload();
        $second = $this->upload();
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertExists($first);
        Storage::disk('public')->assertExists($second);
    }

    private function upload(): string
    {
        $response = $this->postJson(route('admin.pages.classic-media.store'), [
            'image' => UploadedFile::fake()->image('classic.jpg', 120, 80),
        ])->assertOk()->assertJsonPath('temporary', true);
        $path = $response->json('path');
        $this->assertIsString($path);
        $response->assertJsonPath('url', '/storage/'.$path);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        Storage::disk('public')->assertExists($path);

        return $path;
    }
}
