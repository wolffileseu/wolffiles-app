<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Seit 16.02.2026 galten Uploads als "sauber", obwohl der Virenscanner ausgeschaltet war. Sie sind ungeprüft. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('files')->where('virus_scan_result', 'like', 'ClamAV not enabled%')->update([
            'virus_scanned' => false,
            'virus_clean' => null,
            'virus_scan_result' => null,
        ]);
    }

    public function down(): void
    {
        // Ungeprüfte Dateien werden nicht wieder für sauber erklärt
    }
};
