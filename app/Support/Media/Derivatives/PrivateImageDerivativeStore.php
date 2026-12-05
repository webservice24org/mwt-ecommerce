<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use RuntimeException;

final class PrivateImageDerivativeStore
{
    public function __construct(private readonly ImageDerivativeEncoder $encoder) {}

    /**
     * Internal catalog-only staging. The caller must establish authoritative ownership
     * and supply bytes from that original. This method is not an upload or serving API.
     *
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    public function stage(string $sourcePath, string $bytes, ImageDerivativeProfile $profile): array
    {
        if (preg_match('~\Acatalog/products/[1-9][0-9]{0,18}/images/[A-Za-z0-9_-]{1,120}\.(jpg|jpeg|png|webp)\z~iD', $sourcePath, $match) !== 1
            || ! str_starts_with($sourcePath, 'catalog/products/') || ! str_contains($sourcePath, '/images/')) {
            return ['status' => 'source_path_rejected'];
        }

        return $this->stageValidated($sourcePath, $bytes, $match[1], $profile);
    }

    /**
     * Internal category/brand staging only. Ownership must be established by the caller.
     *
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    public function stageCatalogImage(string $sourcePath, string $bytes, ImageDerivativeProfile $profile): array
    {
        if (preg_match('~\Acatalog/(?:categories|brands)/[A-Za-z0-9_-]{1,120}\.(jpg|jpeg|png|webp)\z~D', $sourcePath, $match) !== 1) {
            return ['status' => 'source_path_rejected'];
        }

        return $this->stageValidated($sourcePath, $bytes, $match[1], $profile);
    }

    /**
     * Internal branding staging only; the saved settings must authorize the source.
     *
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    public function stageBrandingImage(string $sourcePath, string $bytes, ImageDerivativeProfile $profile): array
    {
        if (preg_match('~\A(?:branding/(?:header|footer|admin/(?:login_logo|sidebar_logo|background_image))|invoice-branding)/[A-Za-z0-9_-]{1,120}\.(jpg|jpeg|png|webp)\z~D', $sourcePath, $match) !== 1) {
            return ['status' => 'source_path_rejected'];
        }

        return $this->stageValidated($sourcePath, $bytes, $match[1], $profile);
    }

    /**
     * Internal banner staging only; the caller must authorize the saved section.
     *
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    public function stagePromotionalBanner(int $pageId, string $sourcePath, string $bytes, ImageDerivativeProfile $profile): array
    {
        if ($pageId < 1 || preg_match('~\Apage-builder/pages/'.$pageId.'/images/[A-Za-z0-9_-]{1,120}\.(jpg|jpeg|png|webp)\z~D', $sourcePath, $match) !== 1) {
            return ['status' => 'source_path_rejected'];
        }

        return $this->stageValidated($sourcePath, $bytes, $match[1], $profile);
    }

    /**
     * Internal hero staging only; the caller must authorize the saved section.
     *
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    public function stageHeroImage(int $pageId, string $sourcePath, string $bytes, ImageDerivativeProfile $profile): array
    {
        if ($pageId < 1 || preg_match('~\Apage-builder/pages/'.$pageId.'/images/[A-Za-z0-9_-]{1,120}\.(jpg|jpeg|png|webp)\z~D', $sourcePath, $match) !== 1) {
            return ['status' => 'source_path_rejected'];
        }

        return $this->stageValidated($sourcePath, $bytes, $match[1], $profile);
    }

    /**
     * Internal section image staging only; the caller must authorize the saved section.
     *
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    public function stageSectionImage(int $pageId, string $sourcePath, string $bytes, ImageDerivativeProfile $profile): array
    {
        if ($pageId < 1 || preg_match('~\Apage-builder/pages/'.$pageId.'/images/[A-Za-z0-9_-]{1,120}\.(jpg|jpeg|png|webp)\z~D', $sourcePath, $match) !== 1) {
            return ['status' => 'source_path_rejected'];
        }

        return $this->stageValidated($sourcePath, $bytes, $match[1], $profile);
    }

    /**
     * Private staging only. The caller must authorize the saved, finalized editor reference.
     *
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    public function stageEditorImage(EditorImageOwner $owner, int $id, string $sourcePath, string $bytes, ImageDerivativeProfile $profile): array
    {
        if (! $owner->accepts($id, $sourcePath)) {
            return ['status' => 'source_path_rejected'];
        }

        return $this->stageValidated($sourcePath, $bytes, pathinfo($sourcePath, PATHINFO_EXTENSION), $profile);
    }

    /**
     * @return array{status: string, metadata?: array{source_path: string, source_sha256: string, source_bytes: int, profile: string, version: string, path: string, sha256: string, bytes: int, width: int, height: int, mime: string}}
     */
    private function stageValidated(string $sourcePath, string $bytes, string $extension, ImageDerivativeProfile $profile): array
    {
        $result = $this->encoder->encode($bytes, $extension, $profile);
        if ($result->status !== 'ready' || $result->bytes === null || $result->width === null || $result->height === null) {
            return ['status' => $result->status];
        }

        $sourceHash = hash('sha256', $bytes);
        $outputHash = hash('sha256', $result->bytes);
        $identity = hash('sha256', implode("\n", [$sourcePath, $sourceHash, ImageDerivativeProfile::VERSION, $profile->value, $outputHash]));
        $filename = $identity.'.webp';
        $directory = $this->directory();
        $destination = $directory.DIRECTORY_SEPARATOR.$filename;
        $this->publish($destination, $directory, $result->bytes, $outputHash);

        return [
            'status' => 'ready',
            'metadata' => [
                'source_path' => $sourcePath,
                'source_sha256' => $sourceHash,
                'source_bytes' => strlen($bytes),
                'profile' => $profile->value,
                'version' => ImageDerivativeProfile::VERSION,
                'path' => 'mwt-image-derivatives-v1/'.$filename,
                'sha256' => $outputHash,
                'bytes' => strlen($result->bytes),
                'width' => $result->width,
                'height' => $result->height,
                'mime' => 'image/webp',
            ],
        ];
    }

    private function directory(): string
    {
        $app = realpath(storage_path('app'));
        if ($app === false || ! is_dir($app)) {
            throw new RuntimeException('Storage app root is unavailable.');
        }

        $private = $this->childDirectory($app, 'private');

        return $this->childDirectory($private, 'mwt-image-derivatives-v1');
    }

    private function childDirectory(string $parent, string $name): string
    {
        $path = $parent.DIRECTORY_SEPARATOR.$name;
        $this->assertNotLink($path, 'Derivative directory is unavailable.');
        if (! is_dir($path) && ! @mkdir($path, 0700) && ! is_dir($path)) {
            throw new RuntimeException('Derivative directory is unavailable.');
        }
        $this->assertNotLink($path, 'Derivative directory is not canonical.');
        $resolved = realpath($path);
        if ($resolved === false || ! $this->samePath($resolved, $path)) {
            throw new RuntimeException('Derivative directory is not canonical.');
        }

        return $resolved;
    }

    private function samePath(string $first, string $second): bool
    {
        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp(str_replace('/', '\\', $first), str_replace('/', '\\', $second)) === 0 : $first === $second;
    }

    private function publish(string $destination, string $directory, string $bytes, string $digest): void
    {
        $this->assertNotLink($destination, 'Unsafe derivative destination.');
        if (file_exists($destination)) {
            $this->verify($destination, $digest);

            return;
        }
        $temporary = @tempnam($directory, '.mwt-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create derivative staging file.');
        }
        try {
            if (! $this->samePath(dirname($temporary), $directory) || @file_put_contents($temporary, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('Unable to write derivative staging file.');
            }
            $this->verify($temporary, $digest);
            // Same-directory rename commits complete bytes; concurrent identical writers are harmless.
            $this->assertNotLink($destination, 'Unsafe derivative destination.');
            if (! @rename($temporary, $destination)) {
                clearstatcache(true, $destination);
                $this->verify($destination, $digest);
            }
            $this->verify($destination, $digest);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function assertNotLink(string $path, string $message): void
    {
        // Recheck filesystem state rather than reuse an earlier stat or realpath result.
        clearstatcache(true, $path);
        if (is_link($path)) {
            throw new RuntimeException($message);
        }
    }

    private function verify(string $path, string $digest): void
    {
        $this->assertNotLink($path, 'Derivative content integrity check failed.');
        if (! is_file($path) || @hash_file('sha256', $path) !== $digest) {
            throw new RuntimeException('Derivative content integrity check failed.');
        }
    }
}
