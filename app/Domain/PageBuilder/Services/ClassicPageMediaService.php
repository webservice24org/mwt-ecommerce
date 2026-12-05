<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Services;

use DOMDocument;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use MicroWeb\TiptapEditor\Exceptions\MediaStorageBusyException;
use MicroWeb\TiptapEditor\Support\ManagedMediaHtml;
use MicroWeb\TiptapEditor\Support\MediaPath;
use MicroWeb\TiptapEditor\Support\MediaStorageLock;
use MicroWeb\TiptapEditor\Support\TemporaryMediaOwner;
use RuntimeException;

final readonly class ClassicPageMediaService
{
    public function __construct(private ClassicPageContentService $content) {}

    public function needsInspection(?string $html): bool
    {
        return $html !== null && (str_contains($html, '<img') || str_contains($html, 'data-mw-path'));
    }

    /** Input is already sanitized; returned HTML is sanitized again after DOM rewriting. */
    public function persist(?string $html, int $pageId, ?string $previous = null): ?string
    {
        if ($html === null || ! $this->needsInspection($html)) {
            return $html;
        }

        try {
            $directory = 'page-builder/pages/'.$pageId.'/classic-media';
            $directories = MediaPath::directories($directory);
            $temporary = $directories['temporary'];
            $fragment = ManagedMediaHtml::parse($html);
            $references = $fragment->references();
            $diskName = (string) config('tiptap-editor.image_upload.disk', 'public');

            if ($references === []) {
                $this->assertNoTemporaryImages($html, $temporary);

                return $html;
            }

            // The current MWT integration uses public disk URLs. Do not assume
            // that arbitrary adapters share the same URL/visibility semantics.
            if ($diskName !== 'public') {
                $this->invalid('Classic Page managed images require the public editor disk.');
            }
            if (count($references) > 50) {
                $this->invalid('A Classic Page may reference at most 50 managed images.');
            }

            $old = $this->content->sanitize($previous);
            $previousReferences = $old === null ? [] : ManagedMediaHtml::parse($old)->references();
            $copies = [];
            foreach ($references as $key => $nodes) {
                $path = (string) $key;
                $filename = basename($path);
                if (preg_match('/\Aclassic-page-[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(jpg|png|webp|gif)\z/D', $filename) !== 1) {
                    $this->invalid('Only Classic Page uploads may be managed by this editor.');
                }
                if (MediaPath::isChild($path, $temporary)) {
                    if (! TemporaryMediaOwner::owns($path, TemporaryMediaOwner::directory('admin'))) {
                        $this->invalid('This temporary image belongs to another administrator.');
                    }
                    $destination = $directory.'/'.$filename;
                    $copies[$path] = $destination;
                } elseif ($path === $directory.'/'.$filename && isset($previousReferences[$path])) {
                    $destination = $path;
                } else {
                    $this->invalid('Managed image is not attached to this page. Upload it again.');
                }
                foreach ($nodes as $node) {
                    $image = ManagedMediaHtml::imageFor($node);
                    if ($image->getAttribute('src') !== '/storage/'.$path) {
                        $this->invalid('Managed image URL and path do not match.');
                    }
                    $node->setAttribute('data-mw-path', $destination);
                    $image->setAttribute('src', '/storage/'.$destination);
                }
            }

            $final = $this->content->sanitize($fragment->html());
            if ($final === null) {
                $this->invalid('Unable to serialize Classic Page images.');
            }
            $this->assertNoTemporaryImages($final, $temporary);
            // Check the final sanitized tree before any disk writes.
            $finalReferences = ManagedMediaHtml::parse($final)->references();
            foreach ($references as $key => $nodes) {
                $path = (string) $key;
                $destination = $copies[$path] ?? $path;
                if (count($finalReferences[$destination] ?? []) !== count($nodes)) {
                    $this->invalid('Managed image references could not be preserved.');
                }
            }

            return MediaStorageLock::run($diskName, function () use ($diskName, $references, $copies, $final): string {
                /** @var FilesystemAdapter $disk */
                $disk = Storage::disk($diskName);
                $digests = [];
                // Validate every source and collision before writing any copy.
                foreach ($references as $key => $nodes) {
                    $path = (string) $key;
                    if (! $disk->fileExists($path)) {
                        $this->invalid('A managed image is missing. Upload it again.');
                    }
                    if (isset($copies[$path])) {
                        $digests[$path] = $this->digest($disk, $path);
                        $destination = $copies[$path];
                        if ($disk->exists($destination) && (! $disk->fileExists($destination) || $this->digest($disk, $destination) !== $digests[$path])) {
                            $this->invalid('Permanent image collision. Upload the image again.');
                        }
                    }
                }
                foreach ($copies as $path => $destination) {
                    if (! $disk->exists($destination) && ! $disk->copy($path, $destination)) {
                        throw new RuntimeException('Unable to copy Classic Page image.');
                    }
                    if (! $disk->fileExists($destination) || $this->digest($disk, $destination) !== $digests[$path]) {
                        throw new RuntimeException('Classic Page image copy could not be verified.');
                    }
                }

                // Deliberately retain temporary and permanent files. An outer
                // transaction can still roll back after this method returns.
                return $final;
            });
        } catch (InvalidArgumentException) {
            $this->invalid('Invalid Classic Page managed image markup.');
        } catch (MediaStorageBusyException) {
            $this->invalid('Editor media storage is busy. Retry the page save.');
        }
    }

    private function digest(FilesystemAdapter $disk, string $path): string
    {
        $limit = min(20 * 1024 * 1024, max(1, (int) config('tiptap-editor.image_upload.max_size', 5120)) * 1024);
        $size = $disk->size($path);
        if ($size < 1 || $size > $limit) {
            $this->invalid('Managed image exceeds the supported copy size.');
        }
        $bytes = $disk->get($path);
        if (! is_string($bytes) || strlen($bytes) !== $size) {
            throw new RuntimeException('Unable to verify Classic Page image bytes.');
        }

        return hash('sha256', $bytes);
    }

    private function assertNoTemporaryImages(string $html, string $temporary): void
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $old = libxml_use_internal_errors(true);
        try {
            if (! $document->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>', LIBXML_NONET)) {
                $this->invalid('Unable to inspect Classic Page images.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
        foreach ($document->getElementsByTagName('img') as $image) {
            $url = $image->getAttribute('src');
            $path = parse_url($url, PHP_URL_PATH);
            if (! is_string($path)) {
                continue;
            }
            $path = strtolower(str_replace('\\', '/', rawurldecode($path)));
            $segments = [];
            foreach (explode('/', $path) as $part) {
                if ($part === '..') {
                    array_pop($segments);
                } elseif ($part !== '' && $part !== '.') {
                    $segments[] = $part;
                }
            }
            $normalized = '/'.implode('/', $segments).'/';
            if (str_contains($normalized, '/'.strtolower($temporary).'/')) {
                $this->invalid('Temporary images must be attached using the Classic Page upload control.');
            }
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['content' => $message]);
    }
}
