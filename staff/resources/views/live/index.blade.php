@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
    <style>
        #live { --b:#e6ebf2; --m:#64748b; }
        #live .live-grid { display:grid; grid-template-columns: 360px minmax(0,1fr); gap:18px; align-items:start; }
        @media (max-width: 991px) { #live .live-grid { grid-template-columns: 1fr; } }
        #live .card { background:#fff; border:1px solid var(--b); border-radius:14px; box-shadow:0 8px 24px -14px rgba(15,23,42,.18); }
        #live .side { padding:14px; }
        #live .side h4 { margin:0 0 10px; font-size:15px; font-weight:700; }
        #live .search { width:100%; height:40px; padding:0 12px; border:1px solid var(--b); border-radius:10px; font-size:13px; }
        #live .chips { display:flex; flex-wrap:wrap; gap:6px; margin:10px 0; }
        #live .chip { border:1px solid var(--b); background:#fff; border-radius:999px; padding:3px 10px; font-size:11.5px; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:6px; }
        #live .chip.on { background:#0f172a; color:#fff; border-color:#0f172a; }
        #live .chip i { width:9px; height:9px; border-radius:50%; display:inline-block; }
        #live .list { max-height:560px; overflow:auto; border:1px solid var(--b); border-radius:10px; }
        #live .item { display:flex; gap:10px; align-items:center; padding:10px 12px; border-bottom:1px solid #f1f5f9; cursor:pointer; }
        #live .item:last-child { border-bottom:0; }
        #live .item:hover { background:#f5f9ff; }
        #live .item.sel { background:#eef4ff; }
        #live .item .dot { width:12px; height:12px; border-radius:50%; flex:0 0 auto; }
        #live .item .n { font-weight:650; font-size:13.5px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        #live .item .s { font-size:11.5px; color:var(--m); }
        #live .item .st { margin-left:auto; font-size:11px; font-weight:700; color:#fff; padding:2px 8px; border-radius:999px; white-space:nowrap; }
        #live .empty { padding:24px; text-align:center; color:var(--m); font-size:13px; }
        #live #liveMap { height:420px; border-radius:14px 14px 0 0; }
        #live .detail { padding:16px 18px; }
        #live .detail h3 { margin:0; font-size:18px; font-weight:800; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        #live .detail h3 .st { font-size:12px; color:#fff; padding:3px 10px; border-radius:999px; }
        #live .detail .sub { color:var(--m); font-size:12.5px; margin:4px 0 12px; }
        #live .probs { list-style:none; padding:0; margin:0 0 14px; }
        #live .probs li { padding:9px 12px; border-radius:10px; margin-bottom:6px; font-size:13px; display:flex; gap:8px; }
        #live .probs li.bad { background:#fdecec; color:#8e0000; }
        #live .probs li.warn { background:#fff4e5; color:#8a4b00; }
        #live .probs li.ok { background:#e8f5e9; color:#1b5e20; }
        #live .facts { display:grid; grid-template-columns: repeat(auto-fill, minmax(150px,1fr)); gap:8px; }
        #live .fact { background:#f8fafc; border:1px solid #eef2f7; border-radius:10px; padding:8px 10px; }
        #live .fact small { display:block; color:var(--m); font-size:11px; text-transform:uppercase; letter-spacing:.04em; }
        #live .fact b { font-size:13.5px; }
        #live .acts { margin-top:12px; display:flex; gap:6px; flex-wrap:wrap; }
        #live .top { display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; }
        #live .top h2 { margin:0; font-size:20px; font-weight:800; }
        #live .top .upd { font-size:12px; color:var(--m); }
    </style>
@stop

@section('content')
<div id="live">
    <div class="top">
        <h2>Live Vehicle Status</h2>
        <div class="upd"><span id="liveUpdated">Loading…</span> &nbsp;<a class="staff-btn staff-btn-view" href="javascript:" id="liveRefresh"><i class="fa fa-refresh"></i> Refresh</a></div>
    </div>

    <div class="live-grid">
        <div class="card side">
            <h4>Find vehicle</h4>
            <input type="text" class="search" id="liveSearch" placeholder="Name, plate, IMEI, SIM, customer email or phone">
            <div class="chips" id="liveChips"></div>
            <div class="list" id="liveList"><div class="empty">Loading…</div></div>
        </div>

        <div class="card">
            <div id="liveMap"></div>
            <div class="detail" id="liveDetail">
                <div class="empty">Select a vehicle to see where it is and what is wrong with it.</div>
            </div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
(function () {
    var DATA_URL = @json(route('staff.live.data'));
    var ADDR_URL = @json(route('address.get'));
    var HIST_URL = @json(route('staff.history.locations'));
    var EVT_URL  = @json(route('staff.history.events'));
    var STATUSES = @json($statuses);

    var items = [], markers = {}, selected = null, filter = '', timer = null, addrCache = {};

    var map = L.map('liveMap').setView([23.8103, 90.4125], 7);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
    var layer = L.featureGroup().addTo(map);

    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function $(id) { return document.getElementById(id); }

    function load(fit) {
        var q = $('liveSearch').value.trim();
        $('liveUpdated').textContent = 'Updating…';
        fetch(DATA_URL + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                items = res.items || [];
                $('liveUpdated').textContent = 'Updated ' + new Date().toLocaleTimeString();
                renderChips(); renderList(); renderMap(fit);
                if (selected) {
                    var s = items.find(function (i) { return i.id === selected; });
                    if (s) showDetail(s, false); else { selected = null; $('liveDetail').innerHTML = '<div class="empty">Select a vehicle to see where it is and what is wrong with it.</div>'; }
                } else if (items.length === 1) {
                    select(items[0].id);
                }
            })
            .catch(function () { $('liveUpdated').textContent = 'Could not load data'; });
    }

    function visible() { return items.filter(function (i) { return !filter || i.status === filter; }); }

    function renderChips() {
        var counts = {};
        items.forEach(function (i) { counts[i.status] = (counts[i.status] || 0) + 1; });
        var html = '<span class="chip ' + (!filter ? 'on' : '') + '" data-f="">All ' + items.length + '</span>';
        Object.keys(STATUSES).forEach(function (k) {
            if (!counts[k]) return;
            html += '<span class="chip ' + (filter === k ? 'on' : '') + '" data-f="' + k + '"><i style="background:' + STATUSES[k][1] + '"></i>' + esc(STATUSES[k][0]) + ' ' + counts[k] + '</span>';
        });
        $('liveChips').innerHTML = html;
    }

    function renderList() {
        var list = visible();
        if (!list.length) { $('liveList').innerHTML = '<div class="empty">No vehicles found.</div>'; return; }
        $('liveList').innerHTML = list.map(function (i) {
            return '<div class="item ' + (i.id === selected ? 'sel' : '') + '" data-id="' + i.id + '">'
                + '<span class="dot" style="background:' + i.color + '"></span>'
                + '<div style="min-width:0"><div class="n">' + esc(i.name) + '</div>'
                + '<div class="s">' + esc(i.plate || 'No plate') + ' · ' + esc(i.last_ago) + '</div></div>'
                + '<span class="st" style="background:' + i.color + '">' + esc(i.label) + '</span></div>';
        }).join('');
    }

    function renderMap(fit) {
        layer.clearLayers(); markers = {};
        visible().forEach(function (i) {
            if (!i.has_pos) return;
            var m = L.circleMarker([i.lat, i.lng], { radius: i.id === selected ? 11 : 8, color: '#fff', weight: 2, fillColor: i.color, fillOpacity: 1 })
                .bindTooltip(esc(i.name) + ' – ' + esc(i.label))
                .on('click', function () { select(i.id); });
            m.addTo(layer); markers[i.id] = m;
        });
        if (fit && layer.getLayers().length) map.fitBounds(layer.getBounds(), { padding: [30, 30], maxZoom: 15 });
    }

    function select(id) {
        selected = id;
        var i = items.find(function (x) { return x.id === id; });
        if (!i) return;
        renderList(); renderMap(false);
        showDetail(i, true);
    }

    function showDetail(i, move) {
        if (move && i.has_pos) map.setView([i.lat, i.lng], 16);

        var probs = i.problems.map(function (p) {
            var icon = p[0] === 'ok' ? 'fa-check-circle' : (p[0] === 'bad' ? 'fa-times-circle' : 'fa-exclamation-triangle');
            return '<li class="' + p[0] + '"><i class="fa ' + icon + '"></i><span>' + esc(p[1]) + '</span></li>';
        }).join('');

        var facts = [
            ['Last connection', i.last_seen], ['Last GPS fix', i.gps_time], ['Speed', i.speed + ' km/h'],
            ['Ignition', i.ignition], ['External power', i.power], ['Engine', i.engine],
            ['Backup battery', i.battery], ['Voltage', i.voltage], ['GSM signal', i.gsm], ['Satellites', i.satellites],
            ['Expiry', i.expiry], ['IMEI', i.imei]
        ].map(function (f) { return '<div class="fact"><small>' + f[0] + '</small><b>' + esc(f[1]) + '</b></div>'; }).join('');

        var gmap = i.has_pos ? 'https://www.google.com/maps?q=' + i.lat + ',' + i.lng : null;

        $('liveDetail').innerHTML =
            '<h3>' + esc(i.name) + ' <span class="st" style="background:' + i.color + '">' + esc(i.label) + '</span></h3>'
            + '<div class="sub">' + esc(i.plate || 'No plate') + (i.owner ? ' · ' + esc(i.owner) : '') + (i.owner_phone ? ' · ' + esc(i.owner_phone) : '') + '</div>'
            + '<div class="sub"><i class="fa fa-map-marker"></i> <span id="liveAddr">' + (i.has_pos ? 'Finding address…' : 'No location received yet') + '</span>'
            + (i.has_pos ? ' <span style="color:#94a3b8">(' + i.lat.toFixed(6) + ', ' + i.lng.toFixed(6) + ')</span>' : '') + '</div>'
            + '<ul class="probs">' + probs + '</ul>'
            + '<div class="facts">' + facts + '</div>'
            + '<div class="acts">'
            + (gmap ? '<a class="staff-btn staff-btn-edit" target="_blank" rel="noopener" href="' + gmap + '"><i class="fa fa-map"></i> Google Maps</a>' : '')
            + '<a class="staff-btn staff-btn-view" href="' + HIST_URL + '?device_id=' + i.id + '"><i class="fa fa-road"></i> Location history</a>'
            + '<a class="staff-btn staff-btn-pay" href="' + EVT_URL + '?device_id=' + i.id + '"><i class="fa fa-history"></i> Events</a>'
            + '</div>';

        if (i.has_pos) address(i);
    }

    function address(i) {
        var key = i.lat.toFixed(5) + ',' + i.lng.toFixed(5);
        if (addrCache[key]) { var el = $('liveAddr'); if (el) el.textContent = addrCache[key]; return; }
        fetch(ADDR_URL + '?lat=' + i.lat + '&lon=' + i.lng, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.text(); })
            .then(function (t) {
                var a = String(t || '').trim().replace(/^"|"$/g, '');
                if (!a || a.charAt(0) === '{' || a.charAt(0) === '<') a = 'Address not available';
                addrCache[key] = a;
                var el = $('liveAddr'); if (el && selected === i.id) el.textContent = a;
            })
            .catch(function () { var el = $('liveAddr'); if (el) el.textContent = 'Address not available'; });
    }

    $('liveList').addEventListener('click', function (e) {
        var it = e.target.closest('.item'); if (it) select(parseInt(it.getAttribute('data-id'), 10));
    });
    $('liveChips').addEventListener('click', function (e) {
        var c = e.target.closest('.chip'); if (!c) return;
        filter = c.getAttribute('data-f'); renderChips(); renderList(); renderMap(true);
    });
    $('liveSearch').addEventListener('input', function () {
        clearTimeout(timer); timer = setTimeout(function () { selected = null; load(true); }, 400);
    });
    $('liveRefresh').addEventListener('click', function () { load(false); });

    load(true);
    setInterval(function () { if (!document.hidden) load(false); }, 60000);
})();
</script>
@stop
