<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Services;

final class HeroImageReferences
{
    // Bound synchronous opt-in work until queued generation is introduced.
    public const MAX_SLIDES = 12;

    /**
     * Select only the image fields actually rendered by the template.
     * Return unique, canonical page-owned paths; no HTML or remote URL parsing.
     *
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    public static function paths(int $pageId, string $template, array $config): array
    {
        $field = match ($template) {
            'image_slider' => 'image',
            'content_slider', 'static' => 'background_image',
            default => null,
        };
        $slides = $config['slides'] ?? null;
        if ($field === null || ! is_array($slides) || ! array_is_list($slides)) {
            return [];
        }
        if ($template === 'static') {
            $slides = array_slice($slides, 0, 1);
        } elseif (count($slides) > self::MAX_SLIDES) {
            return [];
        }
        $paths = [];
        foreach ($slides as $slide) {
            if (! is_array($slide)) {
                continue;
            }
            $path = PromotionalBannerDerivativeSource::path($pageId, $slide[$field] ?? null);
            if ($path !== null && ! in_array($path, $paths, true)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
