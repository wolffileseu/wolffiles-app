<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sup_messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')->constrained('sup_tickets')->cascadeOnDelete();

            // user | staff | guest | discord | email | system
            $table->string('author_type', 20);

            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('discord_user_id', 32)->nullable();
            $table->string('discord_username', 120)->nullable();
            $table->string('guest_email', 190)->nullable();
            // Anzeigename wenn kein User dahinter haengt
            $table->string('author_name', 120)->nullable();

            $table->longText('body');
            $table->longText('body_html')->nullable();

            // Interne Notiz -- geht NIE nach Discord oder per Mail raus
            $table->boolean('is_internal')->default(false);

            $table->string('source', 20)->default('web');

            // --- Loop-Schutz / Dedup ---
            $table->string('discord_message_id', 32)->nullable()->unique();
            $table->string('email_message_id', 255)->nullable();
            $table->string('email_in_reply_to', 255)->nullable();

            // pending | synced | failed | skipped
            $table->string('sync_status', 20)->default('pending');
            $table->text('sync_error')->nullable();
            $table->unsignedTinyInteger('sync_attempts')->default(0);

            $table->longText('raw_headers')->nullable();

            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['ticket_id', 'created_at']);
            $table->index(['sync_status', 'created_at']);
            $table->index('email_message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sup_messages');
    }
};
