<?php

use App\Models\File;

test('only a real finding is shown as a warning', function (?bool $scanned, ?bool $clean, ?string $result, ?string $expected) {
    $file = (new File)->setRawAttributes(['virus_scanned' => $scanned, 'virus_clean' => $clean, 'virus_scan_result' => $result]);

    expect($file->virusThreat())->toBe($expected);
})->with([
    [true, false, 'INFECTED: Win.Trojan.Agent-1', 'Win.Trojan.Agent-1'],
    [true, false, null, 'unknown'],
    [true, true, 'Clean', null],
    [true, null, 'Scan error: x', null],
    [false, null, null, null],
]);
