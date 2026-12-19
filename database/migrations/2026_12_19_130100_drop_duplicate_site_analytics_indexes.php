<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Auf Produktion hat site_analytics (21 Mio. Zeilen, ein INSERT pro Seitenaufruf)
 * doppelte Indizes. Sie bremsen jeden Insert und kosten Platz:
 *   site_analytics_created_at_country_index = idx_created_country
 *   site_analytics_created_at_path_index    = idx_created_path
 *   site_analytics_created_at_index         ist Präfix aller idx_created_*-Indizes
 */
return new class extends Migration
{
    private array $duplicates = [
        'site_analytics_created_at_country_index',
        'site_analytics_created_at_path_index',
        'site_analytics_created_at_index',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('site_analytics') || ! Schema::hasIndex('site_analytics', 'idx_created_unique')) {
            return;
        }

        foreach ($this->duplicates as $index) {
            if (Schema::hasIndex('site_analytics', $index)) {
                Schema::table('site_analytics', fn (Blueprint $t) => $t->dropIndex($index));
            }
        }
    }

    public function down(): void
    {
        Schema::table('site_analytics', function (Blueprint $t) {
            $t->index('created_at', 'site_analytics_created_at_index');
            $t->index(['created_at', 'country'], 'site_analytics_created_at_country_index');
            $t->index(['created_at', 'path'], 'site_analytics_created_at_path_index');
        });
    }
};
