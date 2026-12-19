<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * readme_path:   aus welcher Datei im Archiv readme_content stammt
 * readme_locked: vom Uploader/Admin ausgewählt -> Analyse-Job überschreibt nicht mehr
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            if (! Schema::hasColumn('files', 'readme_path')) {
                $table->string('readme_path', 500)->nullable()->after('readme_content');
            }
            if (! Schema::hasColumn('files', 'readme_locked')) {
                $table->boolean('readme_locked')->default(false)->after('readme_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropColumn(['readme_path', 'readme_locked']);
        });
    }
};
