<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wayback_sites', function (Blueprint $table) {
            $table->id();
            $table->string('domain')->unique();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('source', 20)->default('archive.org');
            $table->date('snapshot_from')->nullable();
            $table->date('snapshot_to')->nullable();
            $table->boolean('include_subdomains')->default(true);
            $table->string('status', 20)->default('queued')->index();
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('pages_total')->default(0);
            $table->unsignedInteger('pages_done')->default(0);
            $table->unsignedInteger('pages_failed')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->string('first_capture', 14)->nullable();
            $table->string('last_capture', 14)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('crawled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('wayback_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('wayback_sites')->cascadeOnDelete();
            $table->char('url_hash', 40);
            $table->string('host');
            $table->text('path');
            $table->text('original');
            $table->string('timestamp', 14);
            $table->string('mime', 120)->nullable();
            $table->string('digest', 40)->nullable();
            $table->string('s3_key')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('title', 300)->nullable();
            $table->string('status', 12)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 300)->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'url_hash']);
            $table->index('url_hash');
            $table->index(['site_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wayback_pages');
        Schema::dropIfExists('wayback_sites');
    }
};
