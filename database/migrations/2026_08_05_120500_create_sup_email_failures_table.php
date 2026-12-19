<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nicht zuordenbare eingehende Mails -- werden NIE weggeworfen,
        // sondern landen hier zur manuellen Zuordnung im Panel.
        Schema::create('sup_email_failures', function (Blueprint $table) {
            $table->id();
            $table->string('from_address', 190)->nullable();
            $table->string('subject', 255)->nullable();
            $table->string('message_id', 255)->nullable();
            $table->string('reason', 120);
            $table->longText('raw_mime')->nullable();
            $table->foreignId('ticket_id')->nullable()
                ->constrained('sup_tickets')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index('resolved_at');
            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sup_email_failures');
    }
};
