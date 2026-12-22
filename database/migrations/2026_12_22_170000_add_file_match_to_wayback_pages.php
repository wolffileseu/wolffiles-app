<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wayback_pages', function (Blueprint $table) {
            $table->char('sha256', 64)->nullable()->index()->after('digest');
            $table->unsignedBigInteger('file_id')->nullable()->index()->after('sha256');
        });
        Schema::table('wayback_sites', function (Blueprint $table) {
            $table->unsignedBigInteger('import_category_id')->nullable()->after('include_subdomains');
            $table->boolean('import_files')->default(true)->after('import_category_id');
        });
    }

    public function down(): void
    {
        Schema::table('wayback_pages', function (Blueprint $table) {
            $table->dropColumn(['sha256', 'file_id']);
        });
        Schema::table('wayback_sites', function (Blueprint $table) {
            $table->dropColumn(['import_category_id', 'import_files']);
        });
    }
};
