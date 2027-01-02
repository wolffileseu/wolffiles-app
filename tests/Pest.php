<?php

// Unit-Tests laufen ohne Laravel, Feature-Tests mit.
uses(PHPUnit\Framework\TestCase::class)->in('Unit');
uses(Tests\TestCase::class)->in('Feature');

/** Tabellen für Dateilisten in der SQLite im Speicher. */
function createFileTables(): void
{
    $schema = Illuminate\Support\Facades\Schema::getFacadeRoot();
    $schema->create('files', function (Illuminate\Database\Schema\Blueprint $t) {
        $t->id();
        foreach (['title', 'slug', 'version', 'map_name', 'file_name', 'file_path', 'game', 'original_author', 'description', 'map_type', 'youtube_id', 'released', 'file_extension', 'file_hash', 'mime_type', 'readme_content', 'readme_path', 'objectives', 'extracted_metadata', 'bsp_path', 'featured_label', 'mod_compatibility'] as $c) {
            $t->string($c)->nullable();
        }
        $t->string('status')->default('approved');
        foreach (['user_id', 'category_id', 'family_id', 'file_size'] as $c) {
            $t->unsignedBigInteger($c)->nullable();
        }
        foreach (['released_approx', 'readme_locked', 'is_featured'] as $c) {
            $t->boolean($c)->default(false);
        }
        $t->timestamp('featured_at')->nullable();
        $t->integer('trending_score')->default(0);
        $t->integer('rating_count')->default(0);
        $t->integer('download_count')->default(0);
        $t->decimal('average_rating')->default(0);
        $t->timestamp('published_at')->nullable();
        $t->timestamp('content_updated_at')->nullable();
        $t->timestamp('youtube_published_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    $schema->create('tags', fn ($t) => [$t->id(), $t->string('name'), $t->string('slug')]);
    $pivot = (new App\Models\File)->tags();
    $schema->create($pivot->getTable(), fn ($t) => [$t->integer($pivot->getForeignPivotKeyName()), $t->integer($pivot->getRelatedPivotKeyName()), $t->string('taggable_type')->nullable()]);
    $schema->create('categories', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->string('slug'), $t->integer('parent_id')->nullable(), $t->boolean('is_active')->default(true), $t->integer('sort_order')->default(0)]);
    $schema->create('file_screenshots', fn ($t) => [$t->id(), $t->integer('file_id'), $t->boolean('is_primary')->default(false), $t->integer('sort_order')->default(0), $t->string('path')->nullable(), $t->string('thumbnail_path')->nullable()]);
    (require database_path('migrations/2027_01_02_120000_create_file_version_suggestions_table.php'))->up();
}

/** Tabellen, die beim Löschen einer Datei mit aufgeräumt werden. */
function createFileRelationTables(): void
{
    foreach (['comments', 'ratings', 'favorites', 'downloads', 'file_versions'] as $table) {
        Illuminate\Support\Facades\Schema::create($table, fn ($t) => [$t->id(), $t->integer('file_id')->nullable(), $t->string('file_path')->nullable(), $t->integer('commentable_id')->nullable(), $t->string('commentable_type')->nullable(), $t->integer('parent_id')->nullable(), $t->timestamps(), $t->softDeletes()]);
    }
}

/** Sprachen mit eigenen Texten; die übrigen aus config/languages.php zeigen Englisch. */
function siteLocales(): array
{
    return array_map('basename', glob(lang_path('*'), GLOB_ONLYDIR));
}

/** Gültige Wegpunkt-Datei (Fassung 9): Punkte hintereinander, jeder mit dem nächsten verbunden. */
function wayFile(int $nodes = 3, string $saved = 'Sun May 31 01:42:41 2015'): string
{
    $out = pack('CVa32a232', 9, $nodes, $saved."\n", '').pack('g6', ...array_fill(0, 6, 0.0));
    for ($i = 0; $i < $nodes; $i++) {
        $out .= "\0".pack('g3', $i * 64, 0, 0).($i + 1 < $nodes ? "\x81\x82" : "\x80");
    }

    return $out;
}

function goalsFile(int $goals = 2): string
{
    return "global _MG =\n{\n".implode('', array_map(fn ($i) => "\tGoal_{$i} =\n\t{\n\t\tGoalType = \"ATTACK\",\n\t},\n", range(1, $goals)))."};\n";
}

/** Leerer Speicherordner nur für diesen Test, damit nichts in storage/app/omnibot landet. */
function omnibotStorage(array $files = []): string
{
    $root = sys_get_temp_dir().'/omnibot-test-'.bin2hex(random_bytes(6));
    foreach (['framework/views', 'framework/cache', 'logs', 'app/omnibot'] as $dir) {
        mkdir("{$root}/{$dir}", 0777, true);
    }
    app()->useStoragePath($root);
    foreach ($files as $path => $data) {
        is_dir(dirname("{$root}/app/omnibot/{$path}")) || mkdir(dirname("{$root}/app/omnibot/{$path}"), 0777, true);
        file_put_contents("{$root}/app/omnibot/{$path}", $data);
    }
    test()->beforeApplicationDestroyed(fn () => Illuminate\Support\Facades\File::deleteDirectory($root));

    return $root.'/app/omnibot';
}
