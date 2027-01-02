<?php

namespace App\Console\Commands;

use App\Services\SitemapBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SitemapBuild extends Command
{
    protected $signature = 'sitemap:build';

    protected $description = 'Sitemap für Suchmaschinen neu bauen';

    public function handle(SitemapBuilder $builder): int
    {
        $lock = Cache::lock('sitemap:build', 300);
        if (! $lock->get()) {
            $this->info('Wird gerade schon gebaut.');

            return self::SUCCESS;
        }
        try {
            foreach ($builder->build() as $part => $count) {
                $this->line("{$part}: {$count}");
            }
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
