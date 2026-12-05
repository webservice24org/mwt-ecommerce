<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\Catalog\Data\Storefront\StorefrontPageBuilderCategoryData;
use App\Domain\Catalog\Data\Storefront\StorefrontProductCardData;

/**
 * Enrich only public response copies, never cached DTOs or saved section configuration.
 * One bounded batch per module across the first 32 sections, in display order.
 */
final readonly class StorefrontCollectionImageProps
{
    public function __construct(private StorefrontImageDerivativeResolver $resolver) {}

    /**
     * @param  array<string, mixed>  $home
     * @return array<string, mixed>
     */
    public function home(array $home): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true) {
            return $home;
        }
        $sections = [];
        foreach (['featured_products', 'new_arrivals'] as $key) {
            if (is_array($home[$key] ?? null)) {
                $sections[] = ['type' => 'featured_products', 'data' => ['products' => $home[$key]], 'home_key' => $key];
            }
        }
        foreach ($this->sections($sections) as $section) {
            $home[$section['home_key']] = $section['data']['products'];
        }

        return $home;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public function sections(array $sections): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true) {
            return $sections;
        }
        $urls = ['product' => [], 'category' => [], 'brand' => []];
        foreach (array_slice($sections, 0, 32) as $section) {
            $collection = $this->collection($section);
            if ($collection === null) {
                continue;
            }
            [$module, $items] = $collection;
            foreach (array_slice($items, 0, 64) as $item) {
                $data = $this->item($item);
                $identity = $this->identity($module, $data);
                if ($identity !== null && count($urls[$module]) < StorefrontImageDerivativeResolver::MAX_BATCH_OWNERS) {
                    [$id, $url] = $identity;
                    $urls[$module][$id] ??= $url;
                }
            }
        }
        $candidates = [
            'product' => $this->resolver->productCandidates(array_keys($urls['product']), $urls['product']),
            'category' => $this->resolver->catalogCandidates('category', $urls['category']),
            'brand' => $this->resolver->catalogCandidates('brand', $urls['brand']),
        ];
        foreach (array_slice($sections, 0, 32, true) as $index => $section) {
            $collection = $this->collection($section);
            if ($collection === null) {
                continue;
            }
            [$module, $items] = $collection;
            foreach (array_slice($items, 0, 64, true) as $position => $item) {
                $data = $this->item($item);
                $identity = $this->identity($module, $data);
                if ($identity === null) {
                    continue;
                }
                [$id, $url] = $identity;
                if (($urls[$module][$id] ?? null) !== $url || ! isset($candidates[$module][$id])) {
                    continue;
                }
                if ($module === 'product') {
                    $data['image']['candidates'] = $candidates[$module][$id];
                } else {
                    $data['candidates'] = $candidates[$module][$id];
                }
                $items[$position] = $data;
            }
            if ($module === 'brand') {
                $sections[$index]['data'] = $items;
            } else {
                $sections[$index]['data'][$module === 'product' ? 'products' : 'categories'] = $items;
            }
        }

        return $sections;
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array{string, array<mixed>}|null
     */
    private function collection(array $section): ?array
    {
        $data = $section['data'] ?? null;
        if (! is_array($data)) {
            return null;
        }
        $type = $section['type'] ?? null;
        if (in_array($type, ['featured_products', 'product_collection'], true) && is_array($data['products'] ?? null)) {
            return ['product', $data['products']];
        }
        if ($type === 'product_categories' && is_array($data['categories'] ?? null)) {
            return ['category', $data['categories']];
        }

        return $type === 'brands' && array_is_list($data) ? ['brand', $data] : null;
    }

    /** @return array<string, mixed> */
    private function item(mixed $item): array
    {
        if ($item instanceof StorefrontProductCardData) {
            return $item->toArray();
        }
        if ($item instanceof StorefrontPageBuilderCategoryData) {
            // Existing public category DTO is serialized with camelCase properties.
            return get_object_vars($item);
        }

        return is_array($item) ? $item : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{int, string}|null
     */
    private function identity(string $module, array $data): ?array
    {
        if ($module === 'product') {
            $data = $data['image'] ?? null;
            if (! is_array($data)) {
                return null;
            }
        }
        $id = $data['id'] ?? null;
        $url = $data[match ($module) {
            'product' => 'url',
            'category' => 'imageUrl',
            default => 'logo_url',
        }] ?? null;

        return is_int($id) && $id > 0 && is_string($url) && $url !== '' ? [$id, $url] : null;
    }
}
