<?php

namespace Cmsv6\Http\Controllers;

use Cmsv6\Cmsv6Client;
use Cmsv6\Cmsv6Exception;
use Cmsv6\DeviceDirectory;
use Cmsv6\VideoUrls;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Serves both the web page (/cmsv6/videos) and the JSON API used by the page and the Flutter app.
 * Every device lookup goes through DeviceDirectory::findForUser, so users only see their own devices
 * (admin/supervisor see all).
 */
class VideoController extends Controller
{
    protected $directory;
    protected $client;
    protected $urls;

    public function __construct(DeviceDirectory $directory, Cmsv6Client $client, VideoUrls $urls)
    {
        $this->directory = $directory;
        $this->client = $client;
        $this->urls = $urls;
    }

    /** Web page: device list + player. */
    public function page(Request $request)
    {
        $this->ensureEnabled();

        try {
            $devices = $this->directory->devicesForUser(Auth::user());
            $error = null;
        } catch (Cmsv6Exception $e) {
            Log::error('[cmsv6] ' . $e->getMessage());
            $devices = collect();
            $error = 'Video server is not reachable right now. Please try again later.';
        }

        return view('cmsv6::videos', [
            'devices'  => $devices,
            'selected' => $request->get('device'),
            'mode'     => config('cmsv6.video.mode'),
            'color'    => config('cmsv6.theme_color'),
            'error'    => $error,
        ]);
    }

    /** JSON: devices with video for the current user. */
    public function devices()
    {
        $this->ensureEnabled();

        return $this->respond(function () {
            return ['status' => 1, 'items' => $this->directory->devicesForUser(Auth::user())];
        });
    }

    /** JSON: live URLs for one device. ?channel=0&stream=1 */
    public function live(Request $request, $deviceId)
    {
        $this->ensureEnabled();

        return $this->respond(function () use ($request, $deviceId) {
            $device = $this->directory->findForUser(Auth::user(), $deviceId);
            if (!$device) {
                return response()->json(['status' => 0, 'message' => 'Device not found or has no video'], 404);
            }

            $stream = $request->has('stream') ? (int) $request->get('stream') : null;

            return ['status' => 1] + $this->urls->live($device, (int) $request->get('channel', 0), $stream);
        });
    }

    /** JSON: recorded files for one device/day. ?date=YYYY-MM-DD&channel=-1&location=1 */
    public function recordings(Request $request, $deviceId)
    {
        $this->ensureEnabled();

        $date = $request->get('date', date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['status' => 0, 'message' => 'date must be YYYY-MM-DD'], 422);
        }

        return $this->respond(function () use ($request, $deviceId, $date) {
            $device = $this->directory->findForUser(Auth::user(), $deviceId);
            if (!$device) {
                return response()->json(['status' => 0, 'message' => 'Device not found or has no video'], 404);
            }

            $files = $this->client->videoFiles(
                $device['devIdno'],
                $date,
                (int) $request->get('channel', -1),
                (int) $request->get('location', 1)
            );

            return ['status' => 1, 'device' => $device, 'date' => $date, 'files' => $files];
        });
    }

    protected function respond(callable $fn)
    {
        try {
            return $fn();
        } catch (Cmsv6Exception $e) {
            Log::error('[cmsv6] ' . $e->getMessage());
            return response()->json(['status' => 0, 'message' => 'Video server is not reachable right now'], 502);
        }
    }

    protected function ensureEnabled()
    {
        abort_unless(config('cmsv6.enabled'), 404);
    }
}
