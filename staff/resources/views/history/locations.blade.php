@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
    <style>#staffHistoryMap { height: 460px; border-radius: 8px; margin-bottom: 14px; }</style>
@stop

@section('content')
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Location History</div></div>
        <div class="panel-body">
            @include('staff::history.filter')

            @if ($device)
                <p>
                    <strong>{{ $device->name }}</strong>
                    &middot; {{ count($points) }} points
                    &middot; {{ number_format($distance, 2) }} km
                    &middot; max {{ $maxSpeed }} km/h
                    @if ($truncated) <span class="label badge-soon">Showing the first {{ count($points) }} points - choose a shorter period</span> @endif
                </p>

                @if (count($points))
                    <div id="staffHistoryMap"></div>

                    <div class="table-responsive" style="max-height:420px; overflow:auto">
                        <table class="table table-list">
                            <thead><tr><th>Time</th><th>Speed (km/h)</th><th>Latitude</th><th>Longitude</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($points as $i => $p)
                                <tr>
                                    <td>{{ $p['time'] }}</td>
                                    <td>{{ $p['speed'] }}</td>
                                    <td>{{ $p['lat'] }}</td>
                                    <td>{{ $p['lng'] }}</td>
                                    <td><a href="javascript:" onclick="staffShowPoint({{ $i }})">Show</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="alert alert-info">No locations for this vehicle in the selected period.</div>
                @endif
            @else
                <p class="staff-muted">Select a vehicle and a period.</p>
            @endif
        </div>
    </div>
@stop

@section('javascript')
@if ($device && count($points))
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
    var staffPoints = @json($points);
    var staffMap = L.map('staffHistoryMap');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(staffMap);

    var latlngs = staffPoints.map(function (p) { return [p.lat, p.lng]; });
    var line = L.polyline(latlngs, { color: '#d32f2f', weight: 4 }).addTo(staffMap);
    L.circleMarker(latlngs[0], { radius: 7, color: '#2e7d32', fillOpacity: 1 }).addTo(staffMap).bindPopup('Start: ' + staffPoints[0].time);
    L.circleMarker(latlngs[latlngs.length - 1], { radius: 7, color: '#d32f2f', fillOpacity: 1 }).addTo(staffMap).bindPopup('End: ' + staffPoints[staffPoints.length - 1].time);
    staffMap.fitBounds(line.getBounds(), { padding: [20, 20] });

    var staffMarker = null;
    function staffShowPoint(i) {
        var p = staffPoints[i];
        if (staffMarker) staffMap.removeLayer(staffMarker);
        staffMarker = L.marker([p.lat, p.lng]).addTo(staffMap).bindPopup(p.time + '<br>' + p.speed + ' km/h').openPopup();
        staffMap.setView([p.lat, p.lng], 16);
        document.getElementById('staffHistoryMap').scrollIntoView({ behavior: 'smooth' });
    }
</script>
@endif
@stop
