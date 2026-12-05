<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use App\Support\Media\Derivatives\PrivateDerivativeInventory;
use stdClass;

final readonly class VerifiedDerivative
{
    private function __construct(
        public string $identity,
        public int $width,
        public int $height,
        public string $bytes,
    ) {}

    /** Read only the canonical private file named by verified saved metadata. */
    public static function read(string $storage, string $sourcePath, string|DerivativeSourceSnapshot $source, ImageDerivativeProfile $profile, stdClass $row): ?self
    {
        if ($row->status !== 'ready' || $row->version !== ImageDerivativeProfile::VERSION || $row->profile !== $profile->value
            || $row->source_path !== $sourcePath) {
            return null;
        }

        $source = is_string($source) ? new DerivativeSourceSnapshot($sourcePath, $source) : $source;
        if ($source->path !== $sourcePath) {
            return null;
        }
        $sourceHash = $source->digest();
        if ($row->source_sha256 !== $sourceHash
            || self::positiveInt($row->source_bytes) !== strlen($source->bytes)
            || ! is_string($row->derivative_sha256) || preg_match('/\A[a-f0-9]{64}\z/D', $row->derivative_sha256) !== 1) {
            return null;
        }
        $identity = hash('sha256', implode("\n", [$sourcePath, $sourceHash, ImageDerivativeProfile::VERSION, $profile->value, $row->derivative_sha256]));
        $name = $identity.'.webp';
        if ($row->derivative_path !== PrivateDerivativeInventory::PREFIX.$name) {
            return null;
        }
        $sourceHeader = $source->header();
        if ($sourceHeader === false || $sourceHeader[0] < 1 || $sourceHeader[1] < 1
            || max($sourceHeader[0], $sourceHeader[1]) > ImageDerivativeEncoder::MAX_EDGE
            || $sourceHeader[0] * $sourceHeader[1] > ImageDerivativeEncoder::MAX_PIXELS) {
            return null;
        }
        $dimensions = $profile->dimensions($sourceHeader[0], $sourceHeader[1]);
        $width = self::positiveInt($row->width);
        $height = self::positiveInt($row->height);
        $length = self::positiveInt($row->derivative_bytes);
        if ($width === null || $height === null || $width !== $dimensions['width'] || $height !== $dimensions['height'] || $length === null
            || $length >= strlen($source->bytes) || $length > ImageDerivativeEncoder::MAX_BYTES) {
            return null;
        }
        $directory = PrivateDerivativeInventory::directory($storage);
        if ($directory === null) {
            return null;
        }
        // Verify the exact bounded snapshot returned, with no separate path-based hash or header read.
        $bytes = PrivateDerivativeInventory::readSnapshot($directory, $name, $length);
        if ($bytes === null || strlen($bytes) !== $length || hash('sha256', $bytes) !== $row->derivative_sha256) {
            return null;
        }
        $header = @getimagesizefromstring($bytes);
        if ($header === false || $header[2] !== IMAGETYPE_WEBP || $header[0] !== $width || $header[1] !== $height || max($header[0], $header[1]) > 1920) {
            return null;
        }

        return new self($identity, $width, $height, $bytes);
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return is_string($value) && preg_match('/\A[1-9][0-9]{0,8}\z/D', $value) === 1 ? (int) $value : null;
    }
}
