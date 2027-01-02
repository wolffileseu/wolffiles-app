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
        foreach (['title', 'slug', 'version', 'map_name', 'file_name', 'file_path', 'game', 'original_author', 'description', 'map_type', 'youtube_id', 'released'] as $c) {
            $t->string($c)->nullable();
        }
        $t->string('status')->default('approved');
        foreach (['user_id', 'category_id', 'family_id', 'file_size'] as $c) {
            $t->unsignedBigInteger($c)->nullable();
        }
        $t->boolean('released_approx')->default(false);
        $t->integer('download_count')->default(0);
        $t->decimal('average_rating')->default(0);
        $t->timestamp('published_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    $schema->create('tags', fn ($t) => [$t->id(), $t->string('name'), $t->string('slug')]);
    $pivot = (new App\Models\File)->tags();
    $schema->create($pivot->getTable(), fn ($t) => [$t->integer($pivot->getForeignPivotKeyName()), $t->integer($pivot->getRelatedPivotKeyName()), $t->string('taggable_type')->nullable()]);
    $schema->create('categories', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->string('slug'), $t->integer('parent_id')->nullable(), $t->boolean('is_active')->default(true), $t->integer('sort_order')->default(0)]);
    $schema->create('file_screenshots', fn ($t) => [$t->id(), $t->integer('file_id'), $t->boolean('is_primary')->default(false), $t->integer('sort_order')->default(0)]);
}
