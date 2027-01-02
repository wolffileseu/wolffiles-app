<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DiscordController extends Controller
{
    /**
     * Redirect to Discord OAuth
     */
    public function redirect(Request $request)
    {
        // Gehört die Antwort später wirklich zu diesem Besucher? Sonst ließe sich ein fremdes Discord unterschieben.
        $state = Str::random(40);
        $request->session()->put('discord_state', $state);

        $params = http_build_query([
            'client_id' => config('services.discord.client_id'),
            'redirect_uri' => config('services.discord.redirect'),
            'response_type' => 'code',
            'scope' => 'identify email',
            'state' => $state,
        ]);

        return redirect('https://discord.com/api/oauth2/authorize?' . $params);
    }

    /**
     * Handle Discord callback
     */
    public function callback(Request $request)
    {
        $state = $request->session()->pull('discord_state');

        if ($request->has('error')) {
            return redirect()->route('login')->with('error', __('site.discord_login_cancelled'));
        }

        $code = $request->query('code');
        $returned = $request->query('state');
        if (! is_string($code) || $code === '' || ! is_string($state) || ! is_string($returned) || ! hash_equals($state, $returned)) {
            return redirect()->route('login')->with('error', __('site.invalid_discord_response'));
        }

        // Exchange code for token
        $tokenResponse = Http::asForm()->post('https://discord.com/api/oauth2/token', [
            'client_id' => config('services.discord.client_id'),
            'client_secret' => config('services.discord.client_secret'),
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('services.discord.redirect'),
        ]);

        if (!$tokenResponse->ok()) {
            return redirect()->route('login')->with('error', __('site.failed_to_authenticate_with_discord'));
        }

        $accessToken = $tokenResponse->json('access_token');

        // Get Discord user info
        $userResponse = Http::withHeaders([
            'Authorization' => 'Bearer ' . $accessToken,
        ])->get('https://discord.com/api/users/@me');

        if (!$userResponse->ok()) {
            return redirect()->route('login')->with('error', __('site.failed_to_get_discord_user_info'));
        }

        $discordUser = $userResponse->json();
        $discordId = $discordUser['id'];
        $discordUsername = $discordUser['username'];
        // Nur eine von Discord bestätigte Adresse beweist, wem sie gehört
        $discordEmail = ($discordUser['verified'] ?? false) === true ? ($discordUser['email'] ?? null) : null;
        $discordAvatar = isset($discordUser['avatar'])
            ? "https://cdn.discordapp.com/avatars/{$discordId}/{$discordUser['avatar']}.png"
            : null;

        // If user is logged in → link Discord account
        if (Auth::check()) {
            // discord_id ist eindeutig, auch gelöschte Konten zählen: sonst Serverfehler statt Erklärung
            if (User::withTrashed()->where('discord_id', $discordId)->whereKeyNot(Auth::id())->exists()) {
                return redirect()->route('profile.settings')->with('error', __('site.discord_used_by_other_account'));
            }

            Auth::user()->update([
                'discord_id' => $discordId,
                'discord_username' => $discordUsername,
            ]);

            return redirect()->route('profile.settings')->with('success', __('site.discord_account_connected'));
        }

        // Find existing user by Discord ID
        $user = User::where('discord_id', $discordId)->first();

        // Or find by email
        if (!$user && $discordEmail) {
            $user = User::where('email', $discordEmail)->first();
            // Ist dort schon ein anderes Discord verbunden, wird es nicht still ersetzt
            if ($user && $user->discord_id) {
                return redirect()->route('login')->with('error', __('site.discord_login_link_first'));
            }
            if ($user) {
                $user->update([
                    'discord_id' => $discordId,
                    'discord_username' => $discordUsername,
                ]);
            }
        }

        // Create new user
        if (!$user) {
            if (!$discordEmail) {
                return redirect()->route('login')->with('error', __('site.discord_account_has_no_email_please_register'));
            }

            $user = User::create([
                'name' => $discordUsername,
                'email' => $discordEmail,
                'password' => bcrypt(Str::random(32)),
                'discord_id' => $discordId,
                'discord_username' => $discordUsername,
                'email_verified_at' => now(),
                'locale' => app()->getLocale(), // Sprache für Mails
            ]);

            $user->assignRole('user');
        }

        if (!$user->is_active) {
            return redirect()->route('login')->with('error', __('site.your_account_has_been_deactivated'));
        }

        // Login
        Auth::login($user, true);
        $user->update(['last_login_at' => now()]);

        ActivityLogger::login($user);

        return redirect()->intended(route('home'))->with('success', __('site.logged_in_via_discord'));
    }

    /**
     * Disconnect Discord account
     */
    public function disconnect()
    {
        auth()->user()->update([
            'discord_id' => null,
            'discord_username' => null,
        ]);

        return redirect()->route('profile.settings')->with('success', __('site.discord_account_disconnected'));
    }
}
