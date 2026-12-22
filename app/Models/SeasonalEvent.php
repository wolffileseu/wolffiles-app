<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SeasonalEvent extends Model
{
    protected $fillable = [
        'name', 'starts_on', 'ends_on', 'yearly', 'effect', 'intensity', 'logo',
        'messages', 'link_url', 'audience', 'priority', 'is_active',
    ];

    protected static function booted(): void
    {
        $flush = fn () => \Illuminate\Support\Facades\Cache::forget('seasonal_events');
        static::saved($flush);
        static::deleted($flush);
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'yearly' => 'boolean',
            'is_active' => 'boolean',
            'messages' => 'array',
        ];
    }

    /** Zeitraum für ein Jahr (jährlich wiederkehrend, auch über den Jahreswechsel). */
    public function windowFor(int $year): array
    {
        if (! $this->yearly) {
            return [$this->starts_on->copy()->startOfDay(), $this->ends_on->copy()->endOfDay()];
        }
        $from = Carbon::create($year, $this->starts_on->month, min($this->starts_on->day, Carbon::create($year, $this->starts_on->month, 1)->daysInMonth))->startOfDay();
        $to = Carbon::create($year, $this->ends_on->month, min($this->ends_on->day, Carbon::create($year, $this->ends_on->month, 1)->daysInMonth))->endOfDay();
        if ($to->lt($from)) {
            $to->addYear();
        }

        return [$from, $to];
    }

    public function isActiveOn(Carbon $now): bool
    {
        if (! $this->yearly) {
            [$from, $to] = $this->windowFor($now->year);

            return $now->between($from, $to);
        }
        foreach ([$now->year, $now->year - 1] as $y) {
            [$from, $to] = $this->windowFor($y);
            if ($now->between($from, $to)) {
                return true;
            }
        }

        return false;
    }

    public function nextWindow(): ?array
    {
        $now = now();
        foreach ([$now->year - 1, $now->year, $now->year + 1] as $y) {
            [$from, $to] = $this->windowFor($y);
            if ($to->gte($now)) {
                return [$from, $to];
            }
            if (! $this->yearly) {
                return null;
            }
        }

        return null;
    }

    public function message(?string $locale = null): ?string
    {
        $m = array_filter((array) $this->messages);
        $locale ??= app()->getLocale();

        return $m[$locale] ?? $m['en'] ?? $m['de'] ?? (reset($m) ?: null);
    }
}
