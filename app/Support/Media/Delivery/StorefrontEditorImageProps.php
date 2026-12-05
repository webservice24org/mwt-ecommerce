<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\EditorImageReferences;
use Throwable;

/** Response-only intersection with the HTML that will actually be displayed. */
final readonly class StorefrontEditorImageProps
{
    public function __construct(private StorefrontEditorDerivativeResolver $resolver) {}

    /** @return array<string, list<array{url: string, width: int, height: int, profile: string}>> */
    public function resolve(EditorImageOwner $owner, int $id, ?string $html): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true || ! $owner->usesSupportedDisk()) {
            return [];
        }
        try {
            $paths = EditorImageReferences::paths($owner, $id, $html);
            if ($paths === []) {
                return [];
            }
            $allowed = array_fill_keys(array_map(static fn (string $path): string => '/storage/'.$path, $paths), true);

            return array_intersect_key($this->resolver->candidates($owner, $id), $allowed);
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }
}
