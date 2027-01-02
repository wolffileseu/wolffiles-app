<?php

namespace App\Actions;

use App\Models\Pm\PmMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Jemand löscht das eigene Konto: Uploads und Artikel gehen an das Hauptkonto, persönliche Daten verschwinden.
 * Kommentare und Forumbeiträge bleiben beim leeren Konto und zeigen „Gelöschter Nutzer“, sonst sähen sie aus wie vom Hauptkonto geschrieben.
 */
class DeleteUserAccount
{
    /** Übernimmt die Uploads */
    public const HEIR = 1;

    private const TRANSFER = ['files', 'demos', 'lua_scripts', 'tutorials', 'posts', 'pages', 'wiki_articles', 'wiki_media'];

    public function execute(User $user): void
    {
        DB::transaction(function () use ($user) {
            if ($user->id !== self::HEIR && User::whereKey(self::HEIR)->exists()) {
                // Ohne Model-Ereignisse: sonst gäbe es eine Meldung je Datei
                foreach (self::TRANSFER as $table) {
                    DB::table($table)->where('user_id', $user->id)->update(['user_id' => self::HEIR]);
                }
                DB::table('users')->where('id', self::HEIR)->update(['total_uploads' => User::find(self::HEIR)->files()->where('status', 'approved')->count()]);
            }

            // Gemeldete Nachrichten bleiben als Beleg. Einzeln, damit auch die Anhänge verschwinden
            PmMessage::where('sender_id', $user->id)->whereNotIn('id', DB::table('pm_message_reports')->select('message_id'))->lazyById(200)->each->delete();
            $user->fileLists()->delete();
            $user->favorites()->delete();
            $user->notifications()->delete();
            $user->tokens()->delete();

            if ($user->avatar && ! Str::startsWith($user->avatar, ['http://', 'https://'])) {
                DB::afterCommit(fn () => rescue(fn () => Storage::disk('s3')->delete($user->avatar)));
            }
            DB::table('users')->where('id', $user->id)->update([
                'name' => "deleted-{$user->id}", 'email' => "deleted-{$user->id}@invalid", 'password' => Hash::make(Str::random(40)), 'remember_token' => null, 'total_uploads' => 0, 'is_active' => 0,
            ] + array_fill_keys(['avatar', 'email_verified_at', 'discord_id', 'discord_username', 'telegram_username', 'clan', 'favorite_games', 'bio', 'website',
                'notification_preferences', 'profile_data', 'spam_details', 'birthday_day', 'birthday_month'], null));
            $user->delete();
        });
    }
}
