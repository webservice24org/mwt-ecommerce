<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

trait UsesCommittedCacheDatabase
{
    protected function setUpCommittedCacheDatabase(): void
    {
        // Cache tests must use real committed data, not RefreshDatabase's outer transaction.
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame('sqlite', config('database.connections.sqlite.driver'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('cache.storefront_store'));
        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame(0, $connection->transactionLevel());
        $this->assertFalse($connection->getSchemaBuilder()->hasTable('migrations'));
        $this->assertSame(0, Artisan::call('migrate'));
        $this->assertSame(0, $connection->transactionLevel());
    }
}
