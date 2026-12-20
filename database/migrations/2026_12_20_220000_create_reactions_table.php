<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reaktionen allgemein (Forum-Beiträge, News, Kommentare): polymorphe Tabelle `reactions`.
 * Übernimmt die Einträge aus forum_post_reactions (1.1.24) und entfernt diese Tabelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reactions', function (Blueprint $table) {
            $table->id();
            $table->morphs('reactable');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reaction', 16);
            $table->timestamps();
            $table->unique(['reactable_type', 'reactable_id', 'user_id', 'reaction'], 'reactions_unique');
        });

        if (Schema::hasTable('forum_post_reactions')) {
            DB::table('forum_post_reactions')->orderBy('id')->chunk(500, function ($rows) {
                DB::table('reactions')->insertOrIgnore($rows->map(fn ($r) => [
                    'reactable_type' => \App\Models\ForumPost::class,
                    'reactable_id' => $r->forum_post_id,
                    'user_id' => $r->user_id,
                    'reaction' => $r->reaction,
                    'created_at' => $r->created_at,
                    'updated_at' => $r->updated_at,
                ])->all());
            });
            Schema::drop('forum_post_reactions');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reactions');
    }
};
