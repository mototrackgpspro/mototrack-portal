@extends('Admin.Layouts.default')

{{-- MotoTrack: Device Postmortem (admin only, read only). Controller: App\Http\Controllers\Admin\DevicePostmortemController --}}

@section('styles')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
<style>
    #pm{color:#1f2937;padding-bottom:24px;font-size:13px}
    #pm h3{margin:0 0 4px;font-size:18px;font-weight:600}
    #pm .pm-muted{color:#6b7280;font-size:12px}
    #pm .pm-box{background:#fff;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:16px;overflow:hidden}
    #pm .pm-box h4{margin:0;padding:10px 14px;background:#fdecee;font-size:13px;text-transform:uppercase;letter-spacing:.03em}
    #pm .pm-body{padding:12px 14px}
    #pm form.pm-form{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
    #pm .pm-field{display:flex;flex-direction:column;gap:4px}
    #pm .pm-field label{font-weight:600;font-size:12px;color:#374151}
    #pm .pm-field input{height:34px;border:1px solid #d1d5db;border-radius:6px;padding:0 10px;min-width:220px}
    #pm .pm-btn{height:34px;border:0;border-radius:6px;padding:0 16px;background:#ff4f01;color:#fff;font-weight:600;cursor:pointer}
    #pm .pm-btn.pm-light{background:#f3f4f6;color:#1f2937;border:1px solid #e5e7eb}
    #pm .pm-presets{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}
    #pm .pm-presets button{border:1px solid #e5e7eb;background:#fff;border-radius:14px;padding:3px 12px;font-size:12px;cursor:pointer}
    #pm .pm-presets button:hover,#pm .pm-presets button.pm-preset-active{border-color:#ff4f01;color:#ff4f01;background:#fff7f2;font-weight:600}
    #pm .pm-alert{border-radius:8px;padding:10px 14px;margin-bottom:14px}
    #pm .pm-alert.pm-err{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}
    #pm .pm-alert.pm-note{background:#fef3c7;color:#92400e;border:1px solid #fcd34d}
    #pm .pm-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px}
    #pm .pm-tile{border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;background:#fafafa}
    #pm .pm-tile b{display:block;font-size:20px;font-weight:700;margin-top:2px}
    #pm .pm-tile.pm-main{background:#fff7f2;border-color:#ffd2bd}
    #pm .pm-info{display:grid;grid-template-columns:160px 1fr;gap:6px 12px}
    #pm .pm-info dt{color:#6b7280;font-weight:600}
    #pm .pm-info dd{margin:0;word-break:break-word}
    #pm .pm-find{display:flex;gap:10px;padding:9px 14px;border-top:1px solid #eef0f3}
    #pm .pm-find:first-child{border-top:0}
    #pm .pm-dot{flex:0 0 10px;height:10px;border-radius:50%;margin-top:4px}
    #pm .pm-dot.bad{background:#dc2626}
    #pm .pm-dot.warn{background:#f59e0b}
    #pm .pm-dot.ok{background:#16a34a}
    #pm #pm-map{height:460px}
    #pm .pm-legend{display:flex;gap:14px;flex-wrap:wrap;padding:8px 14px;border-top:1px solid #eef0f3;font-size:12px}
    #pm .pm-legend i{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:5px;vertical-align:-1px}
    #pm table.pm-t{width:100%;border-collapse:collapse;font-size:12px}
    #pm table.pm-t th{text-align:left;font-weight:600;color:#6b7280;padding:7px 8px;border-bottom:1px solid #e5e7eb;white-space:nowrap;background:#fafafa;position:sticky;top:0}
    #pm table.pm-t td{padding:6px 8px;border-bottom:1px solid #f1f3f5;white-space:nowrap}
    #pm table.pm-t tr.pm-flagged td{background:#fffbeb}
    #pm .pm-scroll{max-height:560px;overflow:auto}
    #pm .pm-tag{display:inline-block;padding:1px 7px;border-radius:10px;font-size:11px;font-weight:600;margin-right:3px}
    #pm .pm-tag.no_gps{background:#e5e7eb;color:#374151}
    #pm .pm-tag.drift{background:#ffedd5;color:#c2410c}
    #pm .pm-tag.impossible{background:#fee2e2;color:#b91c1c}
    #pm .pm-tag.fake_gap{background:#fee2e2;color:#b91c1c;border:1px solid #fca5a5}
    #pm .pm-tag.gap{background:#dbeafe;color:#1d4ed8}
    #pm table.pm-t tr.pm-fake-row td{background:#fef2f2}
    #pm .pm-tag.late{background:#ede9fe;color:#6d28d9}
    #pm .pm-tag.weak{background:#fef9c3;color:#a16207}
    #pm .pm-tag.zero{background:#fce7f3;color:#be185d}
    #pm .pm-two{display:grid;grid-template-columns:1fr 1fr;gap:16px}
    @media (max-width:900px){#pm .pm-two{grid-template-columns:1fr}}
    #pm .pm-help li{margin-bottom:4px}
    #pm a.pm-map-link{color:#ff4f01}
</style>
@stop

@section('content')
<div id="pm">
    <h3>Device Postmortem</h3>
    <p class="pm-muted">Check one device from its raw data: where it really is, how far it really moved, and what went wrong (no GPS, fake jumps while parked, offline gaps). Read only. Times are Bangladesh time.</p>

    <div class="pm-box">
        <div class="pm-body">
            <form class="pm-form" method="get" action="{{ route('admin.device_postmortem.index') }}">
                <input type="hidden" id="pm-preset" name="preset" value="{{ request('preset', '') }}">
                <div class="pm-field">
                    <label for="pm-q">Device (IMEI, name, plate or SIM)</label>
                    <input id="pm-q" type="text" name="q" value="{{ $device ? $device->imei : $q }}" placeholder="e.g. 359339077..." required>
                </div>
                <div class="pm-field">
                    <label for="pm-from">From</label>
                    <input id="pm-from" type="datetime-local" name="from" value="{{ date('Y-m-d\TH:i', strtotime($from)) }}">
                </div>
                <div class="pm-field">
                    <label for="pm-to">To</label>
                    <input id="pm-to" type="datetime-local" name="to" value="{{ date('Y-m-d\TH:i', strtotime($to)) }}">
                </div>
                <button class="pm-btn" type="submit">Analyse</button>
            </form>
            <div class="pm-presets">
                <span class="pm-muted" style="align-self:center">Quick period:</span>
                <button type="button" data-preset="night">Last night (8 PM - 8 AM)</button>
                <button type="button" data-preset="today">Today</button>
                <button type="button" data-preset="yesterday">Yesterday</button>
                <button type="button" data-preset="24h">Last 24 hours</button>
                <button type="button" data-preset="7d">Last 7 days</button>
            </div>
        </div>
    </div>

    @if ($periodNote)
        <div class="pm-alert pm-note">{{ $periodNote }}</div>
    @endif

    @if ($error)
        <div class="pm-alert pm-err">{{ $error }}</div>
    @endif

    @if ($matches->count() > 1)
        <div class="pm-box">
            <h4>{{ $matches->count() }} devices match - pick one</h4>
            <div class="pm-scroll">
                <table class="pm-t">
                    <thead><tr><th>Name</th><th>IMEI</th><th>Plate</th><th>SIM</th><th>Owner</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($matches as $m)
                        <tr>
                            <td>{{ $m->name }}</td>
                            <td>{{ $m->imei }}</td>
                            <td>{{ $m->plate_number }}</td>
                            <td>{{ $m->sim_number }}</td>
                            <td>{{ optional($m->users->first())->email }}</td>
                            <td><a class="pm-map-link" href="{{ route('admin.device_postmortem.index', ['device_id' => $m->id, 'from' => date('Y-m-d\TH:i', strtotime($from)), 'to' => date('Y-m-d\TH:i', strtotime($to))]) }}">Analyse</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($device && $result)
        @php
            $s = $result['summary'];
            $t = $result['tracker'];
            $csvUrl = route('admin.device_postmortem.index', ['device_id' => $device->id, 'from' => date('Y-m-d\TH:i', strtotime($from)), 'to' => date('Y-m-d\TH:i', strtotime($to)), 'export' => 'csv']);
            $mapLink = function ($lat, $lng) {
                return 'https://maps.google.com/?q=' . $lat . ',' . $lng;
            };
        @endphp

        @if ($result['truncated'])
            <div class="pm-alert pm-note">This period has more than 100,000 points; only the first 100,000 were analysed. Pick a shorter period for a full check.</div>
        @endif

        <div class="pm-two">
            <div class="pm-box">
                <h4>Device</h4>
                <div class="pm-body">
                    <dl class="pm-info">
                        <dt>Name</dt><dd>{{ $device->name }}</dd>
                        <dt>IMEI</dt><dd>{{ $device->imei }}</dd>
                        <dt>Plate / SIM</dt><dd>{{ $device->plate_number ?: '-' }} / {{ $device->sim_number ?: '-' }}</dd>
                        <dt>Owner</dt><dd>
                            @forelse ($device->users->take(3) as $u)
                                {{ $u->email }}@if ($u->phone_number) ({{ $u->phone_number }})@endif<br>
                            @empty
                                -
                            @endforelse
                        </dd>
                        <dt>Protocol</dt><dd>{{ $t['protocol'] ?: '-' }}</dd>
                        <dt>Expiry</dt><dd>{{ $device->expiration_date ?: '-' }}</dd>
                        <dt>Last connection</dt><dd>
                            {{ $t['last_connect'] ?: 'never' }}
                            @if ($t['minutes_since'] !== null)
                                <span class="pm-muted">({{ $t['minutes_since'] < 60 ? $t['minutes_since'] . ' min ago' : \Tobuli\Services\DevicePostmortem::fmtDuration($t['minutes_since'] * 60) . ' ago' }})</span>
                            @endif
                        </dd>
                    </dl>
                </div>
            </div>

            <div class="pm-box">
                <h4>Where is it really?</h4>
                <div class="pm-body">
                    <dl class="pm-info">
                        <dt>Last GPS fix now</dt><dd>
                            @if ($t['last_lat'] && $t['last_lng'])
                                {{ round($t['last_lat'], 6) }}, {{ round($t['last_lng'], 6) }}
                                <a class="pm-map-link" target="_blank" rel="noopener" href="{{ $mapLink($t['last_lat'], $t['last_lng']) }}">open map</a>
                                <br><span class="pm-muted">at {{ $t['last_time'] }}</span>
                            @else - @endif
                        </dd>
                        <dt>Last GPS in period</dt><dd>
                            @if ($s['last_gps'])
                                {{ round($s['last_gps']['lat'], 6) }}, {{ round($s['last_gps']['lng'], 6) }}
                                <a class="pm-map-link" target="_blank" rel="noopener" href="{{ $mapLink($s['last_gps']['lat'], $s['last_gps']['lng']) }}">open map</a>
                                <br><span class="pm-muted">at {{ $s['last_gps']['time'] }}</span>
                            @else
                                No GPS point in this period
                            @endif
                        </dd>
                        <dt>Last point in period</dt><dd>
                            @if ($s['last_point'])
                                {{ $s['last_point']['time'] }}
                                @if (! $s['last_point']['valid'])
                                    <span class="pm-tag no_gps">no GPS - estimate only</span>
                                @endif
                            @else - @endif
                        </dd>
                    </dl>
                    <p class="pm-muted" style="margin:10px 0 0">Trust only a point with a GPS fix. A "no GPS" point is a guess (often a mobile-tower location) and can be kilometres off.</p>
                </div>
            </div>
        </div>

        <div class="pm-box">
            <h4>Findings</h4>
            @foreach ($result['findings'] as $f)
                <div class="pm-find"><span class="pm-dot {{ $f['level'] }}"></span><div>{{ $f['text'] }}</div></div>
            @endforeach
        </div>

        <div class="pm-box">
            <h4>Numbers for {{ $from }} to {{ $to }}</h4>
            <div class="pm-body">
                <div class="pm-grid">
                    <div class="pm-tile pm-main">Real distance<b>{{ number_format($s['real_km'], 2) }} km</b><span class="pm-muted">GPS points only, no drift / jumps</span></div>
                    <div class="pm-tile">Reports count<b>{{ number_format($s['system_km'], 2) }} km</b><span class="pm-muted">what the distance reports add up</span></div>
                    <div class="pm-tile">Raw GPS sum<b>{{ number_format($s['raw_km'], 2) }} km</b><span class="pm-muted">every GPS point, no filter</span></div>
                    <div class="pm-tile">Device odometer<b>{{ $s['odometer_km'] !== null ? number_format($s['odometer_km'], 2) . ' km' : 'n/a' }}</b><span class="pm-muted">only if the device sends one</span></div>
                    <div class="pm-tile">Points<b>{{ number_format($s['points']) }}</b><span class="pm-muted">{{ number_format($s['gps_points']) }} GPS / {{ number_format($s['no_gps_points']) }} no GPS ({{ $s['no_gps_pct'] }}%)</span></div>
                    <div class="pm-tile">Parked drift<b>{{ $s['drift_points'] }}</b><span class="pm-muted">max {{ number_format($s['max_drift_km'], 2) }} km from the stop</span></div>
                    <div class="pm-tile">Impossible jumps<b>{{ $s['impossible'] }}</b><span class="pm-muted">max {{ number_format($s['max_jump_km'], 2) }} km</span></div>
                    <div class="pm-tile">Offline gaps (10+ min)<b>{{ $s['gaps'] }}</b><span class="pm-muted">longest {{ $s['longest_gap_s'] ? \Tobuli\Services\DevicePostmortem::fmtDuration($s['longest_gap_s']) : '-' }}</span></div>
                    <div class="pm-tile" style="{{ $s['fake_gaps'] > 0 ? 'background:#fef2f2;border-color:#fca5a5' : '' }}">Fake GPS gaps<b style="{{ $s['fake_gaps'] > 0 ? 'color:#b91c1c' : '' }}">{{ number_format($s['fake_gap_km'], 2) }} km</b><span class="pm-muted">{{ $s['fake_gaps'] }} fake gap(s), excluded</span></div>
                    <div class="pm-tile">Max speed<b>{{ round($s['max_speed']) }} km/h</b><span class="pm-muted">GPS points</span></div>
                    <div class="pm-tile">Avg satellites<b>{{ $s['avg_sat'] ?? 'n/a' }}</b><span class="pm-muted">{{ $s['weak_points'] }} weak-signal points</span></div>
                    <div class="pm-tile">Late uploads<b>{{ $s['late_points'] }}</b><span class="pm-muted">stored offline, sent later</span></div>
                    <div class="pm-tile">First / last point<b style="font-size:13px">{{ $s['first_time'] ?? '-' }}</b><span class="pm-muted">{{ $s['last_time'] ?? '-' }}</span></div>
                </div>
            </div>
        </div>

        <div class="pm-box">
            <h4>Map</h4>
            <div id="pm-map"></div>
            <div class="pm-legend">
                <span><i style="background:#2563eb"></i>Route (GPS points)</span>
                <span><i style="background:#f97316"></i>Parked drift (fake location)</span>
                <span><i style="background:#dc2626"></i>Impossible jump</span>
                <span><i style="background:#6b7280"></i>No GPS fix</span>
                <span><i style="background:#16a34a"></i>Ignition on</span>
                <span><i style="background:#111827"></i>Ignition off</span>
                <span><i style="background:#ff4f01"></i>Last GPS fix now</span>
            </div>
        </div>

        <div class="pm-two">
            <div class="pm-box">
                <h4>Offline gaps (longest first)</h4>
                <div class="pm-scroll" style="max-height:300px">
                    <table class="pm-t">
                        <thead><tr><th>From</th><th>To</th><th>Duration</th><th>Moved meanwhile</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse (array_slice($result['gaps'], 0, 50) as $g)
                            <tr class="{{ !empty($g['is_fake']) ? 'pm-fake-row' : '' }}">
                                <td>{{ $g['from'] }}</td>
                                <td>{{ $g['to'] }}</td>
                                <td>{{ \Tobuli\Services\DevicePostmortem::fmtDuration($g['seconds']) }}</td>
                                <td>{{ $g['moved_km'] === null ? '-' : number_format($g['moved_km'], 2) . ' km' }}</td>
                                <td>
                                    @if (!empty($g['is_fake']))
                                        <span class="pm-tag fake_gap">Fake GPS gap ({{ number_format($g['moved_km'], 2) }} km)</span>
                                    @else
                                        <span class="pm-muted">Normal</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="pm-muted">No gap of 10 minutes or more.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="pm-box">
                <h4>Ignition changes</h4>
                <div class="pm-scroll" style="max-height:300px">
                    <table class="pm-t">
                        <thead><tr><th>Time</th><th>Ignition</th><th>Location</th></tr></thead>
                        <tbody>
                        @forelse (array_slice($result['ignition'], 0, 200) as $ig)
                            <tr>
                                <td>{{ $ig['time'] }}</td>
                                <td>{{ $ig['on'] ? 'ON' : 'OFF' }}</td>
                                <td><a class="pm-map-link" target="_blank" rel="noopener" href="{{ $mapLink($ig['lat'], $ig['lng']) }}">{{ round($ig['lat'], 5) }}, {{ round($ig['lng'], 5) }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="pm-muted">This device sends no ignition data in this period.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="pm-box">
            <h4>Every point</h4>
            <div class="pm-body" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
                <label style="margin:0;font-weight:normal"><input type="checkbox" id="pm-only-problems" {{ $result['table_problems_only'] ? 'checked disabled' : '' }}> Problem points only</label>
                <a class="pm-btn pm-light" style="display:inline-flex;align-items:center;text-decoration:none" href="{{ $csvUrl }}">Download CSV (all points)</a>
                <span class="pm-muted" id="pm-count"></span>
                @if ($result['table_problems_only'])
                    <span class="pm-muted">Too many points to list here, so only the problem points are shown. The CSV has all of them.</span>
                @endif
            </div>
            <div class="pm-scroll">
                <table class="pm-t">
                    <thead><tr>
                        <th>Time</th><th>GPS</th><th>Speed</th><th>Sat</th><th>HDOP</th><th>Ignition</th>
                        <th>Jump</th><th>Gap</th><th>Reports m</th><th>Real m</th><th>Problems</th><th>Location</th>
                    </tr></thead>
                    <tbody id="pm-rows"></tbody>
                </table>
            </div>
            <div class="pm-body"><button type="button" class="pm-btn pm-light" id="pm-more" style="display:none">Show more</button></div>
        </div>

        <div class="pm-box">
            <h4>How to read this page</h4>
            <div class="pm-body">
                <ul class="pm-help">
                    <li><b>Real distance</b> uses only points with a GPS fix. While the vehicle stands (3 km/h or less) nothing is added, and the distance is measured from where it stopped. A move that would need more than 150 km/h is ignored as a fake jump.</li>
                    <li><b>Reports count</b> is what the portal's distance reports add up. If it is much higher than the real distance, fake moves (drift while parked) are being counted.</li>
                    <li><span class="pm-tag drift">drift</span> standing vehicle more than 100 m away from where it stopped: a fake location from a weak GPS signal.</li>
                    <li><span class="pm-tag impossible">impossible</span> a jump that would need more than 150 km/h.</li>
                    <li><span class="pm-tag no_gps">no GPS</span> the device had no satellite fix; the location is a guess.</li>
                    <li><span class="pm-tag weak">weak</span> fewer than 4 satellites or HDOP above 5.</li>
                    <li><span class="pm-tag gap">gap</span> nothing received for 10+ minutes before this point (power cut, no network, sleep).</li>
                    <li><span class="pm-tag fake_gap">fake GPS gap</span> an offline gap where the location jumped while parked/stale or disagreed with the tracker odometer (not counted in real distance).</li>
                    <li><span class="pm-tag late">late</span> received 5+ minutes after its GPS time: stored offline and sent later.</li>
                    <li><span class="pm-tag zero">0,0</span> no location at all.</li>
                </ul>
            </div>
        </div>
    @endif
</div>
@stop

@section('javascript')
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
(function () {
    // Quick period buttons fill the two date fields (the browser's own clock, Bangladesh time on our PCs)
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function local(d) {
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }
    var presetInput = document.getElementById('pm-preset');
    var fromInput = document.getElementById('pm-from');
    var toInput = document.getElementById('pm-to');
    function markPreset(name) {
        if (presetInput) presetInput.value = name || '';
        document.querySelectorAll('#pm [data-preset]').forEach(function (b) {
            b.classList.toggle('pm-preset-active', !!name && b.getAttribute('data-preset') === name);
        });
    }
    if (presetInput && presetInput.value) markPreset(presetInput.value);
    if (fromInput) fromInput.addEventListener('change', function () { markPreset(''); });
    if (toInput) toInput.addEventListener('change', function () { markPreset(''); });

    document.querySelectorAll('#pm [data-preset]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var preset = btn.getAttribute('data-preset');
            var now = new Date(), from = new Date(now), to = new Date(now);
            switch (preset) {
                case 'night':
                    // yesterday 8 PM to today 8 AM (before 8 AM: to now)
                    from.setDate(from.getDate() - 1); from.setHours(20, 0, 0, 0);
                    if (now.getHours() >= 8) { to.setHours(8, 0, 0, 0); }
                    break;
                case 'today':
                    from.setHours(0, 0, 0, 0);
                    break;
                case 'yesterday':
                    from.setDate(from.getDate() - 1); from.setHours(0, 0, 0, 0);
                    to = new Date(from); to.setHours(23, 59, 0, 0);
                    break;
                case '24h':
                    from = new Date(now.getTime() - 86400000);
                    break;
                case '7d':
                    from = new Date(now.getTime() - 7 * 86400000);
                    break;
            }
            fromInput.value = local(from);
            toInput.value = local(to);
            markPreset(preset);
        });
    });

    @if (!empty($result))
    var mapData = @json($result['map']);
    var ignition = @json(array_slice($result['ignition'], 0, 500));
    var tracker = @json(['lat' => $result['tracker']['last_lat'], 'lng' => $result['tracker']['last_lng'], 'time' => $result['tracker']['last_time']]);
    var rows = @json($result['table']);

    // ---- map ----
    var map = L.map('pm-map', {zoomControl: true}).setView([23.8, 90.4], 7);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(map);
    var bounds = [];
    if (mapData.line.length) {
        L.polyline(mapData.line, {color: '#2563eb', weight: 3, opacity: .8}).addTo(map);
        bounds = bounds.concat(mapData.line);
    }
    var colors = {drift: '#f97316', impossible: '#dc2626', no_gps: '#6b7280'};
    var names = {drift: 'Parked drift (fake location)', impossible: 'Impossible jump', no_gps: 'No GPS fix'};
    mapData.markers.forEach(function (m) {
        L.circleMarker([m.lat, m.lng], {radius: 5, color: colors[m.kind], fillColor: colors[m.kind], fillOpacity: .85, weight: 1})
            .bindPopup('<b>' + names[m.kind] + '</b><br>' + m.time + '<br>Speed ' + m.speed + ' km/h')
            .addTo(map);
        bounds.push([m.lat, m.lng]);
    });
    ignition.forEach(function (ig) {
        if (!ig.lat && !ig.lng) return;
        var c = ig.on ? '#16a34a' : '#111827';
        L.circleMarker([ig.lat, ig.lng], {radius: 6, color: '#fff', fillColor: c, fillOpacity: 1, weight: 2})
            .bindPopup('<b>Ignition ' + (ig.on ? 'ON' : 'OFF') + '</b><br>' + ig.time).addTo(map);
    });
    if (tracker.lat && tracker.lng) {
        L.circleMarker([tracker.lat, tracker.lng], {radius: 9, color: '#fff', fillColor: '#ff4f01', fillOpacity: 1, weight: 3})
            .bindPopup('<b>Last GPS fix now</b><br>' + (tracker.time || '')).addTo(map);
    }
    if (bounds.length) { map.fitBounds(bounds, {padding: [20, 20], maxZoom: 17}); }
    else if (tracker.lat && tracker.lng) { map.setView([tracker.lat, tracker.lng], 15); }

    // ---- points table (drawn here so a long period does not make a huge page) ----
    var tags = {no_gps: 'no GPS', drift: 'drift', impossible: 'impossible', fake_gap: 'fake GPS gap', gap: 'gap', late: 'late', weak: 'weak', zero: '0,0'};
    var body = document.getElementById('pm-rows'), more = document.getElementById('pm-more');
    var onlyBox = document.getElementById('pm-only-problems'), count = document.getElementById('pm-count');
    var PAGE = 500, shown = 0, list = [];

    function esc(v) { return v === null || v === undefined ? '-' : String(v).replace(/[&<>"]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]; }); }
    function dur(s) { if (s === null || s === undefined) return '-'; if (s < 60) return s + 's'; if (s < 3600) return Math.round(s / 60) + 'm'; return Math.floor(s / 3600) + 'h ' + Math.round((s % 3600) / 60) + 'm'; }
    function meters(m) { if (m === null || m === undefined) return '-'; return m >= 1000 ? (m / 1000).toFixed(2) + ' km' : m + ' m'; }

    function draw(reset) {
        if (reset) {
            list = onlyBox.checked ? rows.filter(function (r) { return r.flags.length; }) : rows;
            shown = 0; body.innerHTML = '';
        }
        var html = '';
        list.slice(shown, shown + PAGE).forEach(function (r) {
            html += '<tr class="' + (r.flags.length ? 'pm-flagged' : '') + '">' +
                '<td>' + esc(r.time) + '</td>' +
                '<td>' + (r.valid ? 'yes' : '<b>no</b>') + '</td>' +
                '<td>' + esc(r.speed) + '</td>' +
                '<td>' + esc(r.sat === null ? null : Math.round(r.sat)) + '</td>' +
                '<td>' + esc(r.hdop) + '</td>' +
                '<td>' + esc(r.ignition) + '</td>' +
                '<td>' + meters(r.jump_m) + '</td>' +
                '<td>' + dur(r.gap_s) + '</td>' +
                '<td>' + esc(r.system_m) + '</td>' +
                '<td>' + esc(r.real_m) + '</td>' +
                '<td>' + r.flags.map(function (f) { return '<span class="pm-tag ' + f + '">' + tags[f] + '</span>'; }).join('') + '</td>' +
                '<td><a class="pm-map-link" target="_blank" rel="noopener" href="https://maps.google.com/?q=' + r.lat + ',' + r.lng + '">' + r.lat.toFixed(5) + ', ' + r.lng.toFixed(5) + '</a></td>' +
                '</tr>';
        });
        body.insertAdjacentHTML('beforeend', html);
        shown = Math.min(shown + PAGE, list.length);
        more.style.display = shown < list.length ? '' : 'none';
        count.textContent = 'Showing ' + shown + ' of ' + list.length + ' points';
    }
    onlyBox.addEventListener('change', function () { draw(true); });
    more.addEventListener('click', function () { draw(false); });
    draw(true);
    @endif
})();
</script>
@stop
