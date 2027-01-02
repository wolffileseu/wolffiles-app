<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $name = $table->string('name', 80);
            // Mit der üblichen Sortierung wären alle Emojis gleich und damit viele Namen „doppelt“
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $name->collation('utf8mb4_bin');
            }
            $table->string('description', 500)->nullable();
            $table->string('visibility', 10)->default('private');
            $table->string('token', 32)->unique();
            $table->foreignId('cover_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('file_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_list_id')->constrained()->cascadeOnDelete();
            // Leer, sobald die Datei gelöscht ist: der Platz bleibt als „nicht mehr verfügbar“ stehen
            $table->foreignId('file_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['file_list_id', 'file_id']);
            $table->index(['file_list_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_list_items');
        Schema::dropIfExists('file_lists');
    }
};
