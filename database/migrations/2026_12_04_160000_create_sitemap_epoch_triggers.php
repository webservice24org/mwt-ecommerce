<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = ['products', 'categories', 'brands', 'pages', 'seo_meta', 'seo_settings'];

    private const EVENTS = ['INSERT', 'UPDATE', 'DELETE'];

    public function up(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            throw new RuntimeException('Unsupported sitemap epoch trigger database.');
        }

        foreach (['storefront_cache_epochs', ...self::TABLES] as $table) {
            if (! $connection->getSchemaBuilder()->hasTable($table)) {
                throw new RuntimeException('Missing sitemap epoch trigger dependency.');
            }
        }

        if ($connection->table('storefront_cache_epochs')->where('domain', 'sitemap')->count() !== 1) {
            throw new RuntimeException('Missing sitemap epoch.');
        }

        $created = [];
        try {
            foreach (self::TABLES as $table) {
                foreach (self::EVENTS as $event) {
                    $name = $this->name($table, $event);
                    $body = $driver === 'sqlite'
                        ? "SELECT CASE WHEN NOT EXISTS (SELECT 1 FROM storefront_cache_epochs WHERE domain = 'sitemap') THEN RAISE(ABORT, 'Missing sitemap epoch') END; UPDATE storefront_cache_epochs SET token = lower(hex(randomblob(16))), version = CASE WHEN version >= 9223372036854775807 THEN 1 ELSE version + 1 END WHERE domain = 'sitemap';"
                        : "UPDATE storefront_cache_epochs SET token = LOWER(REPLACE(UUID(), '-', '')), version = CASE WHEN version >= 9223372036854775807 THEN 1 ELSE version + 1 END WHERE domain = 'sitemap'; IF ROW_COUNT() <> 1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Missing sitemap epoch'; END IF;";
                    $connection->unprepared("CREATE TRIGGER {$name} AFTER {$event} ON {$table} FOR EACH ROW BEGIN {$body} END");
                    $created[] = $name;
                }
            }
        } catch (Throwable $exception) {
            // MariaDB trigger DDL is not transactional. Only remove triggers created by this attempt.
            foreach (array_reverse($created) as $name) {
                $connection->unprepared("DROP TRIGGER IF EXISTS {$name}");
            }

            throw $exception;
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (self::EVENTS as $event) {
                $name = $this->name($table, $event);
                DB::connection()->unprepared("DROP TRIGGER IF EXISTS {$name}");
            }
        }
    }

    private function name(string $table, string $event): string
    {
        return 'mwt_sitemap_epoch_'.$table.'_'.strtolower($event);
    }
};
