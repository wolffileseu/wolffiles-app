<?php

use App\Filament\Concerns\KeepsScanResult;
use App\Models\File;
use App\Support\ClamAv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

function scanForm(): object
{
    return new class
    {
        use KeepsScanResult;

        public function open(array $data): void
        {
            $this->mutateFormDataBeforeFill($data);
        }

        public function save(array $data): array
        {
            return $this->mutateFormDataBeforeSave($data);
        }
    };
}

it('does not turn "not scanned" into a virus when the form is saved', function () {
    $form = scanForm();
    $form->open(['title' => 'A', 'virus_clean' => null, 'virus_scan_result' => null]);

    expect($form->save(['title' => 'B', 'virus_clean' => false, 'virus_scan_result' => null]))->toBe(['title' => 'B'])
        ->and($form->save(['virus_clean' => true, 'virus_scan_result' => 'Von Hand geprüft']))->toBe(['virus_clean' => true, 'virus_scan_result' => 'Von Hand geprüft']);
    $form->open(['virus_clean' => true, 'virus_scan_result' => 'Clean']);
    expect($form->save(['virus_clean' => false, 'virus_scan_result' => 'Clean']))->toBe(['virus_clean' => false]);
});

function scanFiles(array $rows): void
{
    createFileTables();
    Schema::table('files', function ($t) {
        foreach (['virus_scanned' => 'boolean', 'virus_clean' => 'boolean', 'virus_scan_result' => 'string', 'file_size' => 'integer', 'rejection_reason' => 'string'] as $name => $type) {
            Schema::hasColumn('files', $name) || $t->{$type}($name)->nullable();
        }
    });
    config(['services.clamav.enabled' => true]);
    Storage::fake('s3');
    foreach ($rows as $id => $row) {
        DB::table('files')->insert($row + ['id' => $id, 'title' => "F{$id}", 'slug' => "f{$id}", 'file_name' => "{$id}.pk3", 'file_path' => "files/{$id}.pk3", 'status' => 'pending', 'virus_scanned' => false, 'virus_scan_result' => ClamAv::WAITING]);
        ($row['file_path'] ?? '') === 'files/fehlt.pk3' || Storage::disk('s3')->put("files/{$id}.pk3", $row['title'] ?? 'ok');
    }
}

/** clamscan, das Dateien mit dem Inhalt VIRUS meldet; $code erzwingt einen Abbruch. */
function fakeClamscan(int $code = 0): void
{
    $dir = sys_get_temp_dir() . '/clam-' . getmypid() . '-' . $code;
    @mkdir($dir);
    file_put_contents("{$dir}/clamscan", "#!/bin/bash\n[ \"\${@: -1}\" = --version ] && { echo Test; exit 0; }\n"
        . ($code ? "exit {$code}\n" : "for f in \"\${@: -1}\"/*; do grep -q VIRUS \"\$f\" && { echo \"\$f: Eicar-Test FOUND\"; r=1; }; done; exit \${r:-0}\n"));
    chmod("{$dir}/clamscan", 0755);
    putenv("PATH={$dir}:" . preg_replace('#[^:]*/clam-[^:]*:#', '', (string) getenv('PATH')));
}

it('scans new uploads, rejects a find and leaves the others alone', function () {
    fakeClamscan();
    scanFiles([1 => [], 2 => ['title' => 'VIRUS'], 3 => ['title' => 'VIRUS', 'status' => 'approved'], 4 => ['virus_scan_result' => null]]);

    $this->artisan('wolffiles:virus-scan --new')->assertExitCode(2);

    $f = DB::table('files')->get()->keyBy('id');
    expect($f[1]->virus_scan_result)->toBe('Clean')->and((bool) $f[1]->virus_clean)->toBeTrue()->and($f[1]->status)->toBe('pending')
        ->and($f[2]->status)->toBe('rejected')->and($f[2]->rejection_reason)->toBe('Virus detected: Eicar-Test')->and((bool) $f[2]->virus_clean)->toBeFalse()
        ->and($f[3]->status)->toBe('rejected')
        ->and((bool) $f[4]->virus_scanned)->toBeFalse();
});

it('only marks a find in a file that was public before', function () {
    fakeClamscan();
    scanFiles([1 => ['title' => 'VIRUS', 'status' => 'approved', 'virus_scan_result' => null]]);

    $this->artisan('wolffiles:virus-scan')->assertExitCode(2);

    $f = DB::table('files')->first();
    expect($f->status)->toBe('approved')->and($f->virus_scan_result)->toBe('INFECTED: Eicar-Test');
});

it('tries again after a failed scan', function () {
    fakeClamscan(15);
    scanFiles([1 => ['file_path' => 'files/fehlt.pk3'], 2 => []]);

    $this->artisan('wolffiles:virus-scan --new')->assertExitCode(0);

    foreach (DB::table('files')->get() as $f) {
        expect((bool) $f->virus_scanned)->toBeFalse()->and($f->virus_clean)->toBeNull()->and($f->virus_scan_result)->toStartWith('Scan error: ');
    }
    expect(ClamAv::error(['code' => 143, 'output' => '']))->toContain('143');
});

it('registers a file for the scan', function () {
    scanFiles([1 => ['virus_scanned' => true, 'virus_clean' => true, 'virus_scan_result' => 'Clean']]);
    ClamAv::request(File::find(1));
    expect(DB::table('files')->first())->virus_scan_result->toBe(ClamAv::WAITING)->virus_clean->toBeNull();
});
