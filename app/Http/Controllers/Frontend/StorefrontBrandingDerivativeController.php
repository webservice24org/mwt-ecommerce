<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Support\Media\Delivery\StorefrontBrandingDerivativeResolver;
use Illuminate\Http\Response;

final class StorefrontBrandingDerivativeController
{
    public function __invoke(string $owner, string $profile, string $identity, StorefrontBrandingDerivativeResolver $resolver): Response
    {
        $bytes = $resolver->bytes((int) $owner, $profile, $identity);
        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ];
        if ($bytes === null) {
            return response('', 404, $headers);
        }

        return response($bytes, 200, $headers + ['Content-Type' => 'image/webp', 'Content-Length' => (string) strlen($bytes)]);
    }
}
