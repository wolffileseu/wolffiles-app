<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wayback_sites', function (Blueprint $table) {
            // mod | clan | mapping | community | server | other – siehe SiteClassifier::CATEGORIES
            $table->string('category', 20)->nullable()->after('title')->index();
        });
        Schema::table('wayback_candidates', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('domain');
        });
    }

    public function down(): void
    {
        Schema::table('wayback_sites', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn('category');
        });
        Schema::table('wayback_candidates', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
