<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class TestserverSetting extends Model
{
    protected $table = 'testserver_settings';

    protected $fillable = [
        'feature_enabled',
        'public_visible',
        'require_login',
        'turnstile_enabled',
        'turnstile_site_key',
        'turnstile_secret_key',
        'rate_limit_enabled',
        'anon_max_per_hour',
        'anon_max_per_day',
        'user_max_per_hour',
        'user_max_per_day',
        'cooldown_minutes',
        'default_session_minutes',
        'public_intro_text',
        'public_rules_text',
    ];

    protected $casts = [
        'feature_enabled'         => 'boolean',
        'public_visible'          => 'boolean',
        'require_login'           => 'boolean',
        'turnstile_enabled'       => 'boolean',
        'rate_limit_enabled'      => 'boolean',
        'anon_max_per_hour'       => 'integer',
        'anon_max_per_day'        => 'integer',
        'user_max_per_hour'       => 'integer',
        'user_max_per_day'        => 'integer',
        'cooldown_minutes'        => 'integer',
        'default_session_minutes' => 'integer',
    ];

    /**
     * Singleton-Accessor: TestserverSetting::current()
     * Wird gecached für 5 Min, automatisch invalidiert beim Save.
     */
    public static function current(): self
    {
        return Cache::remember('testserver_settings', now()->addMinutes(5), function () {
            return static::query()->firstOrCreate(['id' => 1]);
        });
    }

    /** Die mitgelieferten Texte gibt es in allen Sprachen; eigene Texte aus dem Admin bleiben, wie sie sind. */
    public function introText(): string
    {
        $default = 'Teste hier Maps und Mods live auf unseren Testservern. Wähle einen freien Server und starte sofort eine Session.';

        return trim((string) $this->public_intro_text) === $default ? __('testserver.intro_text') : (string) $this->public_intro_text;
    }

    public function rulesText(): string
    {
        $default = 'Bitte fair spielen. Sessions sind zeitlich begrenzt. Bei Missbrauch wird die IP gesperrt.';

        return trim((string) $this->public_rules_text) === $default ? __('site.testserver_rules') : (string) $this->public_rules_text;
    }

    /** Cache busten wenn jemand speichert */
    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('testserver_settings'));
        static::deleted(fn () => Cache::forget('testserver_settings'));
    }
}
