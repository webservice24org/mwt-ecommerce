<?php

declare(strict_types=1);

namespace Tests\Unit\Media;

use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use App\Support\Media\Derivatives\PrivateImageDerivativeStore;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class ImageDerivativeFoundationTest extends TestCase
{
    private function fixture(string $name): string
    {
        $bytes = file_get_contents(__DIR__.'/fixtures/'.$name);
        self::assertIsString($bytes);

        return $bytes;
    }

    public function test_bounded_profiles_and_unsafe_input_fallbacks(): void
    {
        $encoder = new ImageDerivativeEncoder;
        $profile = ImageDerivativeProfile::Thumbnail;
        self::assertSame(['width' => 320, 'height' => 160], $profile->dimensions(960, 480));
        self::assertSame(['width' => 160, 'height' => 320], $profile->dimensions(480, 960));
        self::assertSame(['width' => 64, 'height' => 32], $profile->dimensions(64, 32));
        self::assertSame('source_size', $encoder->encode('', 'png', $profile)->status);
        self::assertSame('source_size', $encoder->encode(str_repeat('x', ImageDerivativeEncoder::MAX_BYTES + 1), 'png', $profile)->status);
        self::assertSame('unsupported_or_invalid', $encoder->encode('bad', 'png', $profile)->status);
        self::assertSame('unsupported_or_invalid', $encoder->encode($this->fixture('photo.jpg'), 'png', $profile)->status);
        self::assertSame('unsupported_or_invalid', $encoder->encode($this->fixture('unsupported.gif'), 'gif', $profile)->status);
        self::assertSame('source_dimensions', $encoder->encode($this->fixture('oversized.png'), 'png', $profile)->status);
        foreach (['oriented.jpg', 'animated.png', 'animated.webp'] as $name) {
            self::assertSame('animation_or_orientation', $encoder->encode($this->fixture($name), pathinfo($name, PATHINFO_EXTENSION), $profile)->status);
        }
        self::assertSame('already_webp', $encoder->encode($this->fixture('small.webp'), 'webp', $profile)->status);
    }

    public function test_native_gd_conversion_and_private_staging(): void
    {
        $encoder = new ImageDerivativeEncoder;
        // Required acceptance gate: do not silently skip absent GD.
        self::assertTrue($encoder->available(), 'Enable GD JPEG/PNG/WebP support before accepting D4A.2.');
        $profile = ImageDerivativeProfile::Thumbnail;
        foreach (['photo.jpg', 'alpha.png', 'static.webp'] as $name) {
            $bytes = $this->fixture($name);
            $result = $encoder->encode($bytes, pathinfo($name, PATHINFO_EXTENSION), $profile);
            self::assertSame('ready', $result->status, $name);
            self::assertIsString($result->bytes);
            self::assertLessThan(strlen($bytes), strlen($result->bytes));
            self::assertSame(320, $result->width);
            self::assertSame(160, $result->height);
            $decoded = imagecreatefromstring($result->bytes);
            self::assertNotFalse($decoded);
            if ($name === 'alpha.png') {
                self::assertGreaterThanOrEqual(120, (imagecolorat($decoded, 0, 0) >> 24) & 127);
            }
        }
        $previous = $this->app->storagePath();
        $temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mwt-d4a2-'.bin2hex(random_bytes(8));
        mkdir($temporary.DIRECTORY_SEPARATOR.'app', 0700, true);
        $this->app->useStoragePath($temporary);
        try {
            $store = new PrivateImageDerivativeStore($encoder);
            $bytes = $this->fixture('alpha.png');
            foreach (['../x.png', 'editor/images/tmp/x.png', 'customer/avatar.png', 'catalog/products/1/images/../x.png', 'https://host/x.png'] as $path) {
                self::assertSame('source_path_rejected', $store->stage($path, $bytes, $profile)['status']);
            }
            self::assertDirectoryDoesNotExist($temporary.'/app/private');
            $first = $store->stage('catalog/products/1/images/sample.png', $bytes, $profile);
            self::assertSame('ready', $first['status']);
            self::assertSame($first, $store->stage('catalog/products/1/images/sample.png', $bytes, $profile));
            $meta = $first['metadata'];
            self::assertSame(hash('sha256', $bytes), $meta['source_sha256']);
            self::assertSame($meta['sha256'], hash_file('sha256', $temporary.'/app/private/'.$meta['path']));
            self::assertCount(1, File::files($temporary.'/app/private/mwt-image-derivatives-v1'));
            self::assertDirectoryDoesNotExist($temporary.'/app/public');
            $other = $store->stage('catalog/products/2/images/sample.png', $bytes, $profile);
            self::assertNotSame($meta['path'], $other['metadata']['path']);
            file_put_contents($temporary.'/app/private/'.$meta['path'], 'corrupted');
            $this->expectException(\RuntimeException::class);
            $store->stage('catalog/products/1/images/sample.png', $bytes, $profile);
        } finally {
            $this->app->useStoragePath($previous);
            File::deleteDirectory($temporary);
        }
    }
}
