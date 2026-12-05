<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use DOMDocument;

/** Read-only inspection of persisted, sanitized editor HTML. Never rewrite markup. */
final class EditorImageReferences
{
    public const MAX_HTML_BYTES = 1048576;

    public const MAX_SOURCES = 12;

    /** @return list<string> */
    public static function paths(EditorImageOwner $owner, int $id, ?string $html): array
    {
        if ($html === null || $id < 1 || strlen($html) > self::MAX_HTML_BYTES || ! str_contains($html, 'data-mw-path')) {
            return [];
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        if (! $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        )) {
            return [];
        }
        $figures = $document->getElementsByTagName('figure');
        if ($figures->length > 100) {
            return [];
        }
        $paths = [];
        foreach ($figures as $figure) {
            if (! $figure->hasAttribute('data-mw-image') || ! $figure->hasAttribute('data-mw-path')) {
                continue;
            }
            $path = $figure->getAttribute('data-mw-path');
            if (! $owner->accepts($id, $path)) {
                continue;
            }
            $images = $figure->getElementsByTagName('img');
            $image = $images->item(0);
            if ($images->length !== 1 || $image === null || $image->parentNode !== $figure
                || $image->getAttribute('src') !== '/storage/'.$path) {
                continue;
            }
            if (! in_array($path, $paths, true)) {
                $paths[] = $path;
            }
            if (count($paths) > self::MAX_SOURCES) {
                return [];
            }
        }

        return $paths;
    }
}
