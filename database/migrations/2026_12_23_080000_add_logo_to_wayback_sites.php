<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wayback_sites', function (Blueprint $table) {
            // archivierte Bilddatei (wayback_pages.id) als Logo; null = automatisch raten
            $table->unsignedBigInteger('logo_page_id')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('wayback_sites', function (Blueprint $table) {
            $table->dropColumn('logo_page_id');
        });
    }
};
