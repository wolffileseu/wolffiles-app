<?php

use App\Services\AchievementService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Später von Hand zurück zu v2.1.85 oder älter: zuerst mit dem neuen Code „php artisan migrate:rollback --step=1“, dann den alten Stand holen.
 * Sonst vergibt der alte Befehl „veteran“ und „viral-file“ nach seinen eigenen Regeln, und das bleibt.
 */
return new class extends Migration
{
    private const COLUMNS = ['group', 'tier', 'is_secret'];

    public function up(): void
    {
        foreach (array_filter(self::COLUMNS, fn ($c) => ! Schema::hasColumn('badges', $c)) as $column) {
            Schema::table('badges', fn (Blueprint $t) => match ($column) {
                'group' => $t->string('group')->default('special'),
                'tier' => $t->unsignedTinyInteger('tier')->default(1),
                'is_secret' => $t->boolean('is_secret')->default(false),
            });
        }

        AchievementService::install(park: true);
    }

    /** Abzeichen und wer sie hat bleiben. Nur die Slugs, die der alte Code nach anderen Regeln vergibt, kommen außer Reichweite. */
    public function down(): void
    {
        foreach (AchievementService::PARKED_SLUGS as $slug) {
            if (DB::table('badges')->where('slug', AchievementService::PARKED.$slug)->exists()) {
                continue;
            }
            DB::table('badges')->where('slug', $slug)->update(['slug' => AchievementService::PARKED.$slug]);
        }
        foreach (array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('badges', $c)) as $column) {
            Schema::table('badges', fn (Blueprint $t) => $t->dropColumn($column));
        }
    }
};
