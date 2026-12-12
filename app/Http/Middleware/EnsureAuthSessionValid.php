<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAuthSessionValid
{
    /**
     * Invalidate authenticated sessions created before the account's latest password change/reset.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        foreach (['web', 'patient'] as $guard) {
            if (! Auth::guard($guard)->check()) {
                continue;
            }

            $authenticatable = Auth::guard($guard)->user();

            if ($authenticatable === null) {
                continue;
            }

            $sessionKey = "auth_password_stamp_{$guard}";
            $passwordChangedAt = $authenticatable->password_changed_at?->getTimestamp() ?? 0;

            if (! $request->session()->has($sessionKey)) {
                $request->session()->put($sessionKey, $passwordChangedAt);

                continue;
            }

            $sessionStamp = (int) $request->session()->get($sessionKey, 0);

            if ($passwordChangedAt > $sessionStamp) {
                Auth::guard($guard)->logout();
                $request->session()->forget($sessionKey);
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Your session has expired. Please sign in again.'], 401);
                }

                $loginRoute = $guard === 'patient' ? 'patient.login' : 'login';

                return redirect()->route($loginRoute)
                    ->with('status', 'Your password was changed. Please sign in again.');
            }
        }

        return $next($request);
    }
}
