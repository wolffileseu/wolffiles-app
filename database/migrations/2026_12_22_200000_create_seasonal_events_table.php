<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seasonal_events', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('yearly')->default(true);
            $table->string('effect', 20)->default('confetti');
            $table->unsignedTinyInteger('intensity')->default(2);
            $table->string('logo', 20)->nullable();
            $table->json('messages')->nullable();
            $table->string('link_url')->nullable();
            $table->string('audience', 10)->default('all');
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seasonal_events');
    }
};
