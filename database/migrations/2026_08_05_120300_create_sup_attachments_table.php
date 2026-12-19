<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sup_attachments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')->constrained('sup_tickets')->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()
                ->constrained('sup_messages')->cascadeOnDelete();

            $table->string('disk', 30)->default('s3');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('checksum', 64)->nullable();

            $table->foreignId('uploaded_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('source', 20)->default('web');

            $table->timestamps();

            $table->index('ticket_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sup_attachments');
    }
};
