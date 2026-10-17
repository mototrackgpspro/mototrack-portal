<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Appearance;

class AppSettingsController extends Controller
{
    /**
     * Public branding for the mobile app (usable before login).
     * Logo urls are null when no logo has been uploaded.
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
            ],
        ], 200);
    }

    protected function assetUrl($type)
    {
        return Appearance::assetFileExists($type) ? Appearance::getAssetFileUrl($type) : null;
    }
}
