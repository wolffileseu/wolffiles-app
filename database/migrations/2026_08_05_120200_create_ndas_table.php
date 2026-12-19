<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ndas', function (Blueprint $table) {
            $table->id();

            $table->foreignId('nda_invitation_id')->nullable()->constrained('nda_invitations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('nda_template_id')->nullable()->constrained('nda_templates')->nullOnDelete();
            $table->unsignedInteger('template_version')->nullable();
            $table->string('locale', 5);

            // Angaben der unterzeichnenden Person
            $table->string('volunteer_name');
            $table->string('volunteer_username')->nullable();
            $table->string('volunteer_email');
            $table->string('volunteer_discord')->nullable();
            $table->date('volunteer_birthdate')->nullable();
            $table->string('volunteer_country', 100)->nullable();

            // Konditionen zum Zeitpunkt der Unterschrift
            $table->string('role_name');
            $table->json('role_names')->nullable();
            $table->json('permissions')->nullable();
            $table->decimal('penalty_amount', 10, 2);
            $table->unsignedSmallInteger('log_retention_months');
            $table->string('authoritative_language', 20);

            // Unveraenderlicher Snapshot des tatsaechlich akzeptierten Wortlauts
            $table->longText('rendered_body');
            $table->char('document_hash', 64)->index();

            $table->json('confirmations')->nullable();
            $table->timestamp('signed_at');
            $table->string('signed_ip', 45)->nullable();
            $table->string('signed_user_agent', 512)->nullable();

            $table->string('pdf_path')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revoked_reason')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ndas');
    }
};
