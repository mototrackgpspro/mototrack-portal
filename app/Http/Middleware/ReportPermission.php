<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * MotoTrack: one report page needs its own permission (rpt_*), set per user in Users / Staff -> permissions.
 * Used on the route as:  'middleware' => 'App\Http\Middleware\ReportPermission:rpt_daily'
 * A user without a saved value for that report keeps the old rule: allowed when he may open reports at all.
 */
class ReportPermission
{
    public function handle($request, Closure $next, $key)
    {
        $user = Auth::user();

        if ($user && ($user->isAdmin() || $user->perm($key, 'view'))) {
            return $next($request);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 0, 'perm' => 0, 'message' => trans('front.dont_have_permission')], 403);
        }

        return redirect()->route('objects.index');
    }
}
