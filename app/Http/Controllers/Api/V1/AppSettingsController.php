<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Appearance;
use Tobuli\Helpers\Payments\PaymentOptions;

class AppSettingsController extends Controller
{
    /**
     * Public branding for the mobile app (usable before login).
     * Logo urls are null when no logo has been uploaded.
     * payments: which payment methods the app may show (Admin > Billing > Payment gateways), the default first:
     *   { enabled: bool, default: 'dgepay'|null, methods: [{ key, name }] }
     */
    public function index()
    {
        return response()->json([
            'status' => 1,
            'item'   => [
                'app_name'   => settings('main_settings.server_name'),
                'logo'       => $this->assetUrl('logo'),
                'logo_login' => $this->assetUrl('logo-main'),
                'favicon'    => $this->assetUrl('favicon'),
                'payments'   => PaymentOptions::forApp(),
            ],
        ], 200);
    }

    protected function assetUrl($type)
    {
        return Appearance::assetFileExists($type) ? Appearance::getAssetFileUrl($type) : null;
    }
}
