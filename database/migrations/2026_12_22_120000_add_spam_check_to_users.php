<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('spam_score', 5, 1)->nullable()->index();
            $table->timestamp('spam_checked_at')->nullable();
            $table->json('spam_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['spam_score']);
            $table->dropColumn(['spam_score', 'spam_checked_at', 'spam_details']);
        });
    }
};
