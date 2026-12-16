<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Ends the session of someone who was blocked while signed in, including "remember me" logins. */
class LogOutBlockedUsers
{
    public function handle(Request $request, Closure $next)
    {
        if (!Auth::user()?->isBlocked()) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->json(['message' => User::BLOCKED_MESSAGE], 403)
            : redirect()->route('login')->with('error', User::BLOCKED_MESSAGE);
    }
}
