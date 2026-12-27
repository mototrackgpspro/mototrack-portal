<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Tobuli\Entities\DevicePlan;

class DevicePlansController extends Controller
{
    use CachesApiJson;

    public function index()
    {
        // MotoTrack: never cached - the plans and prices are read live from the database on each call, so a price
        // changed in the admin shows in the app at once
        return $this->buildIndex();
    }

    protected function buildIndex()
    {
        if ($this->user && $this->user->isSubAccount()) {
            return response()->json([
                'status' => 1,
                'items'  => [],
            ], 200);
        }

        // MotoTrack: admin / manager see every plan; a normal user sees the plans assigned to them
        // (Admin -> Users -> Device plans), or every plan when none is assigned (DevicePlan::scopeForUser)
        $items = DevicePlan::active()
            ->with('deviceTypes')
            ->forUser($this->user)
            ->orderBy('price', 'asc') // MotoTrack: cheapest plan first
            ->orderBy('id')
            ->get()
            ->map(function (DevicePlan $plan) {
                return [
                    'id'              => (int) $plan->id,
                    'title'           => $plan->title,
                    'price'           => $plan->price,
                    // MotoTrack offers (price above is already after the discount)
                    'regular_price'    => $plan->regular_price !== null ? (float) $plan->regular_price : (float) $plan->price,
                    'discount_percent' => (float) $plan->discount_percent,
                    'free_months'      => $plan->free_months,
                    'offer_text'       => $plan->offer_text,
                    'duration_type'   => $plan->duration_type,
                    'duration_value'  => $plan->duration_value,
                    'duration_text'   => $plan->duration_text,
                    'description'     => $plan->description,
                    'formatted_price' => $plan->formatPriceDuration(),
                    'device_types'    => $plan->deviceTypes->map(function ($type) {
                        return [
                            'id'    => (int) $type->id,
                            'title' => $type->title,
                        ];
                    }),
                ];
            })
            ->values();

        return response()->json([
            'status' => 1,
            'items'  => $items,
        ], 200);
    }
}
