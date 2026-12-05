<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Support\Media\Delivery\StorefrontImageDerivativeResolver;
use Illuminate\Http\Response;

final class StorefrontImageDerivativeController
{
    public function __invoke(string $module, string $owner, string $profile, string $identity, StorefrontImageDerivativeResolver $resolver): Response
    {
        $bytes = $resolver->bytes($module, (int) $owner, $profile, $identity);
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
