<?php

declare(strict_types=1);

namespace App\Support\Frontend;

use DOMDocument;

final class ApplicationPreloadPolicy
{
    /** @return list<string> */
    public static function targets(string $asset, string $origin): array
    {
        if (! str_starts_with($asset, $origin.'/')) {
            return [];
        }

        $path = substr($asset, strlen($origin));
        if (preg_match('~\A/build/assets/[A-Za-z0-9_-]+\.js\z~D', $path) !== 1) {
            return [];
        }

        return [$asset, $path];
    }

    /** @param list<string> $targets */
    public static function hasDocumentHints(string $html, array $targets): bool
    {
        if ($targets === [] || ! class_exists(DOMDocument::class)) {
            return false;
        }

        // Parse only the trusted server-rendered head, never the Inertia payload or body.
        $end = stripos($html, '</head>');
        if ($end === false || $end > 524288) {
            return false;
        }

        $document = new DOMDocument;
        if (! $document->loadHTML(substr($html, 0, $end + 7).'<body></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return false;
        }

        $head = $document->getElementsByTagName('head')->item(0);
        if ($head === null || $head->getElementsByTagName('base')->length !== 0) {
            return false;
        }

        $scripts = [];
        foreach ($head->getElementsByTagName('script') as $script) {
            if ($script->getAttribute('type') === 'module' && in_array($script->getAttribute('src'), $targets, true)) {
                $scripts[] = $script;
            }
        }

        if (count($scripts) !== 1) {
            return false;
        }

        foreach ($head->getElementsByTagName('link') as $link) {
            if ($link->getAttribute('rel') === 'modulepreload'
                && in_array($link->getAttribute('href'), $targets, true)
                && in_array($link->getAttribute('as'), ['', 'script'], true)
                && ! $link->hasAttribute('media')
                && $link->getAttribute('crossorigin') !== 'use-credentials'
                && $scripts[0]->getAttribute('crossorigin') !== 'use-credentials'
                && $link->getAttribute('integrity') === ''
                && $scripts[0]->getAttribute('integrity') === '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Preserve every unrelated Link entry; leave malformed fields entirely untouched.
     *
     * @param  list<string>  $values
     * @param  list<string>  $targets
     * @return list<string>
     */
    public static function filter(array $values, array $targets): array
    {
        if ($targets === []) {
            return $values;
        }

        $result = [];
        $changed = false;
        foreach ($values as $value) {
            $items = self::split($value, ',', true);
            if ($items === null) {
                return $values;
            }

            $kept = [];
            foreach ($items as $item) {
                if (preg_match('/\A<([^<>]+)>(.*)\z/sD', $item, $match) !== 1) {
                    return $values;
                }

                $params = self::split($match[2], ';', false);
                if ($params === null || array_shift($params) !== '') {
                    return $values;
                }

                $relations = [];
                $ordinaryHint = true;
                foreach ($params as $parameter) {
                    if ($parameter === '') {
                        return $values;
                    }
                    if (preg_match('/\Arel\s*=\s*(?:"([^"]*)"|([^\s";]+))\z/iD', $parameter, $relation) === 1) {
                        $relations[] = strtolower($relation[1] !== '' ? $relation[1] : ($relation[2] ?? ''));
                    } elseif (preg_match('/\Arel(?:\s|=|\z)/i', $parameter) === 1) {
                        return $values;
                    } elseif (preg_match('/\A(?:as\s*=\s*(?:"script"|script)|crossorigin(?:\s*=\s*(?:"anonymous"|anonymous|""))?)\z/iD', $parameter) !== 1) {
                        // Do not remove hints with an alternate context, integrity, media or credentials.
                        $ordinaryHint = false;
                    }
                }

                if ($ordinaryHint && in_array($match[1], $targets, true) && $relations === ['modulepreload']) {
                    $changed = true;
                } else {
                    $kept[] = $item;
                }
            }

            if ($kept !== []) {
                $result[] = implode(', ', $kept);
            }
        }

        return $changed ? $result : $values;
    }

    /** @return list<string>|null */
    private static function split(string $value, string $separator, bool $allowAngle): ?array
    {
        $parts = [];
        $start = 0;
        $angle = false;
        $quote = false;
        $escape = false;
        for ($i = 0, $length = strlen($value); $i < $length; $i++) {
            $char = $value[$i];
            if ($escape) {
                $escape = false;
            } elseif ($quote) {
                if ($char === '\\') {
                    $escape = true;
                } elseif ($char === '"') {
                    $quote = false;
                }
            } elseif ($angle) {
                if ($char === '>') {
                    $angle = false;
                } elseif ($char === '<') {
                    return null;
                }
            } elseif ($allowAngle && $char === '<') {
                $angle = true;
            } elseif ($char === '"') {
                $quote = true;
            } elseif ($char === $separator) {
                $parts[] = trim(substr($value, $start, $i - $start));
                $start = $i + 1;
            }
        }

        if ($angle || $quote || $escape) {
            return null;
        }

        $parts[] = trim(substr($value, $start));

        return $parts;
    }
}
