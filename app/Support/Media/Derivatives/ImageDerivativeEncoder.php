<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

final class ImageDerivativeEncoder
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_PIXELS = 12_000_000;

    public const MAX_EDGE = 6000;

    public function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagewebp')
            && function_exists('imagecreatefromstring') && function_exists('imagetypes')
            && (imagetypes() & (IMG_JPG | IMG_PNG | IMG_WEBP)) === (IMG_JPG | IMG_PNG | IMG_WEBP);
    }

    /**
     * Intrinsic geometry only; no decoding, encoding, or derivative authorization.
     *
     * @return array{width: int, height: int}|null
     */
    public function layoutDimensions(string $bytes, string $extension): ?array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }
        $expected = match (strtolower($extension)) {
            'jpg', 'jpeg' => IMAGETYPE_JPEG,
            'png' => IMAGETYPE_PNG,
            'webp' => IMAGETYPE_WEBP,
            default => null,
        };
        $info = @getimagesizefromstring($bytes);
        if ($expected === null || $info === false || $info[2] !== $expected) {
            return null;
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || max($width, $height) > self::MAX_EDGE || $width * $height > self::MAX_PIXELS
            || ! $this->isStaticAndOrientationSafe($bytes, $expected)) {
            return null;
        }

        return ['width' => $width, 'height' => $height];
    }

    public function encode(string $bytes, string $extension, ImageDerivativeProfile $profile): ImageDerivativeResult
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return new ImageDerivativeResult('source_size');
        }

        $expected = match (strtolower($extension)) {
            'jpg', 'jpeg' => IMAGETYPE_JPEG,
            'png' => IMAGETYPE_PNG,
            'webp' => IMAGETYPE_WEBP,
            default => null,
        };
        $info = @getimagesizefromstring($bytes);
        if ($expected === null || $info === false || $info[2] !== $expected) {
            return new ImageDerivativeResult('unsupported_or_invalid');
        }

        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || max($width, $height) > self::MAX_EDGE || $width * $height > self::MAX_PIXELS) {
            return new ImageDerivativeResult('source_dimensions');
        }

        if (! $this->isStaticAndOrientationSafe($bytes, $expected)) {
            return new ImageDerivativeResult('animation_or_orientation');
        }

        $size = $profile->dimensions($width, $height);
        if ($expected === IMAGETYPE_WEBP && $size['width'] === $width && $size['height'] === $height) {
            return new ImageDerivativeResult('already_webp');
        }

        if (! $this->available()) {
            return new ImageDerivativeResult('gd_unavailable');
        }

        if (! $this->hasMemory($width * $height, $size['width'] * $size['height'], strlen($bytes))) {
            return new ImageDerivativeResult('memory_budget');
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false || imagesx($source) !== $width || imagesy($source) !== $height) {
            return new ImageDerivativeResult('decode_failed');
        }

        $canvas = @imagecreatetruecolor($size['width'], $size['height']);
        if ($canvas === false) {
            return new ImageDerivativeResult('encode_failed');
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($transparent === false) {
            return new ImageDerivativeResult('encode_failed');
        }

        // These GD operations return true for valid arguments; PHP 8.5 declares that explicitly.
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $size['width'], $size['height'], $width, $height);

        ob_start();
        try {
            $ok = @imagewebp($canvas, null, $profile->quality());
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        unset($source, $canvas);
        if (! $ok || ! is_string($output) || $output === '') {
            return new ImageDerivativeResult('encode_failed');
        }

        $verified = @getimagesizefromstring($output);
        $decoded = @imagecreatefromstring($output);
        if ($verified === false || $verified[2] !== IMAGETYPE_WEBP || $decoded === false
            || imagesx($decoded) !== $size['width'] || imagesy($decoded) !== $size['height']) {
            return new ImageDerivativeResult('encode_failed');
        }

        if (strlen($output) >= strlen($bytes)) {
            return new ImageDerivativeResult('not_smaller');
        }

        return new ImageDerivativeResult('ready', $output, $size['width'], $size['height']);
    }

    private function hasMemory(int $sourcePixels, int $targetPixels, int $bytes): bool
    {
        // Conservative estimate, not an OS-level memory guarantee; native GD can allocate outside PHP's accounting.
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $estimate = 12 * ($sourcePixels + $targetPixels) + 3 * $bytes + 32 * 1024 * 1024;

        return $limit === -1 || ($limit > 0 && memory_get_usage(true) + $estimate <= $limit);
    }

    private function isStaticAndOrientationSafe(string $bytes, int $type): bool
    {
        if ($type === IMAGETYPE_JPEG) {
            // v1 deliberately falls back for JPEG EXIF (including orientation), rather than risk incorrect rotation.
            // Also preserve images carrying ICC profiles; v1 does not perform color management.
            return ! str_contains($bytes, "Exif\0\0") && ! str_contains($bytes, "ICC_PROFILE\0");
        }

        if ($type === IMAGETYPE_PNG) {
            $offset = 8;
            $end = strlen($bytes);
            while ($offset + 12 <= $end) {
                $length = $this->uint32(substr($bytes, $offset, 4), false);
                $tag = substr($bytes, $offset + 4, 4);
                if ($length > $end - $offset - 12 || in_array($tag, ['acTL', 'fcTL', 'fdAT', 'eXIf', 'iCCP'], true)) {
                    return false;
                }
                $offset += 12 + $length;
                if ($tag === 'IEND') {
                    return $length === 0 && $offset === $end;
                }
            }

            return false;
        }

        $end = strlen($bytes);
        if (substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP'
            || $this->uint32(substr($bytes, 4, 4), true) !== $end - 8) {
            return false;
        }
        $offset = 12;
        while ($offset + 8 <= $end) {
            $tag = substr($bytes, $offset, 4);
            $length = $this->uint32(substr($bytes, $offset + 4, 4), true);
            if ($length > $end - $offset - 8 || in_array($tag, ['ANIM', 'ANMF', 'EXIF', 'ICCP'], true)) {
                return false;
            }
            if ($tag === 'VP8X' && ($length !== 10 || (ord($bytes[$offset + 8]) & 0x22) !== 0)) {
                return false;
            }
            $offset += 8 + $length + ($length % 2);
        }

        return $offset === $end;
    }

    private function uint32(string $bytes, bool $littleEndian): int
    {
        // The callers validate chunk boundaries before reading the four bytes.
        $value = unpack($littleEndian ? 'Vlength' : 'Nlength', $bytes);

        return is_array($value) && is_int($value['length'] ?? null) ? $value['length'] : PHP_INT_MAX;
    }
}
