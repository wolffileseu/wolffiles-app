<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Änderungen am Handbuch; die Originale liegen in resources/handbook. Die neueste Zeile gilt.
        Schema::create('handbook_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('chapter', 60);
            $table->string('locale', 5);
            $table->string('kind', 10); // original, edit, reset
            $table->mediumText('body');
            $table->char('base_hash', 40); // Original, auf dem die Änderung beruht
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['chapter', 'locale', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handbook_revisions');
    }
};
