<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

/** Response-only enhancement; never write candidate URLs into saved or cached section data. */
final readonly class StorefrontBuilderImageProps
{
    public function __construct(private StorefrontBuilderDerivativeResolver $resolver) {}

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return array<int, array<string, list<array{url: string, width: int, height: int, profile: string}>>>
     */
    public function resolve(int $pageId, array $sections): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true) {
            return [];
        }
        $ids = [];
        foreach ($sections as $section) {
            $id = $section['id'] ?? null;
            $type = $section['type'] ?? null;
            if (is_int($id) && $id > 0 && in_array($type, ['hero', 'promotional_banner', 'content', 'call_to_action', 'features_benefits', 'testimonials'], true)) {
                $ids[] = $id;
            }
        }

        return $this->resolver->pageCandidates($pageId, $ids);
    }
}
