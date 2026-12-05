<?php

declare(strict_types=1);

namespace App\Domain\WebsiteSettings;

use App\Models\FooterSetting;
use App\Models\HeaderSetting;
use App\Models\InvoiceSetting;
use App\Models\ThemeSetting;
use App\Support\Media\Derivatives\ImageDerivativeProfile;
use App\Support\Media\Derivatives\ImageDerivativeQueue;
use App\Support\Media\Derivatives\ImageDerivativeWork;
use App\Support\Media\Derivatives\PrivateImageDerivativeStore;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final readonly class BrandingImageDerivativeLifecycle
{
    public function __construct(
        private BrandingImageDerivativeSource $source,
        private PrivateImageDerivativeStore $store,
    ) {}

    /** Call inside the settings mutation transaction, after saving the owner. */
    public function afterChange(BrandingImageSlot ...$slots): void
    {
        foreach ($slots as $slot) {
            $path = $this->currentPath($slot);
            $query = DB::table('branding_image_derivatives')->where('slot', $slot->value);
            if ($path !== null) {
                $query->where('source_path', '!=', $path);
            }
            $query->delete();
            if ($path !== null && config('image-derivatives.branding_upload_enabled') === true) {
                DB::afterCommit(function () use ($slot): void {
                    try {
                        if (ImageDerivativeQueue::enabled()) {
                            ImageDerivativeQueue::enqueue(new ImageDerivativeWork('branding', $slot->value));
                        } else {
                            $this->refresh($slot);
                        }
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });
            }
        }
    }

    /**
     * The saved setting is the only authority; never accept a caller-supplied path.
     *
     * @return array<string, string>
     */
    public function refresh(BrandingImageSlot $slot): array
    {
        return DB::transaction(function () use ($slot): array {
            $path = $this->currentPath($slot);
            $this->revoke($slot);
            if ($path === null || ($bytes = $this->source->read($slot, $path)) === null) {
                return ['source' => 'source_unavailable'];
            }
            $digest = hash('sha256', $bytes);
            $statuses = [];
            foreach ($slot->profiles() as $profile) {
                try {
                    $result = $this->store->stageBrandingImage($path, $bytes, $profile);
                } catch (RuntimeException $exception) {
                    report($exception);
                    $result = ['status' => 'storage_failed'];
                }
                $metadata = $result['metadata'] ?? null;
                $status = $result['status'];
                if ($status === 'ready' && $metadata === null) {
                    $status = 'storage_failed';
                }
                DB::table('branding_image_derivatives')->insert([
                    'slot' => $slot->value,
                    'version' => ImageDerivativeProfile::VERSION,
                    'profile' => $profile->value,
                    'source_path' => $path,
                    'source_sha256' => $digest,
                    'source_bytes' => strlen($bytes),
                    'status' => $status,
                    'derivative_path' => $metadata['path'] ?? null,
                    'derivative_sha256' => $metadata['sha256'] ?? null,
                    'derivative_bytes' => $metadata['bytes'] ?? null,
                    'width' => $metadata['width'] ?? null,
                    'height' => $metadata['height'] ?? null,
                    'updated_at' => now(),
                ]);
                $statuses[$profile->value] = $status;
            }
            $current = $this->source->read($slot, $path);
            if ($current === null || ! hash_equals($digest, hash('sha256', $current))) {
                $this->revoke($slot);

                return ['source' => 'source_changed'];
            }

            return $statuses;
        });
    }

    private function revoke(BrandingImageSlot $slot): void
    {
        DB::table('branding_image_derivatives')->where('slot', $slot->value)->delete();
    }

    private function currentPath(BrandingImageSlot $slot): ?string
    {
        if ($slot === BrandingImageSlot::Invoice) {
            $invoice = InvoiceSetting::query()->lockForUpdate()->first();

            return $slot->path($invoice?->getAttribute('logo_path'));
        }
        if ($slot === BrandingImageSlot::Header || $slot === BrandingImageSlot::Footer) {
            $record = $slot === BrandingImageSlot::Header
                ? HeaderSetting::query()->where('singleton_key', HeaderSetting::SINGLETON_KEY)->lockForUpdate()->first()
                : FooterSetting::query()->where('singleton_key', FooterSetting::SINGLETON_KEY)->lockForUpdate()->first();
            if ($record === null || $record->getAttribute('is_enabled') !== true) {
                return null;
            }
            $config = $record->getAttribute('config');
            $brand = is_array($config) ? ($config['brand'] ?? null) : null;
            if (! is_array($brand) || ($brand['display_mode'] ?? null) === 'text') {
                return null;
            }

            return $slot->path($brand['logo_url'] ?? null);
        }
        $setting = ThemeSetting::query()->whereKey(AdminBrandingSchema::SECTION)->lockForUpdate()->first();
        $errors = [];
        $config = (new AdminBrandingSchema)->normalize($setting->config ?? [], $errors);
        if ($errors !== [] || ($slot === BrandingImageSlot::Background && ($config['background_mode'] ?? null) !== 'image')) {
            return null;
        }

        return $slot->path($config[$slot->value] ?? null);
    }
}
