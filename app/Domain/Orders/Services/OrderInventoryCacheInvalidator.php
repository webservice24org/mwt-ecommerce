<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Support\Cache\DurableCacheEpoch;

final class OrderInventoryCacheInvalidator
{
    /**
     * Rotate once per successful tracked-stock action in the order transaction.
     */
    public static function schedule(): void
    {
        app(DurableCacheEpoch::class)->rotate('catalog');
    }
}
