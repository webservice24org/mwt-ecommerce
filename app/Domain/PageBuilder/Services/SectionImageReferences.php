<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Services;

use App\Domain\PageBuilder\Enums\SectionType;
use App\Support\Media\Derivatives\ImageDerivativeProfile;

final class SectionImageReferences
{
    public const MAX_ITEMS = 12;

    public static function supports(SectionType $type): bool
    {
        return in_array($type, [SectionType::Content, SectionType::CallToAction, SectionType::FeaturesBenefits, SectionType::Testimonials], true);
    }

    /** @return list<ImageDerivativeProfile> */
    public static function profiles(SectionType $type): array
    {
        return match ($type) {
            SectionType::Content, SectionType::FeaturesBenefits => [ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail],
            SectionType::CallToAction => [ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail, ImageDerivativeProfile::Hero],
            SectionType::Testimonials => [ImageDerivativeProfile::Thumbnail, ImageDerivativeProfile::Card],
            default => [],
        };
    }

    /**
     * Only explicit image fields consumed by supported storefront templates.
     *
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    public static function paths(int $pageId, SectionType $type, string $template, array $config): array
    {
        if ($type === SectionType::Content && in_array($template, ['image_text', 'text_image', 'centered_content'], true)) {
            $path = PromotionalBannerDerivativeSource::path($pageId, $config['image'] ?? null);

            return $path === null ? [] : [$path];
        }
        if ($type === SectionType::CallToAction && in_array($template, ['high_impact', 'split_lead_capture', 'contact_grid'], true)) {
            $path = ($config['background_type'] ?? null) === 'image'
                ? PromotionalBannerDerivativeSource::path($pageId, $config['background_image'] ?? null) : null;

            return $path === null ? [] : [$path];
        }
        $isFeatures = $type === SectionType::FeaturesBenefits && $template === 'image_grid';
        $isTestimonials = $type === SectionType::Testimonials && in_array($template, ['grid_slider', 'spotlight_slider', 'card_slider'], true);
        $items = $config['items'] ?? null;
        if ((! $isFeatures && ! $isTestimonials) || ! is_array($items) || ! array_is_list($items) || count($items) > self::MAX_ITEMS) {
            return [];
        }
        $paths = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            if ($isFeatures && ! self::hasText($item['title'] ?? null)) {
                continue;
            }
            if ($isTestimonials && (! self::hasText($item['name'] ?? null) || ! self::hasText($item['quote'] ?? null))) {
                continue;
            }
            $path = PromotionalBannerDerivativeSource::path($pageId, $item['image'] ?? null);
            if ($path !== null && ! in_array($path, $paths, true)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    private static function hasText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
