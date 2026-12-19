<?php

namespace App\Console\Commands;

use App\Services\Analytics\SiteAnalyticsReport;
use Illuminate\Console\Command;

/**
 * Berechnet die Berichte der Admin-Seite "Analytics" im Hintergrund vor,
 * damit die Seite nur noch aus dem Cache liest.
 */
class AnalyticsWarm extends Command
{
    protected $signature = 'analytics:warm {--period=* : 1, 7, 30, 90 oder all (Standard: alle)}';

    protected $description = 'Analytics-Berichte (Admin) vorberechnen';

    public function handle(): int
    {
        $periods = $this->option('period') ?: SiteAnalyticsReport::PERIODS;

        foreach ($periods as $period) {
            if (! in_array($period, SiteAnalyticsReport::PERIODS, true)) {
                $this->error("Unbekannter Zeitraum: $period");

                return self::INVALID;
            }
            $t = microtime(true);
            SiteAnalyticsReport::refresh($period);
            $this->info(sprintf('Zeitraum %s: %.1f s', $period, microtime(true) - $t));
        }

        return self::SUCCESS;
    }
}
