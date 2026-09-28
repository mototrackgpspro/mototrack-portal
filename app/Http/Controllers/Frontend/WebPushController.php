<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tobuli\Services\FcmService;
use Tobuli\Entities\User;

class WebPushController extends Controller
{
    public function config()
    {
        $web = config('fcm.web') ?: [];

        return response()->json([
            'status' => 1,
            'items' => [
                'enabled' => boolval(array_get($web, 'enabled', false)),
                'apiKey' => array_get($web, 'api_key'),
                'authDomain' => array_get($web, 'auth_domain'),
                'projectId' => array_get($web, 'project_id'),
                'storageBucket' => array_get($web, 'storage_bucket'),
                'messagingSenderId' => array_get($web, 'messaging_sender_id'),
                'appId' => array_get($web, 'app_id'),
                'vapidKey' => array_get($web, 'vapid_key'),
            ],
        ], 200);
    }

    public function token(Request $request, FcmService $fcmService)
    {
        $validator = Validator::make($request->all(), ['token' => 'required']);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }

        $fcmService->setFcmToken($this->user, $request->input('token'));

        return response()->json(['status' => 1], 200);
    }

    public function firebaseMessagingSw()
    {
        $web = config('fcm.web') ?: [];

        $api_key = array_get($web, 'api_key');
        $auth_domain = array_get($web, 'auth_domain');
        $project_id = array_get($web, 'project_id');
        $storage_bucket = array_get($web, 'storage_bucket');
        $messaging_sender_id = array_get($web, 'messaging_sender_id');
        $app_id = array_get($web, 'app_id');

        $config = [
            'apiKey' => $api_key,
            'authDomain' => $auth_domain,
            'projectId' => $project_id,
            'storageBucket' => $storage_bucket,
            'messagingSenderId' => $messaging_sender_id,
            'appId' => $app_id,
        ];

        $configJson = json_encode($config);

        // Firebase already shows the notification itself (the message has a `notification` block,
        // icon comes from `webpush.notification.icon` in FcmService). Showing it here as well
        // produced a second copy, so no onBackgroundMessage/showNotification here.
        $js = "importScripts('https://www.gstatic.com/firebasejs/9.23.0/firebase-app-compat.js');\n";
        $js .= "importScripts('https://www.gstatic.com/firebasejs/9.23.0/firebase-messaging-compat.js');\n";
        $js .= "firebase.initializeApp($configJson);\n";
        $js .= "const messaging = firebase.messaging();\n";

        // Background pushes (portal closed): always use the small MotoTrack icon from THIS site.
        // The icon URL in the push itself is built from APP_URL on the server and can be wrong / slow,
        // and the old favicon.png (4267px, 200 KB) often failed to load in time -> notification without icon.
        // Firebase shows the notification via registration.showNotification(), so we set the icon there.
        $js .= <<<'JS'
const MT_PUSH_ICON = new URL('images/push-icon.png', self.registration.scope).href;
(function (reg) {
    const show = reg.showNotification.bind(reg);
    reg.showNotification = function (title, options) {
        options = Object.assign({}, options || {});
        options.icon = MT_PUSH_ICON;
        if (!options.badge) options.badge = MT_PUSH_ICON;
        return show(title, options);
    };
})(self.registration);
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

JS;

        return response($js, 200)->header('Content-Type', 'application/javascript');
    }

    public function saveToken(Request $request)
    {

        auth()->user()->update(['device_token'=>$request->token]);
        return response()->json(['token saved successfully.']);

    }

    // Disabled for testing: not routed anywhere, uses Google's shut-down legacy FCM API (fcm/send)
    /*
    public function sendNotification(Request $request)
    {

        $firebaseToken = User::whereNotNull('device_token')->pluck('device_token')->all();
        $SERVER_API_KEY = env("FCM_WEB_API_KEY");

        $data = [
            "registration_ids" => $firebaseToken,
            "notification" => [
                "title" => $request->title,
                "body" => $request->body,  
            ]
        ];

        $dataString = json_encode($data);

        $headers = [
            'Authorization: key=' . $SERVER_API_KEY,
            'Content-Type: application/json',
        ];

    

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $dataString);
        $response = curl_exec($ch);

    }
    */
}