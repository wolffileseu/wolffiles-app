<?php

namespace Database\Seeders;

use App\Services\AchievementService;
use Illuminate\Database\Seeder;

/** Legt fehlende Abzeichen an (auch „Secret Agent“); die Liste steht im AchievementService. */
class SecretAgentBadgeSeeder extends Seeder
{
    public function run(): void
    {
        AchievementService::install();
    }
}
