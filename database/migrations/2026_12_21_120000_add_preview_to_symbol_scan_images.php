<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Große Vorschau (bis 800 px) für die Symbol-Prüfung; nur über eine Admin-Route abrufbar. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('symbol_scan_images', 'preview')) {
            DB::statement('ALTER TABLE symbol_scan_images ADD preview MEDIUMBLOB NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('symbol_scan_images', 'preview')) {
            DB::statement('ALTER TABLE symbol_scan_images DROP COLUMN preview');
        }
    }
};
