<?php

use App\Models\Setting;
use App\Services\StorageStats;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('settings', fn ($t) => [$t->id(), $t->string('group')->default('general'), $t->string('key')->unique(), $t->text('value')->nullable(), $t->string('type')->default('string'), $t->text('description')->nullable(), $t->timestamps()]);
});

$fake = fn (array $objects) => new class($objects) extends StorageStats
{
    public function __construct(private array $list) {}

    protected function objects(): iterable
    {
        yield from $this->list;
    }

    protected function databaseBytes(): int
    {
        return 56_619_089_920;
    }
};

it('adds up the storage by kind and remembers it', function () use ($fake) {
    app()->instance(StorageStats::class, $fake(['files/1/a.pk3' => 200_000_000_000, 'archive/full.zip' => 403_450_000_000, 'bsp/1/x.png' => 55_000_000_000, 'filesystem.txt' => 1_000]));
    expect(StorageStats::latest())->toBeNull()
        ->and(Artisan::call('stats:storage'))->toBe(0);

    expect(StorageStats::latest())->toMatchArray(['database' => 56_619_089_920, 'files' => 200_000_000_000, 'archive' => 403_450_000_000, 'other' => 55_000_001_000, 'total' => 658_450_001_000, 'objects' => 4]);
});

it('keeps the last result when the storage answers with nothing', function () use ($fake) {
    $fake(['files/a' => 5_000_000_000])->measure();
    expect(fn () => $fake([])->measure())->toThrow(RuntimeException::class)
        ->and(StorageStats::latest()['total'])->toBe(5_000_000_000);
});

it('ignores a broken stored value', function () {
    Setting::set(StorageStats::KEY, ['total' => 1], 'json', 'system');
    expect(StorageStats::latest())->toBeNull();
});

it('writes sizes the way each language does', function () {
    app()->setLocale('de');
    expect(StorageStats::format(658_450_001_000))->toBe("658,5\u{00A0}GB")->and(StorageStats::format(1_240_000_000_000))->toBe("1,24\u{00A0}TB");
    app()->setLocale('en');
    expect(StorageStats::format(56_619_089_920))->toBe("56.6\u{00A0}GB")->and(StorageStats::format(1_500_000))->toBe("1.5\u{00A0}MB");
});

it('has every text in every language', function () {
    foreach (['de', 'en', 'fr', 'nl', 'pl', 'cs', 'fi', 'tr'] as $locale) {
        foreach (['database', 'files', 'part_files', 'part_other', 'part_archive', 'measured'] as $key) {
            expect(trans()->hasForLocale("messages.storage_{$key}", $locale))->toBeTrue("{$locale} {$key}");
        }
    }
});
