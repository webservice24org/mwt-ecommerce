<?php

declare(strict_types=1);

namespace App\Support\Media\Derivatives;

enum EditorImageOwner: string
{
    case ClassicPage = 'classic_page';
    case ProductDescription = 'product_description';

    public function table(): string
    {
        return match ($this) {
            self::ClassicPage => 'classic_page_image_derivatives',
            self::ProductDescription => 'product_description_image_derivatives',
        };
    }

    public function foreignKey(): string
    {
        return match ($this) {
            self::ClassicPage => 'page_id',
            self::ProductDescription => 'product_id',
        };
    }

    public function accepts(int $id, string $path): bool
    {
        if ($id < 1) {
            return false;
        }
        $uuid = '[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}';
        $prefix = match ($this) {
            self::ClassicPage => 'page-builder/pages/'.$id.'/classic-media/classic-page-',
            self::ProductDescription => 'editor/images/products/'.$id.'/description/',
        };

        return preg_match('~\A'.$prefix.$uuid.'\.(?:jpg|jpeg|png|webp)\z~D', $path) === 1;
    }

    public function enabled(): bool
    {
        return config(match ($this) {
            self::ClassicPage => 'image-derivatives.classic_page_upload_enabled',
            self::ProductDescription => 'image-derivatives.product_description_upload_enabled',
        }) === true;
    }

    public function usesSupportedDisk(): bool
    {
        if (config('tiptap-editor.image_upload.disk', 'public') !== 'public'
            || config('filesystems.disks.public.driver') !== 'local') {
            return false;
        }
        $root = trim((string) config('tiptap-editor.image_upload.permanent_directory', 'editor/images'), '/');

        return $this === self::ClassicPage || $root === '' || $root === 'editor/images';
    }
}
