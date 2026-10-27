<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\Sharing;
use Tobuli\Services\SharingService;

/**
 * Share the live position of one vehicle through a link that stops working after a number of hours, or at a
 * custom end time picked in the app.
 *
 * It is the portal's own "sharing" feature (the public page /sharing/{hash} shows the live map of the shared
 * vehicle and needs no login), created for one vehicle with an expiry. The link is marked by its name so this
 * endpoint only ever touches the shares it made, never the ones the customer made by hand on the web portal.
 * One vehicle has at most one app share: sharing again replaces the previous link.
 */
class DeviceShareController extends Controller
{
    const SHARE_NAME = 'Mobile app live share';

    const MIN_HOURS = 1;
    const MAX_HOURS = 12;

    // Limits of a custom end time (`expires_at`). The app uses the same limits (utils/shareExpiry.js).
    const MIN_CUSTOM_MINUTES = 5;
    const MAX_CUSTOM_DAYS = 30;

    /** @var SharingService */
    private $sharingService;

    public function __construct(SharingService $sharingService)
    {
        parent::__construct();

        $this->sharingService = $sharingService;
    }

    /** The link that is live now for the vehicle, or `shared: false`. */
    public function show($deviceId)
    {
        $device = $this->findDevice($deviceId);

        if (!$device) {
            return $this->notFound();
        }

        $this->checkException('sharing', 'view');

        $share = $this->managedShares($device)->first(function (Sharing $sharing) {
            return $sharing->isActive();
        });

        return $this->payload($share);
    }

    /**
     * Create the link. Replaces the vehicle's earlier app link.
     * Body: hours (1 to 12), or expires_at (unix seconds, UTC: 5 minutes to 30 days from now) for a custom end time.
     */
    public function store(Request $request, $deviceId)
    {
        $device = $this->findDevice($deviceId);

        if (!$device) {
            return $this->notFound();
        }

        $this->checkException('sharing', 'store');

        $validator = Validator::make($request->all(), [
            'hours'      => 'required_without:expires_at|integer|min:' . self::MIN_HOURS . '|max:' . self::MAX_HOURS,
            'expires_at' => 'required_without:hours|integer',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'errors' => $validator->errors()], 422);
        }

        if ($request->filled('expires_at')) {
            // Same time zone as Carbon::now() below, so it is stored like an "hours" link
            $expiresAt = Carbon::createFromTimestamp((int) $request->input('expires_at'));

            if ($expiresAt->lt(Carbon::now()->addMinutes(self::MIN_CUSTOM_MINUTES))
                || $expiresAt->gt(Carbon::now()->addDays(self::MAX_CUSTOM_DAYS))) {
                return Response::json([
                    'status'  => 0,
                    'message' => 'The end time must be between ' . self::MIN_CUSTOM_MINUTES . ' minutes and '
                        . self::MAX_CUSTOM_DAYS . ' days from now',
                ], 422);
            }
        } else {
            $expiresAt = Carbon::now()->addHours((int) $request->input('hours'));
        }

        beginTransaction();
        try {
            // one live link per vehicle: drop the earlier ones
            $this->managedShares($device)->each(function (Sharing $sharing) {
                $this->sharingService->remove($sharing);
            });

            $share = $this->sharingService->create($this->user->id, [
                'name'                    => self::SHARE_NAME,
                'expiration_date'         => $expiresAt,
                'delete_after_expiration' => true, // the sharing:clean command removes it later
            ]);

            $this->sharingService->syncDevices($share, [$device]);
        } catch (\Exception $e) {
            rollbackTransaction();

            return Response::json(['status' => 0, 'message' => 'Could not create the link'], 500);
        }
        commitTransaction();

        return $this->payload($share);
    }

    /** Stop sharing now (the link stops working at once). */
    public function destroy($deviceId)
    {
        $device = $this->findDevice($deviceId);

        if (!$device) {
            return $this->notFound();
        }

        $this->checkException('sharing', 'remove');

        $this->managedShares($device)->each(function (Sharing $sharing) {
            $this->sharingService->remove($sharing);
        });

        return Response::json(['status' => 1]);
    }

    protected function findDevice($deviceId)
    {
        return $this->user->accessibleDevices()->where('devices.id', (int) $deviceId)->first();
    }

    protected function notFound()
    {
        return Response::json(['status' => 0, 'message' => 'Device not found'], 404);
    }

    /** The app shares of the logged-in user that include the device. */
    protected function managedShares($device)
    {
        $ids = DB::table('sharing_device_pivot')
            ->where('device_id', $device->id)
            ->where('user_id', $this->user->id)
            ->pluck('sharing_id')
            ->all();

        if (!$ids) {
            return collect();
        }

        return Sharing::whereIn('id', $ids)
            ->where('user_id', $this->user->id)
            ->where('name', self::SHARE_NAME)
            ->orderBy('id', 'desc')
            ->get();
    }

    /**
     * `expires_at` is a true unix timestamp (UTC seconds), so the app can show it in any time zone.
     * @param Sharing|null $share
     */
    protected function payload($share)
    {
        if (!$share) {
            return Response::json(['status' => 1, 'shared' => false]);
        }

        return Response::json([
            'status'     => 1,
            'shared'     => true,
            'url'        => $share->link,
            'expires_at' => (new Carbon($share->expiration_date))->timestamp,
        ]);
    }
}
