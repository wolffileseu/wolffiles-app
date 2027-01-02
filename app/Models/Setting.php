<?php

namespace App\Models;

use App\Services\WallpaperService;
use App\Support\SettingStore;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'type', 'description'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = app(SettingStore::class)->find($key);
        if (!$setting) return $default;
        [$type, $value] = $setting;

        return match ($type) {
            'boolean' => (bool) $value,
            'integer' => (int) $value,
            'json' => json_decode($value, true),
            default => $value,
        };
    }

    public static function set(string $key, mixed $value, string $type = 'string', string $group = 'general'): void
    {
        static::updateOrCreate(
            ['key' => $key],
            [
                'value' => is_array($value) ? json_encode($value) : $value,
                'type' => $type,
                'group' => $group,
            ]
        );

        if (str_starts_with($key, 'wallpaper_')) {
            app(WallpaperService::class)->flushCache();
        }
    }

    protected static function booted(): void
    {
        $flush = fn () => app(SettingStore::class)->flush();
        static::saved($flush);
        static::deleted($flush);
    }
}
