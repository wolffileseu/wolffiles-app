<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sup_tickets', function (Blueprint $table) {
            $table->id();

            // WF-1042 -- wird im Model nach dem Insert aus der id gesetzt
            $table->string('public_id', 20)->nullable()->unique();
            $table->unsignedInteger('ticket_number')->nullable()->unique();

            $table->foreignId('category_id')->nullable()
                ->constrained('sup_categories')->nullOnDelete();

            $table->string('subject', 255);

            $table->string('status', 20)->default('new');
            $table->string('priority', 20)->default('normal');

            // Woher kam das Ticket, und wohin geht die Antwort per Default
            $table->string('source', 20)->default('web');
            $table->string('reply_channel', 20)->default('web');

            // --- Absender: genau einer der drei Bloecke ist gesetzt ---
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->string('guest_name', 120)->nullable();
            $table->string('guest_email', 190)->nullable();
            $table->string('guest_token', 64)->nullable();
            $table->timestamp('guest_verified_at')->nullable();

            $table->string('discord_user_id', 32)->nullable();
            $table->string('discord_username', 120)->nullable();

            $table->foreignId('assignee_id')->nullable()
                ->constrained('users')->nullOnDelete();

            // --- Discord-Verknuepfung ---
            $table->string('discord_thread_id', 32)->nullable()->unique();
            // Embed im Staff-Channel, wird beim Uebernehmen editiert statt neu gepostet
            $table->string('discord_alert_message_id', 32)->nullable();

            // --- E-Mail-Threading ---
            // Message-ID unserer ersten ausgehenden Mail (RFC-Anker)
            $table->string('email_message_id', 255)->nullable();

            // --- Zeitstempel / SLA ---
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('last_staff_reply_at')->nullable();
            $table->timestamp('last_user_reply_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            // verhindert doppelte Eskalations-Alerts
            $table->timestamp('escalated_at')->nullable();
            // Vorwarnung vor Auto-Close
            $table->timestamp('autoclose_warned_at')->nullable();

            $table->string('locale', 5)->default('en');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->json('meta')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'last_activity_at']);
            $table->index(['assignee_id', 'status']);
            $table->index(['category_id', 'status']);
            $table->index('guest_email');
            $table->index('discord_user_id');
            $table->index('guest_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sup_tickets');
    }
};
