<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

final readonly class ImageDerivativeResult
{
    public function __construct(
        public string $status,
        public ?string $bytes = null,
        public ?int $width = null,
        public ?int $height = null,
    ) {}
}
