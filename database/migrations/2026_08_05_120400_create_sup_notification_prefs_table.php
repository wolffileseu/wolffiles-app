<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pro Staff-User: welches Event ueber welchen Kanal
        Schema::create('sup_notification_prefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // ticket_created | ticket_assigned | user_replied | ticket_escalated | daily_digest
            $table->string('event', 50);
            // discord_dm | telegram | mail | panel
            $table->string('channel', 20);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'event', 'channel'], 'sup_prefs_unique');
        });

        // Welche Kategorien abonniert ein Staff-User
        Schema::create('sup_category_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('sup_categories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'category_id'], 'sup_catsub_unique');
        });

        // Ruhezeiten + Digest-Einstellungen pro Staff-User
        Schema::create('sup_staff_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->time('quiet_from')->nullable();
            $table->time('quiet_to')->nullable();
            $table->string('timezone', 60)->default('Europe/Luxembourg');
            $table->boolean('digest_enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sup_staff_settings');
        Schema::dropIfExists('sup_category_subscriptions');
        Schema::dropIfExists('sup_notification_prefs');
    }
};
