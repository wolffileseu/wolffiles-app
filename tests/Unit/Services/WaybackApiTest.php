<?php

namespace Tests\Unit\Services;

use App\Http\Controllers\Api\WaybackApiController;
use App\Http\Middleware\WaybackApiToken;
use App\Models\WaybackPage;
use PHPUnit\Framework\TestCase;

class WaybackApiTest extends TestCase
{
    public function test_token_is_needed_and_empty_setting_means_off(): void
    {
        $token = str_repeat('a', 40);
        $this->assertTrue(WaybackApiToken::valid(hash('sha256', $token), $token));
        $this->assertFalse(WaybackApiToken::valid(hash('sha256', $token), $token . 'x'));
        $this->assertFalse(WaybackApiToken::valid('', $token));
        $this->assertFalse(WaybackApiToken::valid('', ''));
        $this->assertFalse(WaybackApiToken::valid(hash('sha256', ''), ''));
        $this->assertFalse(WaybackApiToken::valid($token, $token));
    }

    public function test_only_scanned_text_pages_are_readable(): void
    {
        $ok = ['s3_key' => 'k', 'scanned_at' => 1, 'scan_status' => 'clean', 'size' => 500, 'mime' => 'text/html; charset=utf-8'];
        $page = fn (array $change) => (new WaybackPage())->setRawAttributes($change + $ok);
        foreach ([[[], true], [['mime' => 'application/pdf'], true], [['mime' => 'application/zip'], false], [['mime' => null], false], [['scan_status' => 'blocked'], false],
            [['scanned_at' => null], false], [['s3_key' => null], false], [['size' => 30 * 1024 * 1024], false]] as [$change, $expected]) {
            $this->assertSame($expected, WaybackApiController::readable($page($change)), json_encode($change));
        }
    }
}
