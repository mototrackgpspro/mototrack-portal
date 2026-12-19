<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Tobuli\Entities\Tutorial;

/**
 * The tutorial videos for the mobile app (Account > Tutorials): active ones, in the order the admin chose.
 * Added by the admin in Admin > Tutorials. Read only for the app; no cache, the list is short and changes by hand.
 */
class TutorialsController extends Controller
{
    public function index()
    {
        $items = Tutorial::where('active', 1)
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->map(function ($tutorial) {
                return [
                    'id'          => (int) $tutorial->id,
                    'title'       => (string) $tutorial->title,
                    'description' => (string) $tutorial->description,
                    'youtube_url' => (string) $tutorial->youtube_url,
                    'sort_order'  => (int) $tutorial->order,
                ];
            })
            ->values();

        return response()->json(['status' => 1, 'items' => $items], 200);
    }
}
