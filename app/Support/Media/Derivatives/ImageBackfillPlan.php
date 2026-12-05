<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

use InvalidArgumentException;

/** Advisory discovery input; the worker always re-resolves saved ownership. */
final readonly class ImageBackfillPlan
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MODULES = ['product', 'category', 'brand', 'branding', 'banner', 'hero', 'section', 'classic_page', 'product_description'];

    /** @param list<array{work: ImageDerivativeWork, profiles: int}> $items */
    private function __construct(public string $id, public array $items, public bool $complete, public int $scanned) {}

    public static function parse(string $json): self
    {
        if ($json === '' || strlen($json) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Invalid plan size.');
        }
        $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($data) || ($data['schema'] ?? null) !== 1 || ($data['phase'] ?? null) !== '11.3D4A.6A'
            || ($data['status'] ?? null) !== 'PASS' || ($data['mode'] ?? null) !== 'read_only_plan'
            || ($data['baseline_matched'] ?? null) !== 332 || ! is_bool($data['all_selected_windows_complete'] ?? null)
            || ! is_array($data['options'] ?? null) || ! is_array($data['modules'] ?? null)) {
            throw new InvalidArgumentException('Expected an accepted D4A.6A discovery report.');
        }
        $options = $data['options'];
        $selection = $options['module'] ?? null;
        $limit = $options['limit'] ?? null;
        $after = $options['after'] ?? null;
        if (! is_string($selection) || ! in_array($selection, ['all', ...self::MODULES], true)
            || ! is_int($limit) || $limit < 1 || $limit > 100 || ! is_int($after) || $after < 0
            || ($selection === 'all' && $after !== 0)) {
            throw new InvalidArgumentException('Invalid plan options.');
        }
        $expected = $selection === 'all' ? self::MODULES : [$selection];
        if (count($data['modules']) !== count($expected)) {
            throw new InvalidArgumentException('Unexpected module coverage.');
        }
        $items = [];
        $seen = [];
        $scanned = 0;
        $complete = true;
        foreach ($expected as $module) {
            $window = $data['modules'][$module] ?? null;
            if (! is_array($window) || ! is_array($window['owners'] ?? null) || ! array_is_list($window['owners'])
                || count($window['owners']) > $limit || ($window['scanned_owners'] ?? null) !== count($window['owners'])
                || ! is_bool($window['complete_for_current_window'] ?? null) || ! array_key_exists('next_after', $window)) {
                throw new InvalidArgumentException('Invalid owner window.');
            }
            $next = $window['next_after'];
            if ($window['complete_for_current_window'] ? $next !== null : (! is_int($next) || $next <= $after || count($window['owners']) !== $limit)) {
                throw new InvalidArgumentException('Invalid continuation cursor.');
            }
            $complete = $complete && $window['complete_for_current_window'];
            $counts = ['candidate' => 0, 'reconcile_only' => 0, 'no_candidate' => 0];
            $total = 0;
            foreach ($window['owners'] as $row) {
                if (! is_array($row)) {
                    throw new InvalidArgumentException('Invalid owner entry.');
                }
                $owner = $module === 'branding' ? ($row['slot'] ?? null) : ($row['owner_id'] ?? null);
                $parent = match ($module) {
                    'product' => $row['product_id'] ?? null,
                    'banner', 'hero', 'section' => $row['page_id'] ?? null,
                    default => null,
                };
                if (($module === 'branding' ? ! is_string($owner) : ! is_int($owner)) || ($parent !== null && ! is_int($parent))) {
                    throw new InvalidArgumentException('Invalid owner identity.');
                }
                $work = new ImageDerivativeWork($module, $owner, $parent);
                $key = ImageDerivativeWorkLedger::key($work);
                if (isset($seen[$key])) {
                    throw new InvalidArgumentException('Duplicate work identity.');
                }
                $seen[$key] = true;
                $status = $row['status'] ?? null;
                $profiles = $row['potential_profile_records'] ?? null;
                $registered = $row['existing_registry_rows'] ?? null;
                $checks = $row['source_checks'] ?? null;
                $eligible = is_array($checks) ? ($checks['header_eligible'] ?? null) : null;
                $names = $row['profiles'] ?? null;
                if (! is_string($status) || ! isset($counts[$status]) || ! is_int($profiles) || $profiles < 0 || $profiles > 48
                    || ! is_int($registered) || $registered < 0 || ! is_int($eligible) || $eligible < 0 || $eligible > 12
                    || ! is_array($names) || ! array_is_list($names) || count($names) > 4) {
                    throw new InvalidArgumentException('Invalid owner classification.');
                }
                $unique = [];
                foreach ($names as $name) {
                    if (! is_string($name) || ImageDerivativeProfile::tryFrom($name) === null || isset($unique[$name])) {
                        throw new InvalidArgumentException('Invalid profile names.');
                    }
                    $unique[$name] = true;
                }
                $classified = $eligible > 0 ? 'candidate' : ($registered > 0 ? 'reconcile_only' : 'no_candidate');
                if ($status !== $classified || $profiles !== $eligible * count($names) || ($eligible > 0 && $profiles === 0)) {
                    throw new InvalidArgumentException('Inconsistent owner classification.');
                }
                $counts[$status]++;
                $total += $profiles;
                if ($status !== 'no_candidate') {
                    $items[] = ['work' => $work, 'profiles' => $profiles];
                }
                $scanned++;
            }
            $reported = $window['owner_statuses'] ?? null;
            if (! is_array($reported) || count($reported) !== count($counts) || ($window['potential_profile_records'] ?? null) !== $total) {
                throw new InvalidArgumentException('Inconsistent window totals.');
            }
            foreach ($counts as $status => $count) {
                if (($reported[$status] ?? null) !== $count) {
                    throw new InvalidArgumentException('Inconsistent window counts.');
                }
            }
        }
        if ($complete !== $data['all_selected_windows_complete']) {
            throw new InvalidArgumentException('Inconsistent window completeness.');
        }

        return new self(hash('sha256', $json), $items, $complete, $scanned);
    }
}
