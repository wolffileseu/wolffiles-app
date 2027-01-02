<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sprache des Haupttexts. Bisher galt jeder Haupttext als Deutsch, auch die englischen.
        Schema::table('wiki_articles', fn (Blueprint $t) => $t->string('locale', 8)->default('en')->after('namespace'));
        Schema::table('wiki_article_translations', fn (Blueprint $t) => $t->text('excerpt')->nullable()->after('title'));
        Schema::table('wiki_categories', fn (Blueprint $t) => $t->json('description_translations')->nullable()->after('name_translations'));
        Schema::table('wiki_media', fn (Blueprint $t) => $t->string('hash', 40)->nullable()->after('file_size'));
        // Bisher stand in den Revisionen nur das fertige HTML; daraus ließ sich nichts wiederherstellen.
        Schema::table('wiki_revisions', function (Blueprint $t) {
            $t->string('locale', 8)->nullable()->after('user_id');
            $t->longText('wikitext')->nullable()->after('content');
        });

        // Änderungen von Besuchern an veröffentlichten Artikeln: warten hier, der Artikel bleibt online.
        Schema::create('wiki_edits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('wiki_article_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('locale', 8);
            $t->string('title');
            $t->longText('wikitext');
            $t->unsignedBigInteger('wiki_category_id')->nullable();
            $t->string('change_summary')->nullable();
            $t->string('status', 16)->default('pending')->index(); // pending, approved, rejected
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamps();
        });

        // Ein Lauf von wiki:import mit dem Stand davor, für --undo
        Schema::create('wiki_import_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('dir');
            $t->longText('snapshot');
            $t->timestamp('undone_at')->nullable();
            $t->timestamps();
        });

        foreach (DB::table('wiki_articles')->get(['id', 'title', 'content', 'wikitext', 'user_id', 'updated_at']) as $a) {
            // Über die Website eingereichte Artikel hatten ihren Text nur in content
            $text = filled($a->wikitext) ? $a->wikitext : (string) $a->content;
            $locale = self::isEnglish($text) ? 'en' : 'de';
            $rows = DB::table('wiki_article_translations')->where('wiki_article_id', $a->id)->get(['id', 'locale', 'updated_at'])->keyBy('locale');
            if ($locale === 'en' && isset($rows['en'])) {
                $locale = 'de';
            }
            if (isset($rows['de']) && $locale === 'en') {
                DB::table('wiki_article_translations')->where('id', $rows['de']->id)->update(['locale' => 'en']);
                DB::table('wiki_links')->where('from_article_id', $a->id)->update(['locale' => 'en']);
            } elseif (! isset($rows[$locale])) {
                DB::table('wiki_article_translations')->insert(['wiki_article_id' => $a->id, 'locale' => $locale, 'title' => $a->title,
                    'wikitext' => $text, 'updated_by' => $a->user_id, 'created_at' => $a->updated_at, 'updated_at' => $a->updated_at]);
            }
            // Englisch ist die Hauptsprache: gibt es den Text schon, wird er der Haupttext; der deutsche bleibt als zweite Sprache
            $english = $locale === 'de' && isset($rows['en'])
                ? DB::table('wiki_article_translations')->where('id', $rows['en']->id)->whereNotNull('wikitext')->first(['title', 'wikitext', 'content_html'])
                : null;
            DB::table('wiki_articles')->where('id', $a->id)->update([
                'locale' => $english ? 'en' : $locale,
                'wikitext' => $english->wikitext ?? $text,
                'title' => $english->title ?? $a->title,
                'content' => $english->content_html ?? $a->content,
                // Jeder Aufruf hat updated_at mitgezählt; das echte Datum steht beim Text
                'updated_at' => $rows->max('updated_at') ?? $a->updated_at,
            ]);
        }

        // Fertiges HTML neu erzeugen, sobald die Seite das nächste Mal geöffnet wird
        DB::table('wiki_article_translations')->update(['content_html' => null]);
        DB::table('wiki_talk_messages')->update(['content_html' => null]);
    }

    public function down(): void
    {
        foreach (DB::table('wiki_articles')->where('locale', 'en')->pluck('id') as $id) {
            if (! DB::table('wiki_article_translations')->where('wiki_article_id', $id)->where('locale', 'de')->exists()) {
                DB::table('wiki_article_translations')->where('wiki_article_id', $id)->where('locale', 'en')->update(['locale' => 'de']);
            }
        }
        Schema::dropIfExists('wiki_import_runs');
        Schema::dropIfExists('wiki_edits');
        Schema::table('wiki_revisions', fn (Blueprint $t) => $t->dropColumn(['locale', 'wikitext']));
        Schema::table('wiki_media', fn (Blueprint $t) => $t->dropColumn('hash'));
        Schema::table('wiki_categories', fn (Blueprint $t) => $t->dropColumn('description_translations'));
        Schema::table('wiki_article_translations', fn (Blueprint $t) => $t->dropColumn('excerpt'));
        Schema::table('wiki_articles', fn (Blueprint $t) => $t->dropColumn('locale'));
    }

    private static function isEnglish(string $text): bool
    {
        $count = fn (string $words) => preg_match_all('/\b(?:'.$words.')\b/iu', $text);

        return $count('the|and|you|is|of|to|with|are|this|that') > $count('der|die|das|und|ist|nicht|mit|du|ein|eine|von|für');
    }
};
