<?php

declare(strict_types=1);

namespace App\Support\Frontend;

use Illuminate\Http\Request;

final class AdminEditorStylesheet
{
    public const ENTRY = 'resources/js/Components/Admin/Catalog/ProductDescriptionEditorRuntime.tsx';

    /**
     * Explicitly link the built editor CSS before Inertia mounts the lazy
     * editor. The development server continues to manage CSS imports.
     *
     * @return list<string>
     */
    public static function urls(Request $request): array
    {
        if (! StylesheetScope::isAdmin($request) || is_file(public_path('hot'))) {
            return [];
        }

        $path = public_path('build/manifest.json');

        if (! is_readable($path)) {
            return [];
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return [];
        }

        $manifest = json_decode($contents, true);

        if (! is_array($manifest)) {
            return [];
        }

        return self::fromManifest($manifest);
    }

    /**
     * Resolve only the editor's own extracted CSS, not other pages or JS.
     *
     * @param  array<array-key, mixed>  $manifest
     * @return list<string>
     */
    public static function fromManifest(array $manifest): array
    {
        $entry = $manifest[self::ENTRY] ?? null;

        if (! is_array($entry) || ! is_array($entry['css'] ?? null)) {
            return [];
        }

        $urls = [];

        foreach ($entry['css'] as $file) {
            if (! is_string($file) || preg_match('~\Aassets/[A-Za-z0-9][A-Za-z0-9._-]*\.css\z~D', $file) !== 1) {
                continue;
            }

            if (is_file(public_path('build/'.$file))) {
                $urls[] = '/build/'.$file;
            }
        }

        return array_values(array_unique($urls));
    }
}
