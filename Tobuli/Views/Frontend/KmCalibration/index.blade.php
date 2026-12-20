<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Odometer readings - {{ $device->name }}</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 24px 16px; background: #f4f6f8; color: #1f2933; }
        main { max-width: 640px; margin: 0 auto; background: #fff; padding: 24px; border-radius: 8px; }
        h1 { font-size: 20px; margin: 0 0 12px; }
        label { display: block; font-size: 13px; margin: 12px 0 4px; }
        input { width: 100%; box-sizing: border-box; padding: 9px; border: 1px solid #c5ccd3; border-radius: 4px; }
        button { padding: 9px 16px; border: 0; border-radius: 4px; background: #1d6fd8; color: #fff; cursor: pointer; }
        button.link { background: none; color: #b42318; padding: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 14px; }
        th, td { text-align: left; padding: 8px 4px; border-bottom: 1px solid #e4e7eb; }
        .note { background: #eef4ff; padding: 12px; border-radius: 4px; font-size: 14px; }
        .error { color: #b42318; font-size: 14px; }
    </style>
</head>
<body>
<main>
    <h1>Odometer readings: {{ $device->name }}</h1>

    <p class="note">
        @if ($result['status'] === 'ok')
            Correction in use: <b>&times; {{ number_format($result['factor'], 4) }}</b>
            ({{ number_format($result['dash_km']) }} km on the dashboard, {{ number_format($result['gps_km']) }} km by GPS).
            It applies to all km of this vehicle, past dates too.
        @elseif ($result['status'] === 'implausible')
            No correction: the readings differ from GPS by more than {{ \Tobuli\Services\KmCalibration::MAX_DEVIATION * 100 }}%. Check them.
        @else
            No correction yet: km are plain GPS km. It starts when the first and last reading are at least
            {{ \Tobuli\Services\KmCalibration::MIN_KM }} km of driving apart
            (now {{ number_format($result['gps_km']) }} km).
        @endif
    </p>

    <form method="post" action="{{ route('km_calibration.store') }}">
        @csrf
        <input type="hidden" name="device_id" value="{{ $device->id }}">

        <label for="odometer_km">Dashboard odometer (km)</label>
        <input type="number" step="0.1" min="0" id="odometer_km" name="odometer_km" value="{{ old('odometer_km') }}" required>

        <label for="read_at">Date and time you read it</label>
        <input type="datetime-local" id="read_at" name="read_at" value="{{ old('read_at') }}" required>

        @foreach ($errors->all() as $error)
            <p class="error">{{ $error }}</p>
        @endforeach

        <p><button type="submit">Add reading</button></p>
    </form>

    @if (count($readings))
        <table>
            <tr><th>Read at</th><th>Dashboard km</th><th>GPS km since the one before</th><th></th></tr>
            @foreach ($readings as $reading)
                <tr>
                    <td>{{ $reading->shown_at }}</td>
                    <td>{{ number_format($reading->odometer_km, 1) }}</td>
                    <td>{{ $reading->gps_km === null ? '-' : number_format($reading->gps_km, 1) }}</td>
                    <td>
                        <form method="post" action="{{ route('km_calibration.destroy') }}" onsubmit="return confirm('Delete this reading?')">
                            @csrf
                            <input type="hidden" name="device_id" value="{{ $device->id }}">
                            <input type="hidden" name="id" value="{{ $reading->id }}">
                            <button type="submit" class="link">Delete</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    <p><a href="{{ route('playback.index', ['device_id' => $device->id]) }}">Back to Playback</a></p>
</main>
</body>
</html>
