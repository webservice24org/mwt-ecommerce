<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

final class ProductImageDerivativeSource
{
    /**
     * Read current filesystem state; the same path may change between calls.
     *
     * @phpstan-impure
     */
    public function read(int $productId, string $path): ?string
    {
        if ($productId < 1 || preg_match('~\Acatalog/products/'.(string) $productId.'/images/[A-Za-z0-9_-]{1,120}\.(?:jpg|jpeg|png|webp)\z~D', $path) !== 1) {
            return null;
        }

        // Only the configured local public disk is supported by this phase.
        if (config('filesystems.disks.public.driver') !== 'local') {
            return null;
        }
        $root = $this->localRoot(Storage::disk('public'));
        if ($root === false || ! is_dir($root)) {
            return null;
        }
        $current = $root;
        foreach (explode('/', $path) as $part) {
            $current .= DIRECTORY_SEPARATOR.$part;
            clearstatcache(true, $current);
            $resolved = realpath($current);
            if (is_link($current) || $resolved === false || ! $this->samePath($current, $resolved)) {
                return null;
            }
        }
        if (! is_file($current)) {
            return null;
        }
        $handle = @fopen($current, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            $bytes = stream_get_contents($handle, ImageDerivativeEncoder::MAX_BYTES + 1);
        } finally {
            fclose($handle);
        }

        return is_string($bytes) && $bytes !== '' && strlen($bytes) <= ImageDerivativeEncoder::MAX_BYTES ? $bytes : null;
    }

    /** Validate the actual adapter at the runtime boundary, including custom disks. */
    private function localRoot(mixed $disk): string|false
    {
        if (! $disk instanceof FilesystemAdapter) {
            return false;
        }

        return realpath($disk->path(''));
    }

    private function samePath(string $first, string $second): bool
    {
        return DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp(str_replace('/', '\\', $first), str_replace('/', '\\', $second)) === 0
            : $first === $second;
    }
}
