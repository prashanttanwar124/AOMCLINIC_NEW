<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffOnlyForLiveDisplay
{
    /**
     * Restrict the clinic waiting-room TV screen to authenticated staff with admin panel access.
     * Signed-in patients are always blocked with 403 instead of seeing the TV screen or staff login.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user('web');

        if ($staff instanceof User && $staff->can('access admin panel')) {
            return $next($request);
        }

        if ($staff !== null || $request->user('patient') !== null) {
            abort(403, 'Access denied.');
        }

        if ($request->expectsJson()) {
            abort(401);
        }

        return redirect()->guest(route('login'));
    }
}
