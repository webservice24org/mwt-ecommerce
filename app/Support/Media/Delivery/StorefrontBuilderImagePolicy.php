<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\PageBuilder\Enums\SectionType;
use App\Domain\PageBuilder\Services\HeroImageReferences;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeSource;
use App\Domain\PageBuilder\Services\SectionImageReferences;
use App\Support\Media\Derivatives\ImageDerivativeProfile;

/** The same explicit saved image fields used by derivative generation. */
final class StorefrontBuilderImagePolicy
{
    /**
     * @param  array<string, mixed>  $config
     * @return array{table: string, paths: list<string>, profiles: list<ImageDerivativeProfile>}|null
     */
    public static function references(int $pageId, SectionType $type, string $template, array $config): ?array
    {
        if ($pageId < 1) {
            return null;
        }
        $large = [ImageDerivativeProfile::Card, ImageDerivativeProfile::Detail, ImageDerivativeProfile::Hero];
        if ($type === SectionType::Hero) {
            return ['table' => 'hero_image_derivatives', 'paths' => HeroImageReferences::paths($pageId, $template, $config), 'profiles' => $large];
        }
        if ($type === SectionType::PromotionalBanner && in_array($template, ['image_banner', 'split_banner'], true)) {
            $path = PromotionalBannerDerivativeSource::path($pageId, $config['image'] ?? null);

            return ['table' => 'promotional_banner_derivatives', 'paths' => $path === null ? [] : [$path], 'profiles' => $large];
        }
        if (SectionImageReferences::supports($type)) {
            return ['table' => 'section_image_derivatives', 'paths' => SectionImageReferences::paths($pageId, $type, $template, $config), 'profiles' => SectionImageReferences::profiles($type)];
        }

        return null;
    }
}
