<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\StoreProductDescriptionMediaRequest;
use App\Models\Product;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use MicroWeb\TiptapEditor\Exceptions\MediaStorageBusyException;
use MicroWeb\TiptapEditor\Support\ImageUploadInspector;
use MicroWeb\TiptapEditor\Support\InvalidUploadedImage;
use MicroWeb\TiptapEditor\Support\MediaStorageLock;
use MicroWeb\TiptapEditor\Support\TemporaryMediaOwner;

final class ProductDescriptionMediaController extends Controller
{
    public function __invoke(
        StoreProductDescriptionMediaRequest $request,
    ): JsonResponse {
        $this->authorize('create', Product::class);

        $file = $request->file('image');
        abort_unless($file instanceof UploadedFile && $file->isValid(), 422);

        // The package's byte inspector also validates dimensions and file structure.
        // Do not enable the package's separate web-guard upload endpoint.
        try {
            $information = ImageUploadInspector::inspectFile(
                $file->getPathname(),
                config('tiptap-editor.image_upload', []),
            );
        } catch (InvalidUploadedImage $exception) {
            throw ValidationException::withMessages(['image' => $exception->getMessage()]);
        }

        $extension = $information['extension'] ?? null;
        abort_unless(is_string($extension) && in_array($extension, ['jpg', 'png', 'webp', 'gif'], true), 500);

        $diskName = (string) config('tiptap-editor.image_upload.disk', 'public');
        $directory = TemporaryMediaOwner::directory('admin');
        $filename = Str::uuid()->toString().'.'.$extension;
        $expectedPath = $directory.'/'.$filename;

        try {
            return MediaStorageLock::run($diskName, static function () use ($diskName, $directory, $file, $filename, $expectedPath): JsonResponse {
                /** @var FilesystemAdapter $disk */
                $disk = Storage::disk($diskName);
                $path = $disk->putFileAs($directory, $file, $filename);
                abort_unless($path === $expectedPath, 500, 'Unable to store product description image.');

                $url = $diskName === 'public' ? '/storage/'.$path : $disk->url($path);

                return response()->json([
                    'url' => $url,
                    'path' => $path,
                    'temporary' => true,
                ])->header('Cache-Control', 'no-store, private');
            });
        } catch (MediaStorageBusyException) {
            abort(503, 'Editor media storage is busy. Retry shortly.', ['Retry-After' => '1']);
        }
    }
}
