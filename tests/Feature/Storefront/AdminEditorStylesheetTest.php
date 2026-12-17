<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Support\Frontend\AdminEditorStylesheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class AdminEditorStylesheetTest extends TestCase
{
    use RefreshDatabase;

    private string $fixturePublicPath;

    private string $originalPublicPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalPublicPath = public_path();
        $this->fixturePublicPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-editor-css-'.bin2hex(random_bytes(12));
        File::ensureDirectoryExists($this->fixturePublicPath.'/build/assets');
        $this->app->usePublicPath($this->fixturePublicPath);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalPublicPath)) {
            $this->app->usePublicPath($this->originalPublicPath);
        }

        if (isset($this->fixturePublicPath)) {
            File::deleteDirectory($this->fixturePublicPath);
        }

        parent::tearDown();
    }

    public function test_admin_resolves_only_the_manifest_css_with_current_filenames(): void
    {
        $this->buildFixture('Editor-first123.css');

        foreach ([true, false] as $split) {
            config(['storefront-assets.split_css' => $split]);

            foreach (['/admin', '/admin/login', '/admin/products/1/edit'] as $path) {
                self::assertSame(['/build/assets/Editor-first123.css'], AdminEditorStylesheet::urls(Request::create($path)));
            }

            foreach (['/', '/products', '/login', '/account/orders', '/pages/admin'] as $path) {
                self::assertSame([], AdminEditorStylesheet::urls(Request::create($path)));
            }
        }

        $this->buildFixture('Editor-next456.css');
        self::assertSame(['/build/assets/Editor-next456.css'], AdminEditorStylesheet::urls(Request::create('/admin/products')));
    }

    public function test_invalid_paths_missing_files_and_unrelated_chunks_are_not_linked(): void
    {
        $this->buildFixture('Editor-valid.css');

        $manifest = [
            AdminEditorStylesheet::ENTRY => [
                'file' => 'assets/runtime.js',
                'css' => [
                    'assets/Editor-valid.css',
                    'assets/Editor-valid.css',
                    'assets/missing.css',
                    'assets/../Editor-valid.css',
                    'https://example.test/remote.css',
                    '//example.test/remote.css',
                    'assets/Editor-valid.css?bad=1',
                    'assets/runtime.js',
                    123,
                ],
            ],
            'other' => ['css' => ['assets/other.css']],
        ];

        $this->writeManifest($manifest);

        self::assertSame(['/build/assets/Editor-valid.css'], AdminEditorStylesheet::urls(Request::create('/admin')));
    }

    public function test_missing_invalid_manifest_and_hot_server_do_not_add_explicit_styles(): void
    {
        $request = Request::create('/admin/products');

        self::assertSame([], AdminEditorStylesheet::urls($request));

        File::put(public_path('build/manifest.json'), '{invalid');
        self::assertSame([], AdminEditorStylesheet::urls($request));

        $this->writeManifest(['unrelated' => ['css' => ['assets/other.css']]]);
        self::assertSame([], AdminEditorStylesheet::urls($request));

        $this->buildFixture('Editor-hot.css');
        File::put(public_path('hot'), 'http://localhost:5173');
        self::assertSame([], AdminEditorStylesheet::urls($request));
    }

    public function test_root_document_links_editor_css_only_in_admin_in_both_split_modes(): void
    {
        $this->withoutVite();
        $this->buildFixture('Editor-rendered.css');

        foreach ([true, false] as $split) {
            config(['storefront-assets.split_css' => $split]);

            $this->get(route('admin.login'))
                ->assertOk()
                ->assertSee('href="/build/assets/Editor-rendered.css" data-mwt-editor-stylesheet', false);

            $this->get(route('cart.show'))
                ->assertOk()
                ->assertDontSee('data-mwt-editor-stylesheet', false)
                ->assertDontSee('/build/assets/Editor-rendered.css', false);
        }
    }

    private function buildFixture(string $filename): void
    {
        File::put(public_path('build/assets/'.$filename), '.mw-tiptap-toolbar { display:flex }');
        File::put(public_path('build/assets/other.css'), 'body {}');

        $this->writeManifest([
            AdminEditorStylesheet::ENTRY => [
                'file' => 'assets/runtime.js',
                'css' => ['assets/'.$filename],
            ],
            'other' => ['css' => ['assets/other.css']],
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $manifest
     */
    private function writeManifest(array $manifest): void
    {
        File::put(public_path('build/manifest.json'), json_encode($manifest, JSON_THROW_ON_ERROR));
    }
}
