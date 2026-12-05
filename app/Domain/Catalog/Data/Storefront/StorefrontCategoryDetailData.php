<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Data\Storefront;

use App\Models\Category;

final readonly class StorefrontCategoryDetailData
{
    /** @param  list<array{url: string, width: int, height: int, profile: string}>  $candidates */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public ?string $description,
        public ?string $imageUrl,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public array $candidates = [],
    ) {}

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     slug: string,
     *     description: string|null,
     *     image_url: string|null,
     *     meta_title: string|null,
     *     meta_description: string|null,
     *     candidates?: list<array{url: string, width: int, height: int, profile: string}>
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image_url' => $this->imageUrl,
            'meta_title' => $this->metaTitle,
            'meta_description' => $this->metaDescription,
            ...($this->candidates === [] ? [] : ['candidates' => $this->candidates]),
        ];
    }

    /** @param  list<array{url: string, width: int, height: int, profile: string}>  $candidates */
    public static function fromModel(
        Category $category,
        ?string $imageUrl = null,
        array $candidates = [],
    ): self {
        return new self(
            id: $category->id,
            name: $category->name,
            slug: $category->slug,
            description: $category->description,
            imageUrl: $imageUrl,
            metaTitle: $category->meta_title,
            metaDescription: $category->meta_description,
            candidates: $candidates,
        );
    }
}
