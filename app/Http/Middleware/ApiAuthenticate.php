<?php namespace App\Http\Middleware;

use Closure;
use Language;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Tobuli\Entities\User;
use Illuminate\Support\Facades\Auth;
use Tobuli\Entities\UserSecondaryCredentials;

class ApiAuthenticate {

    /**
     * MotoTrack: Sales is view-only in the app. These are the only API routes a Sales user may call;
     * everything else (engine commands, editing, sharing, payments, ...) is refused, including routes added later.
     */
    const SALES_ROUTES = [
        'api.get_user_data',
        'api.app.status',
        'api.customer.vehicles',
        'api.customer.vehicles_recent',
        'api.customer.vehicle_details',
        'api.warranty_check',
        'api.get_history',
        'api.get_playback',
        'api.get_events',
        'api.get_overspeed_alerts',
        'api.get_geofences',
        'api.get_alerts',
        'api.device_overspeed.show',
        'api.vehicle_geofences.index',
        'api.reports.distance_report_*',
        'api.reports.payment_report',
        'api.reports.fuel_report',
        'api.reports.fuel_alert_report',
        'api.notifications.index',
        'api.sliders.index',
        'api.sliders.show',
        'api.device_plans.index',
        // his own account
        'api.profile.show',
        'api.profile.update',
        'api.change_password',
        'api.fcm_token',
    ];

    /**
     * Create a new filter instance.
     *
     * @param  Guard  $auth
     * @return void
     */
    public function __construct()
    {
        Config::set('tobuli.api', 1);
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $user = null;
        $secondaryCred = null;

        if ($hash = $this->getApiHash($request)) {
            $user = User::where('api_hash', $hash)->first();

            if (isPublic()) {
                if (empty($user) || strtotime($user->api_hash_expire) < time()) {
                    $user = \CustomFacades\RemoteUser::getByApiHash($hash);
                }
            }

            if ($user === null && config('auth.secondary_credentials')) {
                $secondaryCred = UserSecondaryCredentials::where('api_hash', $hash)->first();
                $user = $secondaryCred->user ?? null;
            }
}

        if (empty($user))
            return response()->json(['status' => 0, 'message' => trans('front.login_failed')], 401);

        if ( ! $user->active)
            return response()->json(['status' => 0, 'message' => trans('front.login_suspended')], 401);

        Auth::onceUsingId($user->id);

        setActingUser(Auth::user()->setLoginSecondaryCredentials($secondaryCred));

        if (\Staff\Roles::isSales($user)) {
            $name = (string) optional($request->route())->getName();

            // 422, not 401/403: the app logs the user out on those
            if (!\Illuminate\Support\Str::is(self::SALES_ROUTES, $name))
                return response()->json(['status' => 0, 'message' => trans('front.dont_have_permission')], 422);
        }

        return $next($request);
    }

    public function terminate($request, $response)
    {
        $user = Auth::User();

        if ($user && strtotime($user->loged_at) < (time() - 60)) {
            User::where('id', $user->id)->update([
                'loged_at' => date('Y-m-d H:i:s')
            ]);
        }
    }

    private function getApiHash($request)
    {
        if ($hash = $request->get('user_api_hash'))
            return $hash;

        if ($hash = $request->header('user-api-hash'))
            return $hash;

        return null;
    }

}
