<?php

declare(strict_types=1);

namespace App\Domain\PageBuilder\Services;

use MicroWeb\TiptapEditor\Services\EditorHtmlSanitizer;

final readonly class ClassicPageContentService
{
    public function __construct(
        private EditorHtmlSanitizer $sanitizer,
    ) {}

    public function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $clean = $this->sanitizer->sanitize($html);

        return trim($clean) === '' ? null : $clean;
    }
}
