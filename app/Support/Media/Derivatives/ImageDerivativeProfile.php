<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

enum ImageDerivativeProfile: string
{
    case Thumbnail = 'thumbnail';
    case Card = 'card';
    case Detail = 'detail';
    case Hero = 'hero';

    public const VERSION = 'v1';

    public function maxEdge(): int
    {
        return match ($this) {
            self::Thumbnail => 320,
            self::Card => 640,
            self::Detail => 1280,
            self::Hero => 1920,
        };
    }

    public function quality(): int
    {
        return 80;
    }

    /** @return array{width: int, height: int} */
    public function dimensions(int $width, int $height): array
    {
        $scale = min(1.0, $this->maxEdge() / max(1, $width, $height));

        return [
            'width' => max(1, (int) round($width * $scale)),
            'height' => max(1, (int) round($height * $scale)),
        ];
    }
}
