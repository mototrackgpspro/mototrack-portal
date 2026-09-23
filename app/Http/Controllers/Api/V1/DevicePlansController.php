<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Tobuli\Entities\DevicePlan;

class DevicePlansController extends Controller
{
    public function index()
    {
        $items = DevicePlan::active()
            ->orderBy('id')
            ->get()
            ->map(function (DevicePlan $plan) {
                return [
                    'id'              => (int) $plan->id,
                    'title'           => $plan->title,
                    'price'           => $plan->price,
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
