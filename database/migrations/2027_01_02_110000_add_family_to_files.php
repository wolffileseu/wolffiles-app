<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            // Versionen derselben Map: Nummer der neuesten Datei (die trägt ihre eigene), leer = keine weitere Version
            $table->unsignedBigInteger('family_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropIndex(['family_id']);
            $table->dropColumn('family_id');
        });
    }
};
