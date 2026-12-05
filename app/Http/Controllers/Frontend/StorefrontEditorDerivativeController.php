<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Support\Media\Delivery\StorefrontEditorDerivativeResolver;
use App\Support\Media\Derivatives\EditorImageOwner;
use Illuminate\Http\Response;

final class StorefrontEditorDerivativeController
{
    public function __invoke(string $module, string $owner, string $source, string $profile, string $identity, StorefrontEditorDerivativeResolver $resolver): Response
    {
        $kind = EditorImageOwner::tryFrom($module);
        $bytes = $kind === null ? null : $resolver->bytes($kind, (int) $owner, $source, $profile, $identity);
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
