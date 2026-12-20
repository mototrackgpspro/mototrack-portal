<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Support\ReportTime;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;
use Tobuli\Services\DeviceDistance;
use Tobuli\Services\KmCalibration;

/**
 * MotoTrack: dashboard odometer readings of a vehicle (see Tobuli\Services\KmCalibration).
 */
class KmCalibrationController extends Controller
{
    public function index()
    {
        $device = $this->device();
        $readings = $this->readings($device->id);

        foreach ($readings as $reading) {
            $reading->shown_at = ReportTime::show($reading->read_at, 'Y-m-d H:i');
        }

        return view('front::KmCalibration.index', [
            'device'   => $device,
            'readings' => $readings,
            'result'   => KmCalibration::calculate($readings->all()),
        ]);
    }

    public function store()
    {
        $device = $this->device();

        request()->validate([
            'odometer_km' => 'required|numeric|min:0|max:99999999',
            'read_at'     => 'required|date',
        ]);

        $odometer = round((float) request('odometer_km'), 1);
        $readAt = ReportTime::from(request('read_at'));

        if (strtotime($readAt) > time() + 300) {
            return $this->refuse('The time of the reading is in the future.');
        }

        $readings = $this->readings($device->id);
        $before = $readings->filter(function ($r) use ($readAt) { return $r->read_at < $readAt; })->last();
        $after = $readings->first(function ($r) use ($readAt) { return $r->read_at >= $readAt; });

        if (($before && $odometer < $before->odometer_km) || ($after && $odometer > $after->odometer_km)) {
            return $this->refuse('An odometer only goes up: this reading does not fit between the others. Check the number and time.');
        }

        // a reading far from what GPS measured since the one before is a typing mistake
        if ($before) {
            $gps = $this->gpsKm($device, $before->read_at, $readAt);
            $dash = $odometer - $before->odometer_km;

            if (abs($dash - $gps) > max(50, $gps * 2 * KmCalibration::MAX_DEVIATION)) {
                return $this->refuse(sprintf('The dashboard moved %.0f km but GPS measured %.0f km since the reading before. Check the number and time.', $dash, $gps));
            }
        }

        DB::table(KmCalibration::TABLE)->insert([
            'device_id'   => $device->id,
            'odometer_km' => $odometer,
            'read_at'     => $readAt,
            'user_id'     => $this->user->id,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        $this->measure($device);

        return redirect()->route('km_calibration.index', ['device_id' => $device->id]);
    }

    public function destroy()
    {
        $device = $this->device();

        DB::table(KmCalibration::TABLE)
            ->where('device_id', $device->id)
            ->where('id', (int) request('id'))
            ->delete();

        $this->measure($device);

        return redirect()->route('km_calibration.index', ['device_id' => $device->id]);
    }

    protected function device(): Device
    {
        $device = Device::find((int) request('device_id'));

        $this->checkException('devices', 'update', $device);

        return $device;
    }

    protected function readings(int $deviceId)
    {
        return DB::table(KmCalibration::TABLE)->where('device_id', $deviceId)->orderBy('read_at')->orderBy('id')->get();
    }

    /** stores the GPS km between each reading and the one before it, where it changed or is new */
    protected function measure(Device $device): void
    {
        $previous = null;

        foreach ($this->readings($device->id) as $reading) {
            $gps = $previous ? $this->gpsKm($device, $previous->read_at, $reading->read_at) : null;

            DB::table(KmCalibration::TABLE)->where('id', $reading->id)->update(['gps_km' => $gps]);

            $previous = $reading;
        }

        KmCalibration::forget();
    }

    /** uncorrected GPS km after $from up to $to */
    protected function gpsKm(Device $device, string $from, string $to): float
    {
        $from = date('Y-m-d H:i:s', strtotime($from) + 1);
        $km = 0.0;

        foreach (DeviceDistance::instance()->hourly($device, $from, $to, false) as $v) {
            $km += $v['drive'] + $v['gap'];
        }

        return round($km, 3);
    }

    protected function refuse(string $message)
    {
        return back()->withInput()->withErrors(['odometer_km' => $message]);
    }
}
