<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * site_analytics und knowledge_base wurden auf Produktion von Hand angelegt.
 * Struktur 1:1 von Produktion übernommen (Stand 2026-12-19). Existieren die
 * Tabellen bereits, passiert nichts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_analytics')) {
            Schema::create('site_analytics', function (Blueprint $table) {
                $table->id();
                $table->string('ip', 45)->index();
                $table->string('country', 2)->nullable()->index();
                $table->string('path', 500)->index();
                $table->string('referrer', 500)->nullable();
                $table->string('utm_source', 100)->nullable();
                $table->string('utm_medium', 100)->nullable();
                $table->string('utm_campaign', 100)->nullable();
                $table->string('utm_content', 100)->nullable();
                $table->string('browser', 100)->nullable();
                $table->string('os', 50)->nullable();
                $table->string('device', 20)->nullable();
                $table->string('locale', 5)->nullable();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->boolean('is_unique_today')->default(false);
                $table->timestamp('created_at')->useCurrent();

                $table->index(['created_at', 'is_unique_today'], 'idx_created_unique');
                $table->index(['created_at', 'country'], 'idx_created_country');
                $table->index(['created_at', 'path'], 'idx_created_path');
                $table->rawIndex('`created_at`, `referrer`(100)', 'idx_created_referrer');
                $table->index(['created_at', 'browser'], 'idx_created_browser');
                $table->index(['created_at', 'device'], 'idx_created_device');
                $table->index(['created_at', 'locale'], 'idx_created_locale');
            });
        }

        if (! Schema::hasTable('knowledge_base')) {
            Schema::create('knowledge_base', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('slug')->unique();
                $table->string('category')->index();
                $table->string('icon', 10)->default('?');
                $table->longText('content');
                $table->boolean('is_pinned')->default(false);
                $table->integer('sort_order')->default(0);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Bewusst leer: auf Produktion enthalten die Tabellen echte Daten.
    }
};
