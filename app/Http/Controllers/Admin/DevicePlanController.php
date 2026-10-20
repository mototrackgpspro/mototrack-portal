<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ResourseNotFoundException;
use CustomFacades\Validators\AdminDevicePlanValidator;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\DeviceType;
use Tobuli\Helpers\Templates\Builders\DevicePlanTemplate;

class DevicePlanController extends BaseController
{
    public function index()
    {
        $items = DevicePlan::paginate(15);

        return view('admin::DevicePlans.'.(request()->ajax() ? 'table' : 'index'), [
            'items' => $items,
        ]);
    }

    public function create()
    {
        return view('admin::DevicePlans.create', [
            'durationTypes' => DevicePlan::getDurationTypes(),
            'deviceTypes'   => DeviceType::all(),
            'replacers'     => $this->getReplacers(new DevicePlan()),
        ]);
    }

    public function store()
    {
        $this->applyOffer();
        AdminDevicePlanValidator::validate('create', $this->data);
        $item = DevicePlan::create($this->data);

        if (array_key_exists('device_types', $this->data)) {
            $types = empty($this->data['device_types']) ? [] : $this->data['device_types'];
            $item->deviceTypes()->sync($types);
        }

        return response()->json(['status' => 1]);
    }

    public function edit($id)
    {
        $item = DevicePlan::with('deviceTypes')->find($id);

        if (! $item) {
            throw new ResourseNotFoundException(trans('front.device_plan'));
        }

        return view('admin::DevicePlans.edit', [
            'item' => $item,
            'durationTypes' => DevicePlan::getDurationTypes(),
            'deviceTypes'   => DeviceType::all(),
            'replacers'     => $this->getReplacers($item),
        ]);
    }

    public function update()
    {
        $this->applyOffer();
        AdminDevicePlanValidator::validate('update', $this->data);
        $item = DevicePlan::find($this->data['id']);
        $item->update($this->data);

        if (array_key_exists('device_types', $this->data)) {
            $types = empty($this->data['device_types']) ? [] : $this->data['device_types'];
            $item->deviceTypes()->sync($types);
        }

        return response()->json(['status' => 1]);
    }

    public function destroy()
    {
        $item = DevicePlan::find($this->data['id'] ?? null);

        if (! $item) {
            throw new ResourseNotFoundException(trans('front.device_plan'));
        }

        $item->delete();

        return response()->json(['status' => 1]);
    }

    public function toggleActive()
    {
        $status = settings('main_settings.enable_device_plans') ?? false;
        settings('main_settings.enable_device_plans', ! $status);

        return response()->json(['status' => 1]);
    }

    public function toggleGroup()
    {
        $status = settings('main_settings.group_device_plans') ?? false;
        settings('main_settings.group_device_plans', ! $status);

        return response()->json(['status' => 1]);
    }

    /**
     * MotoTrack: the form sends the regular price and discount %.
     * `price` (what the customer pays everywhere: web, app, payment links) = regular price - discount.
     */
    private function applyOffer(): void
    {
        if (array_key_exists('regular_price', $this->data) && $this->data['regular_price'] !== '' && $this->data['regular_price'] !== null) {
            $discount = $this->data['discount_percent'] ?? 0;
            $discount = ($discount === '' || $discount === null) ? 0 : min(100, max(0, (float) $discount));

            $this->data['regular_price']    = round((float) $this->data['regular_price'], 2);
            $this->data['discount_percent'] = $discount;
            $this->data['price']            = DevicePlan::priceAfterDiscount($this->data['regular_price'], $discount);
        }

        if (array_key_exists('bonus_value', $this->data)) {
            $this->data['bonus_value'] = max(0, (int) $this->data['bonus_value']); // free months
            $this->data['bonus_type']  = 'months';
        }
    }

    private function getReplacers(DevicePlan $item): array
    {
        return (new DevicePlanTemplate())->getPlaceholders($item);
    }
}
