<?php

use App\Support\ClamAv;

test('threats are read per file and never mixed up', function () {
    expect(ClamAv::threats([
        '/srv/app/temp/scan-1/3295: Win.Trojan.Agent-5337794-0 FOUND',
        'LibClamAV Warning: something',
        '/srv/app/temp/scan-1/12: Can\'t open file',
        '/srv/app/temp/scan-1/3941: Win.Trojan.Zbot-6597921-0 FOUND',
    ]))->toBe(['3295' => 'Win.Trojan.Agent-5337794-0', '3941' => 'Win.Trojan.Zbot-6597921-0']);
});
