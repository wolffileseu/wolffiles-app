<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * site_stats wurde auf Produktion von Hand angelegt und fehlte im Repo.
 * Ohne die Tabelle wirft jede Seite (Layout + TrackUserActivity) einen 500er.
 * Auf Produktion existiert sie bereits -> hier passiert dann nichts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_stats')) {
            return;
        }

        Schema::create('site_stats', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();
        });

        DB::table('site_stats')->insert([
            ['key' => 'total_pageviews', 'value' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'total_visitors',  'value' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        // Bewusst leer: auf Produktion enthält die Tabelle echte Zähler.
    }
};
