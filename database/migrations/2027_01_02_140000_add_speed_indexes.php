<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gemessen auf MariaDB 10.5 mit 5,0 Mio. Aufrufen und 1,7 Mio. Seiten. Schreiben bleibt währenddessen möglich (LOCK=NONE);
     * geht das nicht, bricht der Befehl ab, statt die Tabelle zu sperren. Vorhandene Indizes werden übersprungen,
     * die großen lassen sich also schon vor dem Update bei laufender Website anlegen.
     */
    private const INDEXES = [
        'site_analytics' => [
            'site_analytics_country_ip_created_index' => ['country', 'ip', 'created_at'],   // ~180 MB, 45 s
        ],
        'wayback_pages' => [
            'wayback_pages_site_status_size_index' => ['site_id', 'status', 'size'],        // ~70 MB, 6 s
            'wayback_pages_site_host_index' => ['site_id', 'host'],                         // ~75 MB, 6 s
        ],
        'tracker_server_map_stats' => [
            'tracker_server_map_stats_map_name_index' => ['map_name'],                      // ~3 MB, unter 1 s
        ],
        // zusammen ~3 MB, unter 1 s
        'files' => [
            'files_lists_index' => ['status', 'category_id', 'family_id', 'map_type', 'game'],
            'files_status_created_at_index' => ['status', 'created_at'],
            'files_status_trending_index' => ['status', 'trending_score'],
            'files_status_rating_index' => ['status', 'average_rating', 'rating_count'],
            'files_featured_index' => ['is_featured', 'featured_at'],
        ],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            // Hält eine lange Abfrage die Tabelle fest, lieber abbrechen (der Deploy rollt zurück) als endlos warten
            DB::statement('SET SESSION lock_wait_timeout = 120');
        }
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_filter($indexes, fn ($name) => ! Schema::hasIndex($table, $name), ARRAY_FILTER_USE_KEY) as $name => $columns) {
                if (DB::getDriverName() === 'sqlite') {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
                } else {
                    DB::statement("ALTER TABLE `{$table}` ADD INDEX `{$name}` (`".implode('`, `', $columns).'`), ALGORITHM=INPLACE, LOCK=NONE');
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_filter(array_keys($indexes), fn ($name) => Schema::hasIndex($table, $name)) as $name) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
