<?php

declare(strict_types=1);

namespace App\Support\Media\Delivery;

use App\Domain\Catalog\Services\CatalogImageDerivativeSource;
use App\Domain\Catalog\Services\CatalogImageOwner;
use App\Support\Media\Derivatives\EditorImageDerivativeSource;
use App\Support\Media\Derivatives\EditorImageOwner;
use App\Support\Media\Derivatives\EditorImageReferences;
use App\Support\Media\Derivatives\ImageDerivativeEncoder;
use Throwable;

/** Presentation-only geometry from current public originals; independent of derivative flags. */
final readonly class StorefrontImageLayoutProps
{
    public function __construct(
        private EditorImageDerivativeSource $editor,
        private CatalogImageDerivativeSource $catalog,
        private ImageDerivativeEncoder $encoder,
    ) {}

    /** @return array<string, array{width: int, height: int}> */
    public function classic(int $id, ?string $html): array
    {
        if (! EditorImageOwner::ClassicPage->usesSupportedDisk()) {
            return [];
        }
        $result = [];
        $remaining = StorefrontEditorDerivativeResolver::MAX_SOURCE_BYTES;
        try {
            foreach (EditorImageReferences::paths(EditorImageOwner::ClassicPage, $id, $html) as $path) {
                $reservation = ImageDerivativeEncoder::MAX_BYTES + 1;
                if ($remaining < $reservation) {
                    break;
                }
                $remaining -= $reservation;
                $bytes = $this->editor->read(EditorImageOwner::ClassicPage, $id, $path);
                if ($bytes === null) {
                    continue;
                }
                $remaining += $reservation - strlen($bytes);
                $dimensions = $this->encoder->layoutDimensions($bytes, pathinfo($path, PATHINFO_EXTENSION));
                if ($dimensions !== null) {
                    $result['/storage/'.$path] = $dimensions;
                }
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return $result;
    }

    /** @return array{width: int, height: int}|null */
    public function category(?string $path): ?array
    {
        if ($path === null) {
            return null;
        }
        try {
            $bytes = $this->catalog->read(CatalogImageOwner::Category, $path);

            return $bytes === null ? null : $this->encoder->layoutDimensions($bytes, pathinfo($path, PATHINFO_EXTENSION));
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
