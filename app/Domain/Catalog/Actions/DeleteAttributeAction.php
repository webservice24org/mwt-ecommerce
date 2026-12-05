<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Models\ProductAttribute;
use App\Support\Cache\DurableCacheEpoch;
use Illuminate\Validation\ValidationException;

final class DeleteAttributeAction
{
    public function execute(
        ProductAttribute $attribute,
    ): void {
        app(DurableCacheEpoch::class)->catalogMutation(
            static function () use (
                $attribute,
            ): void {
                $isInUse = $attribute
                    ->values()
                    ->whereHas('variants')
                    ->exists();

                if ($isInUse) {
                    throw ValidationException::withMessages([
                        'attribute' => 'This attribute is used by one or more product variants and cannot be deleted.',
                    ]);
                }

                $attribute->delete();
            },
        );

    }
}
