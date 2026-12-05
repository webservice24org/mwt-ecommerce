<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();
        $connection->getSchemaBuilder()->create('storefront_cache_epochs', function (Blueprint $table): void {
            $table->string('domain', 32)->primary();
            $table->string('token', 32);
            $table->unsignedBigInteger('version')->default(1);
        });

        foreach (['catalog', 'seo', 'sitemap'] as $domain) {
            $connection->table('storefront_cache_epochs')->insert([
                'domain' => $domain,
                'token' => bin2hex(random_bytes(16)),
            ]);
        }
    }

    public function down(): void
    {
        DB::connection()->getSchemaBuilder()->dropIfExists('storefront_cache_epochs');
    }
};
