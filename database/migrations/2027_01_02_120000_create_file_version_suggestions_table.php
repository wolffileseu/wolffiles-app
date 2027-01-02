<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vermutete oder abgelehnte Versionen derselben Map; file_id ist immer die größere Nummer des Paars
        Schema::create('file_version_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained()->cascadeOnDelete();
            $table->foreignId('other_id')->constrained('files')->cascadeOnDelete();
            $table->boolean('by_uploader')->default(false);
            $table->timestamp('dismissed_at')->nullable();
            $table->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['file_id', 'other_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_version_suggestions');
    }
};
