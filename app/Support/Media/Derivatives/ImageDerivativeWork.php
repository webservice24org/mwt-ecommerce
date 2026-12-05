<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use App\Domain\Catalog\Services\CatalogImageDerivativeLifecycle;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Domain\Catalog\Services\ProductImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\HeroImageDerivativeLifecycle;
use App\Domain\PageBuilder\Services\PromotionalBannerDerivativeLifecycle;
use App\Domain\PageBuilder\Services\SectionImageDerivativeLifecycle;
use App\Domain\WebsiteSettings\BrandingImageDerivativeLifecycle;
use App\Domain\WebsiteSettings\BrandingImageSlot;
use InvalidArgumentException;

/** Internal scalar-only work descriptor; never accept source paths or image bytes. */
final readonly class ImageDerivativeWork
{
    public function __construct(
        public string $module,
        public int|string $ownerId,
        public ?int $parentId = null,
    ) {
        $this->assertValid();
    }

    public function assertValid(): void
    {
        if ($this->module === 'branding') {
            if (! is_string($this->ownerId) || BrandingImageSlot::tryFrom($this->ownerId) === null || $this->parentId !== null) {
                throw new InvalidArgumentException('Invalid branding slot.');
            }

            return;
        }
        if (! is_int($this->ownerId) || $this->ownerId < 1) {
            throw new InvalidArgumentException('Invalid image owner ID.');
        }
        if (in_array($this->module, ['product', 'banner', 'hero', 'section'], true)) {
            if ($this->parentId === null || $this->parentId < 1) {
                throw new InvalidArgumentException('A positive parent ID is required.');
            }

            return;
        }
        if (! in_array($this->module, ['category', 'brand', 'classic_page', 'product_description'], true) || $this->parentId !== null) {
            throw new InvalidArgumentException('Invalid image module or unexpected parent ID.');
        }
    }

    /** @return array<string, string|array<string, string>> */
    public function refresh(): array
    {
        $this->assertValid();
        if (is_string($this->ownerId)) {
            return app(BrandingImageDerivativeLifecycle::class)->refresh(BrandingImageSlot::from($this->ownerId));
        }
        $id = $this->ownerId;
        $parent = $this->parentId;
        if ($parent !== null) {
            return match ($this->module) {
                'product' => app(ProductImageDerivativeLifecycle::class)->refresh($parent, $id),
                'banner' => app(PromotionalBannerDerivativeLifecycle::class)->refresh($parent, $id),
                'hero' => app(HeroImageDerivativeLifecycle::class)->refresh($parent, $id),
                'section' => app(SectionImageDerivativeLifecycle::class)->refresh($parent, $id),
                default => throw new InvalidArgumentException('Invalid parent-bound image module.'),
            };
        }

        return match ($this->module) {
            'category' => app(CatalogImageDerivativeLifecycle::class)->refresh(CatalogImageOwner::Category, $id),
            'brand' => app(CatalogImageDerivativeLifecycle::class)->refresh(CatalogImageOwner::Brand, $id),
            'classic_page' => app(EditorImageDerivativeLifecycle::class)->refresh(EditorImageOwner::ClassicPage, $id),
            'product_description' => app(EditorImageDerivativeLifecycle::class)->refresh(EditorImageOwner::ProductDescription, $id),
            default => throw new InvalidArgumentException('Invalid image module.'),
        };
    }
}
