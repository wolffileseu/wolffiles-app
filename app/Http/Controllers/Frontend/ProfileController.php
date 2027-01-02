<?php

namespace App\Http\Controllers\Frontend;

use App\Models\Tracker\TrackerPlayer;
use App\Models\Clan;
use App\Models\Tracker\TrackerServer;
use App\Models\ProfileField;
use App\Http\Controllers\Controller;
use App\Models\FileList;
use App\Models\User;
use App\Support\FileLists;
use Illuminate\Http\Request;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show(User $user)
    {
        $user->load(['badges']);
        $uploadHeatmap = $user->files()->where('status', 'approved')->selectRaw('DATE(created_at) as date, COUNT(*) as count')->groupBy('date')->pluck('count', 'date')->toArray();
        $uploads = $user->files()->where('status', 'approved')->with(['category', 'screenshots'])->orderByDesc('created_at')->paginate(12);
        $luaScripts = $user->luaScripts()->where('status', 'approved')->orderByDesc('created_at')->get();

        // Claimed entities (players, clans, servers)
        $claimedPlayers = TrackerPlayer::where('claimed_by_user_id', $user->id)
            ->orderByDesc('last_seen_at')
            ->limit(24)
            ->get();

        $claimedClans = Clan::whereIn('id', function ($q) use ($user) {
                $q->select('clan_id')->from('clan_managers')->where('user_id', $user->id);
            })
            ->with('trackerClan')
            ->get();

        $claimedServers = TrackerServer::where('claimed_by_user_id', $user->id)
            ->orderByDesc('is_online')
            ->orderByDesc('last_seen_at')
            ->get();

        $fileLists = FileLists::covers(FileList::publicOf($user, auth()->user()));

        return view('frontend.profile.show', compact('user', 'uploads', 'fileLists', 'luaScripts', 'uploadHeatmap', 'claimedPlayers', 'claimedClans', 'claimedServers'));
    }

    public function favorites()
    {
        $favorites = auth()->user()->favorites()->with(['file.category', 'file.screenshots', 'file.familyMembers:id,family_id,youtube_id'])->latest()->paginate(24);
        $lists = FileLists::covers(auth()->user()->fileLists()->withCount('items')->latest('updated_at')->latest('id')->get());

        return view('frontend.profile.favorites', compact('favorites', 'lists'));
    }

    public function myUploads()
    {
        $files = auth()->user()->files()->with(['category', 'screenshots'])->latest()->paginate(24);
        return view('frontend.profile.uploads', compact('files'));
    }

    public function settings()
    {
        $profileFields = ProfileField::where('is_active', true)->orderBy('sort_order')->get();
        return view('frontend.profile.settings', compact('profileFields'));
    }

    public function updateSettings(Request $request)
    {
        $request->validate([
            'name'    => 'required|string|max:255',
            'bio'     => 'nullable|string|max:1000',
            'website' => 'nullable|url|max:255',
            'discord_username' => 'nullable|string|max:100',
            'telegram_username' => 'nullable|string|max:100',
            'clan' => 'nullable|string|max:100',
            'birthday_day' => 'nullable|integer|between:1,31|required_with:birthday_month',
            'birthday_month' => 'nullable|integer|between:1,12|required_with:birthday_day',
            'favorite_games' => 'nullable|array',
            'locale'  => 'required|string|max:10',
        ]);
        $profileFields = ProfileField::where('is_active', true)->pluck('key');
        $profileData = [];
        foreach ($profileFields as $key) { $profileData[$key] = $request->input('profile_data.'.$key); }
        if ($request->filled('birthday_day') && ! checkdate((int) $request->birthday_month, (int) $request->birthday_day, 2000)) {
            return back()->withInput()->withErrors(['birthday_day' => __('seasonal.birthday_invalid')]);
        }
        auth()->user()->update(array_merge($request->only(['name', 'bio', 'website', 'locale', 'discord_username', 'telegram_username', 'clan']),
            ['birthday_day' => $request->filled('birthday_day') ? (int) $request->birthday_day : null, 'birthday_month' => $request->filled('birthday_month') ? (int) $request->birthday_month : null], ['favorite_games' => $request->input('favorite_games', []), 'profile_data' => $profileData]));
        ActivityLogger::profileUpdate(auth()->user(), $request->only(['name', 'bio', 'website', 'locale', 'discord_username', 'telegram_username', 'clan', 'favorite_games']));
        return back()->with('success', __('messages.settings_updated'));
    }

    public function updateAvatar(Request $request)
    {
        $request->validate(['avatar' => 'required|image|mimes:jpeg,png,gif|max:2048']);
        $user = auth()->user();
        if ($user->avatar && Storage::disk('s3')->exists($user->avatar)) {
            Storage::disk('s3')->delete($user->avatar);
        }
        $file   = $request->file('avatar');
        $ext    = strtolower($file->getClientOriginalExtension());
        $s3Path = 'avatars/user_' . $user->id . '.' . $ext;
        $stream = fopen($file->getRealPath(), 'r');
        Storage::disk('s3')->put($s3Path, $stream, 'public');
        if (is_resource($stream)) fclose($stream);
        $user->update(['avatar' => $s3Path]);
        ActivityLogger::profileUpdate($user, ['avatar' => $s3Path]);
        return back()->with('success', __('messages.avatar_updated') ?? __('site.profile_picture_updated'));
    }

    public function deleteAvatar()
    {
        $user = auth()->user();
        if ($user->avatar && Storage::disk('s3')->exists($user->avatar)) {
            Storage::disk('s3')->delete($user->avatar);
        }
        $user->update(['avatar' => null]);
        return back()->with('success', __('messages.avatar_deleted') ?? __('site.profile_picture_removed'));
    }

    public function updateNotifications(Request $request)
    {
        $request->validate([
            'key'   => 'required|string|in:comments,downloads,ratings,telegram,newsletter',
            'value' => in_array($request->input('key'), \App\Models\User::NOTIFICATION_MODE_KEYS, true)
                ? 'required|in:0,1,true,false,off,instant,daily'
                : 'required|in:0,1,true,false',
        ]);
        $user  = auth()->user();
        $prefs = $user->notification_preferences ?? [];
        if (in_array($request->key, \App\Models\User::NOTIFICATION_MODE_KEYS, true)) {
            $prefs[$request->key] = match ((string) $request->value) {
                'off', '0', 'false' => 'off',
                'daily'             => 'daily',
                default             => 'instant',
            };
        } else {
            $prefs[$request->key] = filter_var($request->value, FILTER_VALIDATE_BOOLEAN);
        }
        $user->update(['notification_preferences' => $prefs]);
        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request)
    {
        $request->validate(["password" => ["required", "current_password"]], [], ["password.userDeletion"]);
        $user = auth()->user();
        auth()->logout();
        if ($user->avatar && Storage::disk("s3")->exists($user->avatar)) { Storage::disk("s3")->delete($user->avatar); }
        $user->fileLists()->delete(); // das Konto wird nur als gelöscht markiert
        $user->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect("/");
    }
}
