<?php

use Illuminate\Support\Facades\Schema;

it('adds the speed indexes once and takes them away again', function () {
    createFileTables();
    Schema::create('site_analytics', fn ($t) => [$t->id(), $t->string('country'), $t->string('ip'), $t->timestamp('created_at')]);
    Schema::create('wayback_pages', fn ($t) => [$t->id(), $t->integer('site_id'), $t->string('host'), $t->string('status'), $t->integer('size')]);
    Schema::create('tracker_server_map_stats', fn ($t) => [$t->id(), $t->string('map_name')]);
    Schema::table('wayback_pages', fn ($t) => $t->index(['site_id', 'host'], 'wayback_pages_site_host_index')); // schon von Hand angelegt
    $migration = require database_path('migrations/2027_01_02_140000_add_speed_indexes.php');
    $migration->up();
    expect(Schema::hasIndex('files', 'files_lists_index'))->toBeTrue()->and(Schema::hasIndex('site_analytics', ['country', 'ip', 'created_at']))->toBeTrue();
    $migration->up();
    $migration->down();
    expect(Schema::hasIndex('files', 'files_lists_index'))->toBeFalse()->and(Schema::hasIndex('wayback_pages', 'wayback_pages_site_host_index'))->toBeFalse();
});
