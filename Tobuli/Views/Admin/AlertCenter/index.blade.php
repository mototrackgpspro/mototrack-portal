@extends('Admin.Layouts.default')

@section('content')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>window.MTL = window.L;</script>

<div id="ac" class="ac-wrap">
    {{-- accounts --}}
    <div class="ac-col ac-accounts">
        <div class="ac-title">Account List</div>
        <input type="text" id="ac-acc-search" class="form-control input-sm" placeholder="Search accounts...">
        <div class="ac-acc-list" id="ac-acc-list">
            <a href="javascript:" class="ac-acc active" data-id="">All accounts</a>
            @foreach ($accounts as $a)
                <a href="javascript:" class="ac-acc" data-id="{{ $a['id'] }}" data-s="{{ strtolower($a['name'] . ' ' . $a['phone']) }}">
                    <i class="fa fa-user"></i> {{ $a['name'] }} <span>({{ $a['devices'] }})</span>
                </a>
            @endforeach
        </div>
    </div>

    {{-- alerts --}}
    <div class="ac-col ac-alerts">
        <div class="ac-title">Alerts <span id="ac-count" class="ac-muted"></span></div>
        <div class="ac-filters">
            <input type="text" id="ac-q" class="form-control input-sm" placeholder="Device name / plate / IMEI / SIM">
            <select id="ac-type" class="form-control input-sm">
                <option value="">All alert types</option>
                @foreach ($types as $t)
                    <option value="{{ $t['type'] }}">{{ $t['title'] }}</option>
                @endforeach
            </select>
            <div class="ac-dates">
                <input type="date" id="ac-from" class="form-control input-sm" value="{{ date('Y-m-d', strtotime('-2 days')) }}">
                <span>-</span>
                <input type="date" id="ac-to" class="form-control input-sm" value="{{ date('Y-m-d') }}">
            </div>
            <div class="ac-quick">
                <a href="javascript:" data-days="0">Today</a>
                <a href="javascript:" data-days="1">Yesterday</a>
                <a href="javascript:" data-days="2" class="on">3 days</a>
                <a href="javascript:" data-days="6">7 days</a>
            </div>
            <button type="button" id="ac-search" class="btn btn-primary btn-sm btn-block">Search</button>
        </div>
        <div id="ac-list" class="ac-list"></div>
        <div id="ac-state" class="ac-state"></div>
    </div>

    {{-- map --}}
    <div class="ac-col ac-map-col">
        <div id="ac-map"></div>
        <div id="ac-detail" class="ac-detail" style="display:none"></div>
    </div>
</div>

<style>
    .ac-wrap{display:flex;gap:10px;height:calc(100vh - 150px);min-height:520px}
    .ac-col{background:#fff;border:1px solid #e5e7eb;border-radius:8px;display:flex;flex-direction:column;min-width:0}
    .ac-accounts{flex:0 0 230px;padding:10px}
    .ac-alerts{flex:0 0 370px;padding:10px;overflow:hidden}
    .ac-map-col{flex:1;position:relative;overflow:hidden}
    .ac-title{font-size:15px;font-weight:600;color:#111827;margin-bottom:8px}
    .ac-muted{font-weight:400;color:#6b7280;font-size:12px}
    .ac-acc-list{flex:1;overflow:auto;margin-top:8px}
    .ac-acc{display:block;padding:6px 8px;border-radius:6px;color:#374151;font-size:13px;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ac-acc i{color:#0b4ca3;margin-right:3px}
    .ac-acc span{color:#6b7280}
    .ac-acc:hover{background:#f3f4f6;text-decoration:none}
    .ac-acc.active{background:#e7eef8;color:#0b4ca3;font-weight:600}
    .ac-filters{display:flex;flex-direction:column;gap:6px;margin-bottom:8px}
    .ac-dates{display:flex;align-items:center;gap:6px}
    .ac-quick{display:flex;gap:6px;font-size:12px}
    .ac-quick a{padding:2px 8px;border-radius:10px;background:#f3f4f6;color:#374151;text-decoration:none}
    .ac-quick a.on{background:#e7eef8;color:#0b4ca3}
    .ac-list{flex:1;overflow:auto;padding-right:2px}
    .ac-card{border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;margin-bottom:8px;cursor:pointer;background:#fff}
    .ac-card:hover{border-color:#0b4ca3}
    .ac-card.active{border-color:#0b4ca3;box-shadow:0 0 0 2px #e7eef8}
    .ac-head{display:flex;justify-content:space-between;align-items:center;font-weight:600;font-size:14px;color:#111827;padding-bottom:6px;border-bottom:1px solid #eef0f3;margin-bottom:6px}
    .ac-dot{width:8px;height:8px;border-radius:50%;background:#ee193d;flex:0 0 8px;margin-left:8px}
    .ac-dev{font-weight:600;color:#0b4ca3;font-size:13px}
    .ac-plate{color:#6b7280;font-size:12px}
    .ac-time{font-size:12px;color:#6b7280;margin-top:2px}
    .ac-addr{font-size:12px;color:#374151;margin-top:4px}
    .ac-addr i{color:#ee193d;margin-right:3px}
    .ac-meta{display:flex;flex-wrap:wrap;gap:4px 10px;font-size:11px;color:#6b7280;margin-top:5px}
    .ac-state{text-align:center;color:#6b7280;font-size:13px;padding:6px}
    .ac-state a{cursor:pointer}
    #ac-map{position:absolute;inset:0}
    .ac-detail{position:absolute;left:12px;bottom:12px;z-index:500;background:#fff;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,.25);padding:10px 14px;max-width:360px;font-size:13px}
    .ac-detail h5{margin:0 0 4px;font-size:14px;font-weight:600}
    .ac-detail dl{margin:0;display:grid;grid-template-columns:auto 1fr;gap:2px 10px}
    .ac-detail dt{color:#6b7280;font-weight:400}
    .ac-detail dd{margin:0;word-break:break-word}
    .ac-pin{width:22px;height:22px;border-radius:50% 50% 50% 0;background:#ee193d;transform:rotate(-45deg);border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4)}
    @media (max-width:1100px){.ac-wrap{flex-wrap:wrap;height:auto}.ac-accounts,.ac-alerts{flex:1 1 100%;max-height:420px}.ac-map-col{flex:1 1 100%;height:420px}}
</style>
@stop

@section('javascript')
<script>
(function () {
    var L = window.MTL, $ = window.jQuery;
    var URL_ITEMS = '{{ route("admin.alert_center.items") }}';
    var URL_ADDR  = '{{ route("admin.alert_center.address") }}';
    var state = {account: '', offset: 0, more: false, loading: false, total: 0};
    var map, marker, items = {};

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }

    function initMap() {
        map = L.map('ac-map', {zoomControl: true}).setView([23.8, 90.4], 7);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(map);
    }

    function params(offset) {
        return {account: state.account, q: $('#ac-q').val(), type: $('#ac-type').val(), from: $('#ac-from').val(), to: $('#ac-to').val(), offset: offset};
    }

    function card(it) {
        var d = it.device || {}, owners = (it.owners || []).map(function (o) { return o.name; }).join(', ');
        var meta = [];
        if (it.speed != null) meta.push('<span><i class="fa fa-tachometer"></i> ' + esc(it.speed) + '</span>');
        if (it.alert) meta.push('<span><i class="fa fa-bell-o"></i> ' + esc(it.alert) + '</span>');
        if (it.geofence) meta.push('<span><i class="fa fa-map-o"></i> ' + esc(it.geofence) + '</span>');
        if (d.imei) meta.push('<span>IMEI ' + esc(d.imei) + '</span>');
        if (owners) meta.push('<span><i class="fa fa-user"></i> ' + esc(owners) + '</span>');
        var addr = it.address ? esc(it.address) : (it.lat ? '<span class="ac-loading">Loading address...</span>' : 'No location');
        return '<div class="ac-card" data-id="' + it.id + '">'
            + '<div class="ac-head"><span>' + esc(it.title) + (it.detail ? ' <span class="ac-muted">(' + esc(it.detail) + ')</span>' : '') + '</span><i class="ac-dot"></i></div>'
            + '<div class="ac-dev">' + esc(d.name || '-') + ' <span class="ac-plate">' + (d.plate ? esc(d.plate) : '') + '</span></div>'
            + '<div class="ac-time"><i class="fa fa-clock-o"></i> ' + esc(it.time) + ' &middot; ' + esc(it.ago) + ' ago</div>'
            + '<div class="ac-addr"><i class="fa fa-map-marker"></i><span class="ac-a">' + addr + '</span></div>'
            + '<div class="ac-meta">' + meta.join('') + '</div></div>';
    }

    function loadAddresses($scope) {
        $scope.find('.ac-card').each(function () {
            var $c = $(this), it = items[$c.data('id')];
            if (!it || it.address || !it.lat) return;
            $.getJSON(URL_ADDR, {lat: it.lat, lng: it.lng}, function (r) {
                it.address = r.address || '';
                $c.find('.ac-a').text(it.address || (it.lat + ', ' + it.lng));
            });
        });
    }

    function load(reset) {
        if (state.loading) return;
        state.loading = true;
        if (reset) { state.offset = 0; state.total = 0; $('#ac-list').empty(); }
        $('#ac-state').text('Loading...');

        $.getJSON(URL_ITEMS, params(state.offset), function (r) {
            var $new = $('<div>');
            $.each(r.items, function (i, it) { items[it.id] = it; $new.append(card(it)); });
            $('#ac-list').append($new.children());
            state.total += r.items.length;
            state.offset = r.next;
            state.more = r.more;
            $('#ac-count').text('(' + state.total + (r.more ? '+' : '') + ')');
            $('#ac-state').html(!state.total ? 'No alerts found' : (r.more ? '<a id="ac-more">Load more</a>' : ''));
            loadAddresses($('#ac-list'));
        }).fail(function () {
            $('#ac-state').text('Could not load alerts');
        }).always(function () { state.loading = false; });
    }

    function show(id) {
        var it = items[id]; if (!it) return;
        $('.ac-card').removeClass('active').filter('[data-id="' + id + '"]').addClass('active');
        var d = it.device || {};
        var rows = [['Alert', it.title + (it.detail ? ' (' + it.detail + ')' : '')], ['Device', (d.name || '-') + (d.plate ? ' / ' + d.plate : '')],
            ['Time', it.time], ['Address', it.address || (it.lat ? it.lat + ', ' + it.lng : '-')]];
        if (it.speed != null) rows.push(['Speed', it.speed]);
        if (it.geofence) rows.push(['Geofence', it.geofence]);
        if (it.alert) rows.push(['Alert rule', it.alert]);
        if (d.imei) rows.push(['IMEI', d.imei]);
        if (d.sim) rows.push(['SIM', d.sim]);
        if (d.expiry) rows.push(['Device expiry', d.expiry]);
        if (it.owners && it.owners.length) rows.push(['Customer', it.owners.map(function (o) { return o.name + (o.phone ? ' (' + o.phone + ')' : ''); }).join(', ')]);
        $('#ac-detail').html('<h5>' + esc(it.title) + '</h5><dl>' + rows.map(function (r) { return '<dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + '</dd>'; }).join('') + '</dl>').show();

        if (marker) { map.removeLayer(marker); marker = null; }
        if (it.lat && it.lng) {
            marker = L.marker([it.lat, it.lng], {icon: L.divIcon({className: '', html: '<div class="ac-pin"></div>', iconSize: [22, 22], iconAnchor: [11, 22]})}).addTo(map);
            map.setView([it.lat, it.lng], 16);
        }
    }

    $(function () {
        initMap();
        load(true);

        $('#ac-list').on('click', '.ac-card', function () { show($(this).data('id')); });
        $('#ac-state').on('click', '#ac-more', function () { load(false); });
        $('#ac-list').on('scroll', function () {
            if (state.more && this.scrollTop + this.clientHeight >= this.scrollHeight - 60) load(false);
        });
        $('#ac-search').on('click', function () { load(true); });
        $('#ac-q').on('keydown', function (e) { if (e.which === 13) load(true); });
        $('#ac-type, #ac-from, #ac-to').on('change', function () { load(true); });

        $('#ac-acc-list').on('click', '.ac-acc', function () {
            $('.ac-acc').removeClass('active'); $(this).addClass('active');
            state.account = $(this).data('id') || '';
            load(true);
        });
        $('#ac-acc-search').on('input', function () {
            var s = $.trim(this.value).toLowerCase();
            $('.ac-acc[data-s]').each(function () { $(this).toggle(!s || $(this).attr('data-s').indexOf(s) >= 0); });
        });

        $('.ac-quick a').on('click', function () {
            var days = +$(this).data('days'), end = new Date(), start = new Date();
            if (days === 1) { start.setDate(start.getDate() - 1); end = new Date(start); } else { start.setDate(start.getDate() - days); }
            function f(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
            $('#ac-from').val(f(start)); $('#ac-to').val(f(end));
            $('.ac-quick a').removeClass('on'); $(this).addClass('on');
            load(true);
        });
    });
})();
</script>
@stop
