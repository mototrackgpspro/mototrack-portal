<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use CustomFacades\ModalHelpers\AlertApiModalHelper;
use CustomFacades\ModalHelpers\EventModalHelper;

class EventsController extends Controller {

    public function index()
    {
        $data = $this->data;
        $data['user'] = $this->user;

        $events = EventModalHelper::lookup($data);

        return $this->api ? ['status' => 1, 'items' => $events] : view('front::Events.index')->with(['events' => $events]);
    }

    public function doDestroy() {
        return view('front::Events.destroy')->with([
            'id' => request()->get('id', null)
        ]);
    }

    public function destroy()
    {
        EventModalHelper::destroy(request()->get('id', null));

        return ['status' => 1];
    }

    public function overspeedAlerts()
    {
        return AlertApiModalHelper::overspeed();
    }

    public function harshAccelerationAlerts()
    {
        return AlertApiModalHelper::harshAcceleration();
    }

    public function harshBrakeAlerts()
    {
        return AlertApiModalHelper::harshBraking();
    }
}