<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Wer gesperrt wird, während er eingeloggt ist, fliegt beim nächsten Seitenaufruf raus. */
class LogoutBlockedUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->user()?->is_active === false) {
            auth('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => __('site.this_account_has_been_disabled')], 403)
                : redirect()->route('login')->withErrors(['email' => __('site.this_account_has_been_disabled')]);
        }

        return $next($request);
    }
}
