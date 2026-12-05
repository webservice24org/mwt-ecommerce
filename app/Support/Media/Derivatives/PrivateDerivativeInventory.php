<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use DirectoryIterator;
use RuntimeException;

/** Flat private v1 namespace only; no recursion, directory creation or original media access. */
final class PrivateDerivativeInventory
{
    public const PREFIX = 'mwt-image-derivatives-v1/';

    public const MIN_AGE = 86400;

    public const MAX_ENTRIES = 5000;

    public static function validName(string $name): bool
    {
        return preg_match('/\A[a-f0-9]{64}\.webp\z/D', $name) === 1;
    }

    public static function validReference(string $path): bool
    {
        return str_starts_with($path, self::PREFIX) && self::validName(substr($path, strlen(self::PREFIX)));
    }

    private static function samePath(string $first, string $second): bool
    {
        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp(str_replace('/', '\\', $first), str_replace('/', '\\', $second)) === 0 : $first === $second;
    }

    public static function directory(string $storage): ?string
    {
        clearstatcache(true);
        $root = realpath($storage);
        if ($root === false || ! is_dir($root) || is_link($storage) || ! self::samePath($root, rtrim($storage, '/\\'))) {
            throw new RuntimeException('Unsafe storage root.');
        }
        foreach (['app', 'private', rtrim(self::PREFIX, '/')] as $child) {
            $path = $root.DIRECTORY_SEPARATOR.$child;
            clearstatcache(true, $path);
            $metadata = @lstat($path);
            if ($metadata === false) {
                if (is_link($path) || file_exists($path)) {
                    throw new RuntimeException('Unsafe derivative directory.');
                }

                return null;
            }
            // Check the directory itself without following a final-component link.
            if (($metadata['mode'] & 0170000) !== 0040000) {
                throw new RuntimeException('Unsafe derivative directory.');
            }
            $resolved = realpath($path);
            if ($resolved === false || ! self::samePath($resolved, $path)) {
                throw new RuntimeException('Unsafe derivative directory.');
            }
            $root = $resolved;
        }

        return $root;
    }

    /** @return array{bytes: int, mtime: int, sha256: string}|null */
    public static function inspect(string $directory, string $name): ?array
    {
        if (! self::validName($name)) {
            return null;
        }
        $path = $directory.DIRECTORY_SEPARATOR.$name;
        clearstatcache(true);
        $resolved = realpath($path);
        $before = @lstat($path);
        if ($resolved === false || ! self::samePath($resolved, $path) || is_link($path) || $before === false
            || ($before['mode'] & 0170000) !== 0100000 || $before['nlink'] !== 1
            || $before['size'] < 12 || $before['size'] > ImageDerivativeEncoder::MAX_BYTES) {
            return null;
        }
        $header = @getimagesize($path);
        if ($header === false || $header[2] !== IMAGETYPE_WEBP || $header[0] < 1 || $header[1] < 1 || max($header[0], $header[1]) > 1920) {
            return null;
        }
        $hash = @hash_file('sha256', $path);
        clearstatcache(true, $path);
        $after = @lstat($path);
        if ($hash === false || $after === false || array_diff_key($before, [8 => true, 'atime' => true]) !== array_diff_key($after, [8 => true, 'atime' => true]) || is_link($path)) {
            return null;
        }

        return ['bytes' => $before['size'], 'mtime' => $before['mtime'], 'sha256' => $hash];
    }

    /** Read a bounded private-file snapshot for immediate content verification by the delivery caller. */
    public static function readSnapshot(string $directory, string $name, int $length): ?string
    {
        if (! self::validName($name) || $length < 12 || $length > ImageDerivativeEncoder::MAX_BYTES) {
            return null;
        }
        $path = $directory.DIRECTORY_SEPARATOR.$name;
        clearstatcache(true);
        $resolved = realpath($path);
        $before = @lstat($path);
        if ($resolved === false || ! self::samePath($resolved, $path) || is_link($path) || $before === false
            || ($before['mode'] & 0170000) !== 0100000 || $before['nlink'] !== 1 || $before['size'] !== $length) {
            return null;
        }
        $bytes = @file_get_contents($path, false, null, 0, $length + 1);
        clearstatcache(true, $path);
        $after = @lstat($path);
        $resolved = realpath($path);
        if ($bytes === false || strlen($bytes) !== $length || $after === false
            || array_diff_key($before, [8 => true, 'atime' => true]) !== array_diff_key($after, [8 => true, 'atime' => true])
            || is_link($path) || $resolved === false || ! self::samePath($resolved, $path)) {
            return null;
        }

        return $bytes;
    }

    /**
     * @param  array<string, int>  $references  Canonical registry paths and reference counts.
     * @return array{entries: int, valid_files: int, valid_bytes: int, referenced_files: int, referenced_bytes: int, shared_files: int, missing_references: int, unavailable_references: int, protected_entries: int, young_orphans: int, eligible_orphans: int, eligible_bytes: int, candidates: list<array{name: string, bytes: int, mtime: int, sha256: string}>, candidate_bytes: int}
     */
    public static function scan(string $storage, array $references, int $limit, int $now): array
    {
        if ($limit < 1 || $limit > 25) {
            throw new RuntimeException('Invalid reclamation batch size.');
        }
        $directory = self::directory($storage);
        $names = [];
        if ($directory !== null) {
            foreach (new DirectoryIterator($directory) as $entry) {
                if ($entry->isDot()) {
                    continue;
                }
                $names[] = $entry->getFilename();
                if (count($names) > self::MAX_ENTRIES) {
                    throw new RuntimeException('Derivative inventory exceeds the supported entry limit.');
                }
            }
        }
        sort($names, SORT_STRING);
        $result = [
            'entries' => count($names), 'valid_files' => 0, 'valid_bytes' => 0,
            'referenced_files' => 0, 'referenced_bytes' => 0, 'shared_files' => 0,
            'missing_references' => 0, 'unavailable_references' => 0, 'protected_entries' => 0,
            'young_orphans' => 0, 'eligible_orphans' => 0, 'eligible_bytes' => 0,
            'candidates' => [], 'candidate_bytes' => 0,
        ];
        $seen = [];
        foreach ($names as $name) {
            $reference = self::PREFIX.$name;
            $count = $references[$reference] ?? 0;
            $seen[$reference] = true;
            $file = $directory === null ? null : self::inspect($directory, $name);
            if ($file === null) {
                $result['protected_entries']++;
                $result['unavailable_references'] += $count;

                continue;
            }
            $result['valid_files']++;
            $result['valid_bytes'] += $file['bytes'];
            if ($count > 0) {
                $result['referenced_files']++;
                $result['referenced_bytes'] += $file['bytes'];
                $result['shared_files'] += $count > 1 ? 1 : 0;
            } elseif ($file['mtime'] > $now - self::MIN_AGE) {
                $result['young_orphans']++;
            } else {
                $result['eligible_orphans']++;
                $result['eligible_bytes'] += $file['bytes'];
                if (count($result['candidates']) < $limit) {
                    $result['candidates'][] = ['name' => $name] + $file;
                    $result['candidate_bytes'] += $file['bytes'];
                }
            }
        }
        foreach ($references as $path => $count) {
            if (! isset($seen[$path])) {
                $result['missing_references'] += $count;
            }
        }

        return $result;
    }
}
