<?php

use App\Http\Middleware\TrackUserActivity;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/sitzung-'.bin2hex(random_bytes(6));
    mkdir($this->dir);
    config(['session.driver' => 'file', 'session.files' => $this->dir]);
    Route::middleware('web')->get('/sitzung-test', fn () => session()->getId());
});

afterEach(fn () => File::deleteDirectory($this->dir));

it('keeps sessions for people but not for crawlers', function () {
    $this->withoutMiddleware(TrackUserActivity::class);
    $this->get('/sitzung-test', ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Chrome/130'])->assertOk();
    expect(File::files($this->dir))->toHaveCount(1);
});

it('writes no session file for a crawler', function () {
    $this->withoutMiddleware(TrackUserActivity::class);
    $this->get('/sitzung-test', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertOk();
    expect(File::files($this->dir))->toBe([]);
});

it('never sweeps during a visit and deletes only expired sessions at night', function () {
    expect(config('session.lottery'))->toBe([0, 100])
        ->and(collect(app(Schedule::class)->events())->pluck('command')->implode(' '))->toContain('sessions:prune');
    file_put_contents("{$this->dir}/alt", 'x');
    touch("{$this->dir}/alt", time() - config('session.lifetime') * 60 - 100);
    file_put_contents("{$this->dir}/neu", 'x');
    expect(Artisan::call('sessions:prune'))->toBe(0)->and(array_map('basename', glob("{$this->dir}/*")))->toBe(['neu']);
});
