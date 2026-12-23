<?php

namespace App\Console\Commands;

use App\Support\ClamAv;
use Illuminate\Console\Command;

class ClamAvUpdate extends Command
{
    protected $signature = 'clamav:update';

    protected $description = 'Virensignaturen von ClamAV in die eigene Datenbank (storage/app/clamav-db) laden';

    public function handle(): int
    {
        $conf = ClamAv::configFile();
        exec('freshclam --config-file=' . escapeshellarg($conf) . ' 2>&1', $out, $code);
        $tail = implode("\n", array_slice($out, -6));
        $this->line($tail);
        if ($code !== 0 && $code !== 1) {
            $this->error('freshclam fehlgeschlagen (Code ' . $code . ')');

            return self::FAILURE;
        }
        exec('clamscan' . ClamAv::dbArg() . ' --version 2>&1', $v);
        $this->info(trim($v[0] ?? ''));

        return self::SUCCESS;
    }
}
