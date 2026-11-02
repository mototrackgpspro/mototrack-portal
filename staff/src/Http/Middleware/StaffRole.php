<?php

namespace Staff\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use Staff\Roles;

/**
 * Route guard: staff.role:head | staff.role:editor | staff.role:sales | staff.role:any
 */
class StaffRole
{
    public function handle($request, Closure $next, string $role = 'any')
    {
        $user = Auth::user();

        $ok = ($role === 'head' && Roles::isRegionalHead($user))
            || ($role === 'editor' && Roles::canEdit($user))
            || ($role === 'sales' && Roles::isSales($user))
            || ($role === 'any' && Roles::isStaff($user));

        if (!$ok) {
            if (Roles::isStaff($user)) {
                return redirect()->route('staff.home')->with('error', trans('front.dont_have_permission'));
            }

            return redirect('/');
        }

        return $next($request);
    }
}
