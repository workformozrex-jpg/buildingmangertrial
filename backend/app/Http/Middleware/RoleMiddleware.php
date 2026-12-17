<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage in routes: ->middleware('role:admin,manager') */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_active || ! in_array($user->role, $roles, true)) {
            abort(403, 'Your role does not allow this action.');
        }

        // /me, /me/password and /logout remain accessible during first sign-in.
        abort_if($user->must_change_password, 403, 'Choose a new password before continuing.');

        return $next($request);
    }
}
