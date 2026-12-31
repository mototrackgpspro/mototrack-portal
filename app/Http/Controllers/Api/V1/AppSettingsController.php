<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Appearance;
use Illuminate\Http\Request;
use Tobuli\Entities\User;
use Tobuli\Helpers\Payments\PaymentOptions;

class AppSettingsController extends Controller
{
    /**
     * Public branding for the mobile app (usable before login).
     * Logo urls are null when no logo has been uploaded.
     * payments: which payment methods the app may show (Admin > Billing > Payment gateways), the default first:
     *   { enabled: bool, default: 'bkash'|'dgepay'|null, methods: [{ key, name }] }
     * A logged-in app also sends user_api_hash: only used to offer bKash sandbox to the test accounts.
     */
    public function index(Request $request)
    {
        $hash = $request->query('user_api_hash');
        // only looked up when there are test accounts at all
        $user = $hash && is_string($hash) && PaymentOptions::bkashTesters() ? User::where('api_hash', $hash)->first() : null;

        return response()->json([
            'status' => 1,
            'item'   => [
                'app_name'   => settings('main_settings.server_name'),
                'logo'       => $this->assetUrl('logo'),
                'logo_login' => $this->assetUrl('logo-main'),
                'favicon'    => $this->assetUrl('favicon'),
                'payments'   => PaymentOptions::forApp($user),
            ],
        ], 200);
    }

    protected function assetUrl($type)
    {
        return Appearance::assetFileExists($type) ? Appearance::getAssetFileUrl($type) : null;
    }
}
