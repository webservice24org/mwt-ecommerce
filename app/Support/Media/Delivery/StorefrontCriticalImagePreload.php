<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\Catalog\Data\Storefront\StorefrontImageData;

/** HTML-only hint from the same resolved public response data; no extra I/O. */
final class StorefrontCriticalImagePreload
{
    private const EDGES = ['thumbnail' => 320, 'card' => 640, 'detail' => 1280, 'hero' => 1920];

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  array<int, array<string, list<array{url: string, width: int, height: int, profile: string}>>>  $candidates
     * @return array{srcset: string, sizes: string, media?: string}|null
     */
    public static function hero(int $pageId, array $sections, array $candidates): ?array
    {
        $section = $sections[0] ?? [];
        $owner = $section['id'] ?? null;
        $template = $section['template'] ?? null;
        $config = $section['config'] ?? null;
        if ($pageId < 1 || ($section['type'] ?? null) !== 'hero' || ! is_int($owner) || $owner < 1 || $owner > 9007199254740991 || ! is_array($config) || ! in_array($template, ['image_slider', 'content_slider', 'static'], true)) {
            return null;
        }
        $slides = $config['slides'] ?? null;
        // Only accept unambiguous list/object shapes; do not guess JS normalization.
        if (! is_array($slides) || ! array_is_list($slides) || count($slides) > 100) {
            return null;
        }
        $original = null;
        foreach ($slides as $slide) {
            if (! is_array($slide) || array_is_list($slide)) {
                return null;
            }
            $value = $slide[$template === 'image_slider' ? 'image' : 'background_image'] ?? null;
            if ($template === 'image_slider' && ($value === null || $value === '')) {
                continue;
            }
            $original = $value;
            break;
        }
        if (! is_string($original) || preg_match('~\A/storage/page-builder/pages/'.$pageId.'/images/[A-Za-z0-9_.-]+\z~D', $original) !== 1 || ! self::safeOriginal($original)) {
            return null;
        }
        $rows = $candidates[$owner][$original] ?? [];
        if ($rows === []) {
            // Original-only requests may be repeated after HTML preload. Keep the eager image hint instead.
            return null;
        }
        $source = hash('sha256', substr($original, strlen('/storage/')));
        $set = self::validated($rows, 'builder/'.$owner.'/'.$source, ['card', 'detail', 'hero']);
        if ($set === null) {
            return null;
        }
        $full = false;
        $adequate = false;
        foreach ($set as $row) {
            $full = $full || max($row['width'], $row['height']) < self::EDGES[$row['profile']];
            $adequate = $adequate || $row['width'] >= 1920;
        }
        if (! $full && ! $adequate) {
            return null;
        }

        return self::responsive($set, '100vw', $full ? null : '(max-width: 1920px)');
    }

    /** @return array{srcset: string, sizes: string, media?: string}|null */
    public static function product(int $productId, ?StorefrontImageData $image, string $origin): ?array
    {
        return self::productForTarget($productId, $image, $origin, 1280, '(min-width: 1024px) 50vw, 100vw');
    }

    /** @return array{srcset: string, sizes: string, media?: string}|null */
    public static function listing(int $productId, ?StorefrontImageData $image, string $origin): ?array
    {
        return self::productForTarget($productId, $image, $origin, 640, '(min-width: 1280px) 25vw, (min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw');
    }

    /** @return array{srcset: string, sizes: string, media?: string}|null */
    private static function productForTarget(int $productId, ?StorefrontImageData $image, string $origin, int $target, string $sizes): ?array
    {
        if ($productId < 1 || $image === null || $image->id < 1 || $image->id > 9007199254740991) {
            return null;
        }
        $path = $origin !== '' && str_starts_with($image->url, $origin.'/') ? substr($image->url, strlen($origin)) : $image->url;
        if (preg_match('~\A/storage/catalog/products/'.$productId.'/images/[A-Za-z0-9_.-]+\z~D', $path) !== 1 || ! self::safeOriginal($path)) {
            return null;
        }
        if ($image->candidates === []) {
            // Do not preload an original that the gallery may request again.
            return null;
        }
        $set = self::validated($image->candidates, 'product/'.$image->id, ['thumbnail', 'card', 'detail']);
        if ($set === null) {
            return null;
        }
        $known = $image->width !== null && $image->width > 0 && $image->height !== null && $image->height > 0 && max($image->width, $image->height) <= 9007199254740991;
        $required = $known ? min($target, max((int) $image->width, (int) $image->height)) : $target;
        foreach ($set as $row) {
            if (max($row['width'], $row['height']) >= $required || (! $known && ($row['profile'] === 'detail' || ($target === 640 && $row['profile'] === 'card')))) {
                return self::responsive($set, $sizes, null);
            }
        }

        return null;
    }

    private static function safeOriginal(string $url): bool
    {
        return strlen($url) <= 512 && ! in_array(basename($url), ['.', '..'], true);
    }

    /**
     * Strict subset of the frontend normalizer: ambiguous, duplicate, noncanonical or mixed sets are skipped.
     *
     * @param  array<array-key, array{url: string, width: int, height: int, profile: string}>  $rows
     * @param  list<string>  $profiles
     * @return list<array{url: string, width: int, height: int, profile: string}>|null
     */
    private static function validated(array $rows, string $ownerRoute, array $profiles): ?array
    {
        if (! array_is_list($rows) || $rows === [] || count($rows) > 16) {
            return null;
        }
        $byWidth = [];
        $urls = [];
        foreach ($rows as $row) {
            $profile = $row['profile'];
            if (! in_array($profile, $profiles, true) || ! isset(self::EDGES[$profile]) || $row['width'] < 1 || $row['height'] < 1 || max($row['width'], $row['height']) > self::EDGES[$profile] || isset($byWidth[$row['width']]) || isset($urls[$row['url']])) {
                return null;
            }
            if (preg_match('~\A/media/derivatives/v1/'.preg_quote($ownerRoute, '~').'/'.$profile.'/[a-f0-9]{64}\.webp\z~D', $row['url']) !== 1) {
                return null;
            }
            $byWidth[$row['width']] = $row;
            $urls[$row['url']] = true;
        }
        ksort($byWidth, SORT_NUMERIC);

        return array_values($byWidth);
    }

    /**
     * @param  list<array{url: string, width: int, height: int, profile: string}>  $rows
     * @return array{srcset: string, sizes: string, media?: string}
     */
    private static function responsive(array $rows, string $sizes, ?string $media): array
    {
        // Omit href so browsers without responsive-preload support do not fetch a wrong candidate.
        return [
            'srcset' => implode(', ', array_map(static fn (array $row): string => $row['url'].' '.$row['width'].'w', $rows)),
            'sizes' => $sizes,
            ...($media === null ? [] : ['media' => $media]),
        ];
    }
}
