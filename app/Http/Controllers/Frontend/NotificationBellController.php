<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Transformers\Event\EventLatestTransformer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Event;
use Tobuli\Services\FractalTransformerService;

/**
 * Header bell: list of alert notifications already sent to the logged-in user.
 * A user only sees events of his own alerts for devices assigned to him.
 */
class NotificationBellController extends Controller
{
    const LIMIT = 50;

    public function index(FractalTransformerService $transformerService)
    {
        $lastReadAt = $this->lastReadAt();

        $events = $this->query()
            ->with(['device', 'geofence', 'alert'])
            ->orderBy('events.id', 'desc')
            ->limit(self::LIMIT)
            ->get();

        // unread = created after the user last opened the bell (compared on the models, not on
        // serialized dates, so the date format of the JSON doesn't matter)
        $unreadIds = [];
        foreach ($events as $event) {
            if (strtotime((string) $event->getRawOriginal('created_at')) > strtotime($this->unreadSince($lastReadAt)))
                $unreadIds[$event->id] = true;
        }

        $items = $transformerService->collection($events, EventLatestTransformer::class)->toArray();
        $items = $items['data'] ?? $items;

        $items = array_map(function ($item) use ($unreadIds) {
            return [
                'id'       => $item['id'] ?? null,
                'message'  => $item['message'] ?? '',
                'device'   => $item['device']['name'] ?? '',
                'geofence' => $item['geofence']['name'] ?? null,
                'speed'    => $item['speed'] ?? null,
                'time'     => $item['time'] ?? '',
                'color'    => $item['color'] ?? null,
                'unread'   => isset($unreadIds[$item['id'] ?? 0]),
                // location of the event, used to show it on the map when the item is clicked
                'lat'      => isset($item['latitude']) ? (float) $item['latitude'] : null,
                'lng'      => isset($item['longitude']) ? (float) $item['longitude'] : null,
            ];
        }, $items);

        return response()->json([
            'status' => 1,
            'unread' => $this->unreadCount($lastReadAt),
            'items'  => $items,
        ]);
    }

    public function count()
    {
        return response()->json([
            'status' => 1,
            'unread' => $this->unreadCount($this->lastReadAt()),
        ]);
    }

    public function read()
    {
        Cache::forever($this->cacheKey(), date('Y-m-d H:i:s'));

        return response()->json(['status' => 1, 'unread' => 0]);
    }

    /**
     * Only this user's alert events, only for devices assigned to this user.
     */
    protected function query()
    {
        $userId = $this->user->id;

        return Event::query()
            ->where('events.user_id', $userId)
            ->whereNull('events.silent')
            ->whereIn('events.device_id', function ($q) use ($userId) {
                $q->select('device_id')
                    ->from('user_device_pivot')
                    ->where('user_id', $userId);
            });
    }

    protected function unreadCount($lastReadAt)
    {
        $count = $this->query()
            ->where('events.created_at', '>', $this->unreadSince($lastReadAt))
            ->count();

        return min($count, 99);
    }

    /**
     * Before the bell is opened for the first time, only the last 24 hours count as unread.
     */
    protected function unreadSince($lastReadAt)
    {
        return $lastReadAt ?: date('Y-m-d H:i:s', strtotime('-1 day'));
    }

    protected function lastReadAt()
    {
        return Cache::get($this->cacheKey());
    }

    protected function cacheKey()
    {
        return 'notification_bell.read_at.' . $this->user->id;
    }
}
