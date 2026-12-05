<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

enum CatalogImageOwner: string
{
    case Category = 'categories';
    case Brand = 'brands';

    public function table(): string
    {
        return match ($this) {
            self::Category => 'category_image_derivatives',
            self::Brand => 'brand_image_derivatives',
        };
    }

    public function foreignKey(): string
    {
        return match ($this) {
            self::Category => 'category_id',
            self::Brand => 'brand_id',
        };
    }
}
