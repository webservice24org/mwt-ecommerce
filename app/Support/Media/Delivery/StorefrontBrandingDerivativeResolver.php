<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\FooterBuilder\Storefront\FooterStorefrontResolver;
use App\Domain\WebsiteSettings\BrandingImageDerivativeSource;
use App\Domain\WebsiteSettings\BrandingImageSlot;
use App\Models\HeaderSetting;
use App\Support\Cache\SharedStorefrontRequest;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Only the two public storefront logo slots are addressable. */
final readonly class StorefrontBrandingDerivativeResolver
{
    public function __construct(
        private BrandingImageDerivativeSource $source,
        private FooterStorefrontResolver $footer,
    ) {}

    /**
     * Reuse the header already loaded for this page's props only on eligible
     * guest requests. Candidate URLs are hints; byte delivery always rechecks
     * the current saved settings independently.
     *
     * @return list<array{url: string, width: int, height: int, profile: string}>
     */
    public function candidates(int $owner, mixed $originalUrl, ?HeaderSetting $headerSnapshot = null): array
    {
        if (! is_string($originalUrl) || $originalUrl === '') {
            return [];
        }
        try {
            $verified = $this->resolve($owner, null, $originalUrl, $headerSnapshot);
            $result = [];
            foreach ($verified as $profile => $file) {
                $result[$file->width] ??= [
                    'url' => route('media.branding-derivatives.show', ['owner' => $owner, 'profile' => $profile, 'identity' => $file->identity], false),
                    'width' => $file->width,
                    'height' => $file->height,
                    'profile' => $profile,
                ];
            }
            ksort($result, SORT_NUMERIC);

            return array_values($result);
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    public function bytes(int $owner, string $profile, string $identity): ?string
    {
        if (! in_array($profile, ['thumbnail', 'card'], true) || preg_match('/\A[a-f0-9]{64}\z/D', $identity) !== 1) {
            return null;
        }
        try {
            $file = $this->resolve($owner, $profile, null)[$profile] ?? null;

            return $file !== null && hash_equals($file->identity, $identity) ? $file->bytes : null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /** @return array<string, VerifiedDerivative> */
    private function resolve(int $owner, ?string $profile, ?string $expectedUrl, ?HeaderSetting $headerSnapshot = null): array
    {
        if (config('image-derivatives.storefront_delivery_enabled') !== true) {
            return [];
        }
        $slot = match ($owner) {
            1 => BrandingImageSlot::Header,
            2 => BrandingImageSlot::Footer,
            default => null,
        };
        if ($slot === null) {
            return [];
        }
        if ($slot === BrandingImageSlot::Header) {
            if ($headerSnapshot !== null && (! $headerSnapshot->exists || $headerSnapshot->isDirty()
                || $headerSnapshot->getRawOriginal('singleton_key') !== HeaderSetting::SINGLETON_KEY
                || SharedStorefrontRequest::eligible() === null)) {
                $headerSnapshot = null;
            }
            $header = $headerSnapshot ?? HeaderSetting::query()->where('singleton_key', HeaderSetting::SINGLETON_KEY)->first();
            if ($header === null || ! $header->is_enabled || $header->getRawOriginal('template') !== 'mega_menu') {
                return [];
            }
            $config = $header->config;
        } else {
            // Use the same validated enabled configuration as the public footer.
            $config = $this->footer->resolve()['config'] ?? [];
        }
        $brand = $config['brand'] ?? null;
        if (! is_array($brand) || ($brand['display_mode'] ?? null) !== 'logo') {
            return [];
        }
        $url = $brand['logo_url'] ?? null;
        if ($expectedUrl !== null && $expectedUrl !== $url) {
            return [];
        }
        $path = $slot->path($url);
        if ($path === null) {
            return [];
        }
        $query = DB::table('branding_image_derivatives')->where('slot', $slot->value)
            ->where('source_path', $path)->where('version', ImageDerivativeProfile::VERSION)->where('status', 'ready')
            ->whereIn('profile', $profile === null ? ['thumbnail', 'card'] : [$profile]);
        $rows = $query->get()->keyBy('profile');
        if ($rows->isEmpty() || ($bytes = $this->source->read($slot, $path)) === null) {
            return [];
        }
        $snapshot = new DerivativeSourceSnapshot($path, $bytes);
        $result = [];
        foreach ($slot->profiles() as $candidate) {
            $row = $rows->get($candidate->value);
            if ($row !== null && ($verified = VerifiedDerivative::read(storage_path(), $path, $snapshot, $candidate, $row)) !== null) {
                $result[$candidate->value] = $verified;
            }
        }

        return $result;
    }
}
