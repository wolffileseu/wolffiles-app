<?php

use App\Filament\Concerns\KeepsScanResult;
use App\Jobs\ScanFileForViruses;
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

it('tries again after a failed scan', function () {
    createFileTables();
    Schema::table('files', fn ($t) => [$t->boolean('virus_scanned')->nullable(), $t->boolean('virus_clean')->nullable(), $t->string('virus_scan_result')->nullable()]);
    config(['services.clamav.enabled' => true]);
    Storage::fake('s3');
    DB::table('files')->insert(['id' => 1, 'title' => 'A', 'slug' => 'a', 'file_name' => 'a.pk3', 'file_path' => 'files/fehlt.pk3', 'status' => 'approved']);

    (new ScanFileForViruses(File::find(1)))->handle();

    $file = DB::table('files')->first();
    expect((bool) $file->virus_scanned)->toBeFalse()->and($file->virus_clean)->toBeNull()->and($file->virus_scan_result)->toStartWith('Scan error: ')
        ->and(ClamAv::error(['code' => 143, 'output' => '']))->toContain('143');
});
