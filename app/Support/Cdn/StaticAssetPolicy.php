<?php

declare(strict_types=1);

namespace App\Support\Cdn;

use InvalidArgumentException;

/** Eligibility only: does not rewrite URLs or send cache headers. */
final class StaticAssetPolicy
{
    /** @var array<string, true> */
    private array $paths = [];

    public function __construct(private readonly bool $enabled, string $manifestJson)
    {
        $manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || $manifest === [] || array_is_list($manifest)) {
            throw new InvalidArgumentException('Invalid Vite manifest.');
        }

        foreach ($manifest as $entry) {
            if (! is_array($entry) || ! is_string($entry['file'] ?? null)) {
                throw new InvalidArgumentException('Invalid Vite manifest entry.');
            }
            $this->register($entry['file']);
            foreach (['css', 'assets'] as $key) {
                $files = $entry[$key] ?? [];
                if (! is_array($files) || ! array_is_list($files)) {
                    throw new InvalidArgumentException('Invalid Vite manifest asset list.');
                }
                foreach ($files as $file) {
                    if (! is_string($file)) {
                        throw new InvalidArgumentException('Invalid Vite manifest asset.');
                    }
                    $this->register($file);
                }
            }
        }
    }

    private function register(string $file): void
    {
        // Only the current Vite hashed JS/CSS output convention is supported.
        // Unknown extensions, nested paths and mutable filenames fail closed.
        if (preg_match('~\Aassets/[A-Za-z0-9_-]+-[A-Za-z0-9_-]{8}\.(?:js|css)\z~D', $file) === 1) {
            $this->paths['/build/'.$file] = true;
        }
    }

    /** @return list<string> */
    public function candidates(): array
    {
        $paths = array_keys($this->paths);
        sort($paths, SORT_STRING);

        return $paths;
    }

    public function eligible(string $method, string $rawTarget, bool $hasAuthorization = false, bool $hasCookie = false, bool $hasRange = false): bool
    {
        // Exact raw request-target membership rejects query strings, encoded
        // paths, absolute URLs, traversal, and every non-build route.
        return $this->enabled
            && in_array($method, ['GET', 'HEAD'], true)
            && ! $hasAuthorization
            && ! $hasCookie
            && ! $hasRange
            && isset($this->paths[$rawTarget]);
    }
}
