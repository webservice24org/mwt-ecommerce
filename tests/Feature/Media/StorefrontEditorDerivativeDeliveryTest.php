<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\PageBuilder\Enums\PageContentMode;
use App\Domain\PageBuilder\Enums\PageStatus;
use App\Models\Page;
use App\Models\Product;
use App\Support\Media\Delivery\StorefrontEditorDerivativeResolver;
use App\Support\Media\Derivatives\EditorImageDerivativeLifecycle;
use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class StorefrontEditorDerivativeDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private string $previousStorage;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = $this->app->storagePath();
        $this->temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a7f1-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryStorage.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($this->temporaryStorage);
        Storage::fake('public');
        config([
            'tiptap-editor.image_upload.disk' => 'public',
            'tiptap-editor.image_upload.permanent_directory' => 'editor/images',
            'image-derivatives.storefront_delivery_enabled' => true,
        ]);
        self::assertTrue(app(ImageDerivativeEncoder::class)->available(), 'GD is required for acceptance.');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->previousStorage);
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function figure(string $path, ?string $url = null): string
    {
        return '<figure data-mw-image="true" data-mw-path="'.$path.'"><img src="'.($url ?? '/storage/'.$path).'" alt="Owned"><figcaption>Caption</figcaption></figure>';
    }

    private function original(EditorImageOwner $owner, int $id): string
    {
        $prefix = $owner === EditorImageOwner::ClassicPage ? 'page-builder/pages/'.$id.'/classic-media/classic-page-' : 'editor/images/products/'.$id.'/description/';
        $path = $prefix.Str::uuid()->toString().'.png';
        $bytes = file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png');
        self::assertIsString($bytes);
        self::assertTrue(Storage::disk('public')->put($path, $bytes));

        return $path;
    }

    private function resolver(): StorefrontEditorDerivativeResolver
    {
        return app(StorefrontEditorDerivativeResolver::class);
    }

    private function optimize(EditorImageOwner $owner, int $id, string $path): void
    {
        $result = app(EditorImageDerivativeLifecycle::class)->refresh($owner, $id);
        self::assertSame('ready', $result[$path]['card']);
    }

    private function url(EditorImageOwner $owner, int $id, string $path): string
    {
        $result = $this->resolver()->candidates($owner, $id);
        self::assertNotEmpty($result['/storage/'.$path] ?? []);

        return $result['/storage/'.$path][0]['url'];
    }

    public function test_both_public_registries_resolve_in_two_queries_and_serve_verified_bytes_without_mutation(): void
    {
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $product = Product::factory()->published()->create();
        foreach ([EditorImageOwner::ClassicPage, EditorImageOwner::ProductDescription] as $owner) {
            $id = $owner === EditorImageOwner::ClassicPage ? $page->id : $product->id;
            $path = $this->original($owner, $id);
            $html = '<p>বাংলা text</p>'.$this->figure($path).$this->figure($path);
            if ($owner === EditorImageOwner::ClassicPage) {
                $page->update(['content' => $html]);
            } else {
                $product->update(['description' => $html]);
            }
            $this->optimize($owner, $id, $path);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $result = $this->resolver()->candidates($owner, $id);
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            self::assertCount(2, $queries);
            self::assertSame(['/storage/'.$path], array_keys($result));
            self::assertSame([640, 960], array_column($result['/storage/'.$path], 'width'));
            foreach ($result['/storage/'.$path] as $candidate) {
                $row = DB::table($owner->table())->where($owner->foreignKey(), $id)->where('profile', $candidate['profile'])->first();
                self::assertNotNull($row);
                $response = $this->get($candidate['url'])->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
                self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
                self::assertSame($row->derivative_sha256, hash('sha256', (string) $response->getContent()));
                $this->head($candidate['url'])->assertOk();
                Storage::disk('public')->assertMissing($row->derivative_path);
            }
            self::assertSame($html, $owner === EditorImageOwner::ClassicPage ? $page->refresh()->content : $product->refresh()->description);
            self::assertSame(file_get_contents(__DIR__.'/../../Unit/Media/fixtures/alpha.png'), Storage::disk('public')->get($path));
        }
    }

    public function test_page_publication_and_mode_changes_revoke_old_urls(): void
    {
        $owner = EditorImageOwner::ClassicPage;
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $path = $this->original($owner, $page->id);
        $page->update(['content' => $this->figure($path)]);
        $this->optimize($owner, $page->id, $path);
        $url = $this->url($owner, $page->id, $path);
        $page->update(['status' => PageStatus::Draft]);
        $this->get($url)->assertNotFound();
        self::assertSame([], $this->resolver()->candidates($owner, $page->id));
        $page->update(['status' => PageStatus::Published, 'published_at' => now()->addDay()]);
        $this->get($url)->assertNotFound();
        $page->update(['published_at' => now()->subDay(), 'content_mode' => PageContentMode::Builder]);
        $this->get($url)->assertNotFound();
        $page->update(['content_mode' => PageContentMode::Classic]);
        $this->get($url)->assertOk();
        $page->delete();
        $this->get($url)->assertNotFound();
    }

    public function test_product_publication_and_exact_saved_membership_revoke_old_urls(): void
    {
        $owner = EditorImageOwner::ProductDescription;
        $product = Product::factory()->published()->create();
        $path = $this->original($owner, $product->id);
        $html = $this->figure($path);
        $product->update(['description' => $html]);
        $this->optimize($owner, $product->id, $path);
        $url = $this->url($owner, $product->id, $path);
        $product->update(['status' => ProductStatus::Archived]);
        $this->get($url)->assertNotFound();
        $product->update(['status' => ProductStatus::Published, 'published_at' => now()->addDay()]);
        $this->get($url)->assertNotFound();
        $product->update(['published_at' => now()->subDay()]);
        $this->get($url)->assertOk();
        foreach (['<img src="/storage/'.$path.'">', $this->figure($path, 'https://example.test/image.png'), '<p>Removed</p>'] as $replacement) {
            $product->update(['description' => $replacement]);
            $this->get($url)->assertNotFound();
            self::assertSame([], $this->resolver()->candidates($owner, $product->id));
        }
        $product->update(['description' => $html]);
        $this->get($url)->assertOk();
        $other = Product::factory()->published()->create(['description' => $html]);
        self::assertSame([], $this->resolver()->candidates($owner, $other->id));
        $this->get(str_replace('/product_description/'.$product->id.'/', '/product_description/'.$other->id.'/', $url))->assertNotFound();
        $this->get(str_replace('/product_description/', '/classic_page/', $url))->assertNotFound();
        $product->delete();
        $this->get($url)->assertNotFound();
    }

    public function test_wrong_source_profile_corrupt_file_and_changed_original_fail_closed(): void
    {
        $owner = EditorImageOwner::ClassicPage;
        $page = Page::factory()->published()->create(['content_mode' => PageContentMode::Classic]);
        $first = $this->original($owner, $page->id);
        $second = $this->original($owner, $page->id);
        $page->update(['content' => $this->figure($first).$this->figure($second)]);
        $this->optimize($owner, $page->id, $first);
        $url = $this->url($owner, $page->id, $first);
        $this->get(str_replace(hash('sha256', $first), hash('sha256', $second), $url))->assertNotFound();
        $this->get(str_replace('/card/', '/hero/', $url))->assertNotFound();
        $row = DB::table($owner->table())->where('source_path', $first)->where('profile', 'card')->first();
        self::assertNotNull($row);
        $file = storage_path('app/private/'.$row->derivative_path);
        $bytes = file_get_contents($file);
        self::assertIsString($bytes);
        file_put_contents($file, 'invalid');
        $this->get($url)->assertNotFound();
        file_put_contents($file, $bytes);
        Storage::disk('public')->put($first, 'changed');
        $this->get($url)->assertNotFound();
        self::assertSame(['/storage/'.$second], array_keys($this->resolver()->candidates($owner, $page->id)));
    }

    public function test_disabled_invalid_and_unsupported_disk_requests_have_no_database_queries(): void
    {
        $owner = EditorImageOwner::ProductDescription;
        $resolver = $this->resolver();
        DB::enableQueryLog();
        DB::flushQueryLog();
        self::assertSame([], $resolver->candidates($owner, 0));
        self::assertNull($resolver->bytes($owner, 1, 'invalid', 'card', str_repeat('a', 64)));
        self::assertNull($resolver->bytes($owner, 1, str_repeat('a', 64), 'thumbnail', str_repeat('b', 64)));
        config(['tiptap-editor.image_upload.permanent_directory' => 'custom/images']);
        self::assertSame([], $resolver->candidates($owner, 1));
        config(['tiptap-editor.image_upload.permanent_directory' => 'editor/images', 'image-derivatives.storefront_delivery_enabled' => false]);
        self::assertSame([], $resolver->candidates($owner, 1));
        self::assertNull($resolver->bytes($owner, 1, str_repeat('a', 64), 'card', str_repeat('b', 64)));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        self::assertSame([], $queries);
    }
}
