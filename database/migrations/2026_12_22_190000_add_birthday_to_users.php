<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nur Tag und Monat, kein Jahr (Datenschutz)
            $table->unsignedTinyInteger('birthday_day')->nullable();
            $table->unsignedTinyInteger('birthday_month')->nullable();
            $table->index(['birthday_month', 'birthday_day']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['birthday_month', 'birthday_day']);
            $table->dropColumn(['birthday_day', 'birthday_month']);
        });
    }
};
