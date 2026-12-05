<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Support\Media\Delivery\StorefrontBuilderDerivativeResolver;
use Illuminate\Http\Response;

final class StorefrontBuilderDerivativeController
{
    public function __invoke(string $owner, string $source, string $profile, string $identity, StorefrontBuilderDerivativeResolver $resolver): Response
    {
        $bytes = $resolver->bytes((int) $owner, $source, $profile, $identity);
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
