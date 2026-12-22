<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Validation\Rules\Password;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use App\Notifications\Welcome;
use Illuminate\View\View;
use App\Services\ActivityLogger;
use App\Services\Spam\StopForumSpam;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => [
                'required', 'string', 'max:255',
                'regex:/^(?!.*(?:https?:\/\/|t\.me|@[a-z]))/iu',
                'not_regex:/(руб|перевод|получить|забрать)/iu',
            ],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'name.regex' => __('Name may not contain links or @ handles.'),
            'name.not_regex' => __('Name contains forbidden words.'),
        ]);

        // Spam-Prüfung (stopforumspam.com): bekannte Spam-IP/-E-Mail → keine Registrierung
        $spam = null;
        if (StopForumSpam::enabled()) {
            $spam = app(StopForumSpam::class)->check($request->ip(), $request->email, $request->name);
            if ($spam && $spam['score'] >= StopForumSpam::threshold()) {
                ActivityLogger::log('register_blocked', null, null, [
                    'name' => $request->name,
                    'email' => $request->email,
                    'spam_score' => $spam['score'],
                ]);

                throw ValidationException::withMessages([
                    'email' => __('Registration is not possible with this e-mail address or network. If you think this is a mistake, please contact us.'),
                ]);
            }
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'spam_score' => $spam['score'] ?? null,
            'spam_checked_at' => $spam ? now() : null,
            'spam_details' => $spam,
        ]);

        $user->assignRole('user');

        event(new Registered($user));

        $user->notify(new Welcome());

        Auth::login($user);

        ActivityLogger::register($user);

        return redirect(route('home', absolute: false));
    }
}
