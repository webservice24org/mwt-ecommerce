<?php

declare(strict_types=1);

namespace App\Domain\WebsiteSettings;

use App\Support\Media\Derivatives\ImageDerivativeProfile;

enum BrandingImageSlot: string
{
    case Header = 'header_logo';
    case Footer = 'footer_logo';
    case Login = 'login_logo';
    case Sidebar = 'sidebar_logo';
    case Background = 'background_image';
    case Invoice = 'invoice_logo';

    public function directory(): string
    {
        return match ($this) {
            self::Header => 'branding/header',
            self::Footer => 'branding/footer',
            self::Login, self::Sidebar, self::Background => 'branding/admin/'.$this->value,
            self::Invoice => 'invoice-branding',
        };
    }

    public function path(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        if ($this !== self::Invoice) {
            if (! str_starts_with($value, '/storage/')) {
                return null;
            }
            $value = substr($value, strlen('/storage/'));
        }

        return $this->accepts($value) ? $value : null;
    }

    public function accepts(string $path): bool
    {
        return preg_match('~\A'.$this->directory().'/[A-Za-z0-9_-]{1,120}\.(?:jpg|jpeg|png|webp)\z~D', $path) === 1;
    }

    /** @return list<ImageDerivativeProfile> */
    public function profiles(): array
    {
        return $this === self::Background
            ? [ImageDerivativeProfile::Detail, ImageDerivativeProfile::Hero]
            : [ImageDerivativeProfile::Thumbnail, ImageDerivativeProfile::Card];
    }
}
