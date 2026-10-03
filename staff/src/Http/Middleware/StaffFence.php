<?php

namespace Staff\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Staff\Roles;

/**
 * Keeps Regional Head / Sales users inside their own panel.
 *
 * Runs on every "web" request, but only acts for the two staff roles: any other user
 * (admin, manager, customer ...) passes straight through, so nothing changes for them.
 * Staff users may only open the pages listed below; everything else sends them to their panel.
 */
class StaffFence
{
    /** Route names (wildcards allowed) a staff user may open. */
    const ALLOWED = [
        'staff.*',
        'logout',
        'login',
        'authentication.*',
        'password_reminder.*',
        'password.*',
        'verification*',
        'payments.*',          // DGePay callback, success and cancel pages
        'web_push.*',
        'certificate.show',
        'address.get',         // read-only address lookup (reports, live status)
    ];

    /** Extra pages for the Regional Head. They only show data, nothing can be created or changed there. */
    const HEAD_REPORTS = [
        'reports.distance_report_*',
        'address.get',          // address lookup used inside the reports
    ];

    public function handle($request, Closure $next)
    {
        $user = Auth::user();

        if (!Roles::isStaff($user)) {
            return $next($request);
        }

        $route = $request->route();
        $name = $route ? (string) $route->getName() : '';

        $allowed = self::ALLOWED;

        // Regional Head: read-only distance reports (their data is limited to the region's vehicles)
        if (Roles::isRegionalHead($user)) {
            $allowed = array_merge($allowed, self::HEAD_REPORTS);
        }

        foreach ($allowed as $pattern) {
            if ($name !== '' && Str::is($pattern, $name)) {
                return $next($request);
            }
        }

        if ($request->ajax() || $request->wantsJson() || !$request->isMethod('get')) {
            return response()->json(['status' => 0, 'perm' => 0, 'message' => trans('front.dont_have_permission')], 403);
        }

        return redirect()->route('staff.home');
    }
}
