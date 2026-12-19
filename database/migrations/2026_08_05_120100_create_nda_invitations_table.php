<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nda_invitations', function (Blueprint $table) {
            $table->id();

            // Nur der Hash wird gespeichert - der Klartext-Token existiert
            // ausschliesslich einmalig im Admin-Panel direkt nach der Erstellung.
            $table->char('token_hash', 64)->unique();

            $table->foreignId('nda_template_id')->nullable()->constrained('nda_templates')->nullOnDelete();
            $table->string('locale', 5)->default('de');

            $table->string('role_name');
            $table->json('role_names')->nullable();
            $table->json('permissions')->nullable();

            $table->decimal('penalty_amount', 10, 2)->default(500);
            $table->unsignedSmallInteger('log_retention_months')->default(12);
            $table->string('authoritative_language', 20)->default('de');

            $table->string('recipient_label')->nullable();
            $table->string('recipient_email')->nullable();
            $table->text('note')->nullable();

            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['used_at', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nda_invitations');
    }
};
