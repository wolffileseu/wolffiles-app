<?php

namespace App\Actions;

use App\Models\FileList;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Jemand löscht das eigene Konto. Alles, was andere sehen können (Uploads, Kommentare, Beiträge, Nachrichten, öffentliche
 * Listen), bleibt stehen und zeigt „User Deleted“. Persönliche Daten verschwinden endgültig.
 */
class DeleteUserAccount
{
    public function execute(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->fileLists()->where('visibility', FileList::PRIVATE)->delete();
            $user->favorites()->delete();
            $user->notifications()->delete();
            $user->tokens()->delete();

            // Name, E-Mail und IP stehen auch im Protokoll und in Benachrichtigungen an andere
            DB::table('activity_logs')->where('user_id', $user->id)->update(['ip_address' => null]);
            DB::table('activity_logs')->where('user_id', $user->id)->whereIn('action', ['register', 'login', 'contact', 'profile_update'])->update(['properties' => null]);
            foreach (['commenter_name', 'uploader_name', 'rater_name'] as $key) {
                $saved = trim((string) json_encode([$key => $user->name]), '{}');
                DB::table('notifications')->whereRaw('instr(data, ?) > 0', [$saved])->update(['data' => DB::raw('replace(data, '.DB::getPdo()->quote($saved).', '.DB::getPdo()->quote("\"{$key}\":\"User Deleted\"").')')]);
            }

            if ($user->avatar && ! Str::startsWith($user->avatar, ['http://', 'https://'])) {
                $avatar = $user->avatar;
                DB::afterCommit(fn () => rescue(fn () => Storage::disk('s3')->delete($avatar)));
            }
            $user->forceFill([
                'name' => "deleted-{$user->id}", 'email' => "deleted-{$user->id}@invalid", 'password' => Str::random(40), 'remember_token' => null, 'is_active' => false, 'deleted_by' => 'self',
            ] + array_fill_keys(['avatar', 'email_verified_at', 'discord_id', 'discord_username', 'telegram_username', 'clan', 'favorite_games', 'bio', 'website',
                'notification_preferences', 'profile_data', 'spam_details', 'birthday_day', 'birthday_month'], null))->saveQuietly();
            $user->delete();
        });
    }
}
