<!DOCTYPE html>
<html lang="{{ Language::iso() }}">
<head>
    @include('Frontend.Layouts.partials.head')
    @yield('styles')
</head>

{{-- the left menu rail is shown for every user; the Accounts panel for everyone allowed to see it (admin / users permission), also while it has no accounts yet --}}
<body style="overflow: hidden;" class="adminrail-open{{ isset($user_panel_users) ? ' userpanel-open' : '' }}">

<style>
    /* front sidebar full height — like the admin panel sidebar */
    #sidebar{
        top: calc(var(--topnav-h, 56px) - 13px);
        bottom:0;
        height:auto;
        max-height:none !important;
    }
    /* users panel starts right under the header (overrides its inline top) */
    #usersPanel{ top: var(--topnav-h, 56px) !important; }
</style>

@include('Frontend.Popups.index_banners_top')
@include('Frontend.Layouts.partials.loading')
@include('Frontend.Layouts.partials.header')

@include('Frontend.Layouts.partials.admin_icon_rail')
@if(isset($user_panel_users))
    @include('Frontend.Layouts.partials.user_list_panel')
@endif
@include('Frontend.Layouts.partials.theme_red')
@include('Frontend.Layouts.partials.mt_map_panels')

{{-- Click a vehicle in the list: the map shows only that vehicle (live status / movement keep updating).
     Click it again (or the chip on the map) to show all vehicles. Display only: no data or tracking logic is touched,
     nothing is saved - it just hides the other markers while one vehicle is selected. --}}
<style>
    body.mt-isolate .leaflet-marker-pane .leaf-device-marker:not(.leaf-device-selected),
    body.mt-isolate .leaflet-marker-pane .marker-cluster{ display:none !important; }
    #mtIsolateChip{
        display:none; position:fixed; top:calc(var(--topnav-h, 56px) + 14px); left:50%; transform:translateX(-50%);
        z-index:1200; background:#fff; color:#1f2937; border:1px solid #e5e7eb; border-radius:999px;
        padding:7px 8px 7px 16px; font-size:13px; font-weight:600; box-shadow:0 6px 18px rgba(0,0,0,.15);
        align-items:center; gap:10px; white-space:nowrap;
    }
    body.mt-isolate #mtIsolateChip{ display:flex; }
    #mtIsolateChip button{
        border:0; background:#e11d2e; color:#fff; border-radius:999px; padding:5px 12px; font-size:12px; font-weight:700; cursor:pointer;
    }
</style>
<script>
(function () {
    function selected() {
        try { return window.app && app.devices && app.devices.getSelected ? app.devices.getSelected() : null; } catch (e) { return null; }
    }
    function init() {
        var chip = document.createElement('div');
        chip.id = 'mtIsolateChip';
        chip.innerHTML = '<span>Showing 1 vehicle</span><button type="button">Show all</button>';
        document.body.appendChild(chip);
        chip.querySelector('button').addEventListener('click', function () {
            var id = selected();
            try { if (id) app.devices.select(id); } catch (e) {}   // same call as clicking the selected row again
        });
        // while one vehicle is selected: zoom to it once (so it is not hidden inside a cluster).
        // (The forced slide animation was removed on 15 Dec 2026: when the map redrew its markers in the middle of a
        // slide, the animation stopped half way and the vehicle stayed drawn tens of metres away from its real GPS point.)
        var zoomedFor = null;
        setInterval(function () {
            var id = selected();
            document.body.classList.toggle('mt-isolate', !!id);
            if (!window.app || !app.settings || !app.map) return;

            if (!id) { zoomedFor = null; return; }
            if (zoomedFor === id) return;
            try {
                var device = app.devices.get(id);
                if (device && device.getLatLng && device.getLatLng()) {
                    zoomedFor = id;
                    app.map.setView(device.getLatLng(), Math.max(app.map.getZoom(), 16));
                }
            } catch (e) {}
        }, 400);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

    // Safety net: every marker must stand exactly on its device's last GPS point. If a move animation was cut off
    // (marker redrawn or taken off the map while sliding), put the marker back on the real point.
    setInterval(function () {
        if (!window.app || !app.map || !app.devices || !app.devices.getItems || !window.L) return;
        var now = (window.performance && performance.now) ? performance.now() : 0;
        $.each(app.devices.getItems() || [], function (i, device) {
            try {
                if (!device || !device.isLayerVisible || !device.isLayerVisible()) return;
                var lat = parseFloat(device.lat), lng = parseFloat(device.lng);
                if (!isFinite(lat) || !isFinite(lng)) return;
                var layer = device.getLayer();
                if (!layer || !layer.getLatLng) return;
                if (layer._slideToUntil && layer._slideToUntil > now - 300) return;   // a slide is still running
                var cur = layer.getLatLng();
                if (Math.abs(cur.lat - lat) > 0.000002 || Math.abs(cur.lng - lng) > 0.000002) {
                    layer.setLatLng(L.latLng(lat, lng));
                }
            } catch (e) {}
        });
    }, 3000);
})();
</script>

@include('Frontend.Layouts.partials.map_footer')

<div id="sidebar">

    <a class="btn-collapse" onclick="app.changeSetting('toggleSidebar'); if(app.updateCssState) app.updateCssState();"><i></i></a>

    <div class="sidebar-content" style="margin-top: 13px">
        <ul class="nav nav-tabs nav-default">
            <li role="presentation" class="active">
                <a href="#objects_tab" type="button" data-toggle="tab">Devices</a>
            </li>
            @if(Auth::user()->perm('events', 'view'))
                {{-- MotoTrack: the events list is shown as "Notifications" --}}
                <li role="presentation">
                    <a href="#events_tab" type="button" data-toggle="tab">Notifications</a>
                </li>
            @endif
            <li role="presentation">
                <a href="#history_tab" type="button" data-toggle="tab">{!!trans('front.history')!!}</a>
            </li>
            {{-- hidden, import for correct tab work (shown, hidden evenets) --}}
            <li role="presentation" class="hidden"><a href="#alerts_tab" data-toggle="tab"></a></li>
            @if(Auth::user()->perm('geofences', 'view'))
                <li role="presentation"><a href="#geofencing_tab" type="button" data-toggle="tab">Geofence</a></li>
            @else
                <li role="presentation" class="hidden"><a href="#geofencing_tab" data-toggle="tab"></a></li>
            @endif
            <li role="presentation" class="hidden"><a href="#geofencing_create" data-toggle="tab"></a></li>
            <li role="presentation" class="hidden"><a href="#geofencing_edit" data-toggle="tab"></a></li>
            <li role="presentation" class="hidden"><a href="#routes_tab" data-toggle="tab"></a></li>
            <li role="presentation" class="hidden"><a href="#routes_create" data-toggle="tab"></a></li>
            <li role="presentation" class="hidden"><a href="#routes_edit" data-toggle="tab"></a></li>
            <li role="presentation" class="hidden"><a href="#pois_tab" data-toggle="tab"></a></li>
            <li role="presentation" class="hidden"><a href="#pois_create" data-toggle="tab"></a></li>
            <li role="presentation" class="hidden"><a href="#pois_edit" data-toggle="tab"></a></li>
        </ul>

        @yield('items')
    </div>
</div>

<div id="mapWrap">
    <div id="map"></div>
    <div id="map-controls">
        <div>
            <div class="btn-group-vertical" role="group">
                <button type="button" class="btn" onclick="app.mapFull();">
                    <span class="icon map-expand"></span>
                </button>
            </div>
        </div>

        <div>
            <div class="btn-group-vertical" data-position="fixed" role="group">
                <button type="button" class="btn" onClick="$('.leaflet-control-layers').toggleClass('leaflet-control-layers-expanded');">
                    <span class="icon map-change"></span>
                </button>
            </div>
        </div>

        <div>
            <div class="btn-group-vertical" role="group">
                <button type="button" class="btn" onclick="app.zoomIn();"><span class="icon zoomIn"></span></button>
                <button type="button" class="btn" onclick="app.zoomOut();"><span class="icon zoomOut"></span></button>
            </div>
        </div>

        <div id="map-controls-layers">
            <div class="btn-group-vertical" role="group" data-toggle="buttons">
                <label class="btn">
                    <input id="clusterDevice" type="checkbox" autocomplete="off" onchange="app.changeSetting('clusterDevice', this.checked);">
                    <span class="icon group-devices"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="Devices">
                    <input id="showDevice" type="checkbox" autocomplete="off" onchange="app.changeSetting('showDevice', this.checked);">
                    <span class="icon devices"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.geofences')!!}">
                    <input id="showGeofences" type="checkbox" autocomplete="off" onchange="app.changeSetting('showGeofences', this.checked);">
                    <span class="icon geofences"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.routes')!!}">
                    <input id="showRoutes" type="checkbox" autocomplete="off" onchange="app.changeSetting('showRoutes', this.checked);">
                    <span class="icon routes"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.poi')!!}">
                    <input id="showPoi" type="checkbox" autocomplete="off" onchange="app.changeSetting('showPoi', this.checked);">
                    <span class="icon poi"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.show_names')!!}">
                    <input id="showNames" type="checkbox" autocomplete="off" onchange="app.changeSetting('showNames', this.checked);">
                    <span class="icon show-name"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.show_tails')!!}">
                    <input id="showTail" type="checkbox" autocomplete="off" onchange="app.changeSetting('showTail', this.checked);">
                    <span class="icon show-tail"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.live_traffic')!!}">
                    <input id="showTraffic" type="checkbox" autocomplete="off" onchange="app.changeSetting('showTraffic', this.checked);">
                    <span class="icon traffic"></span>
                </label>

                @if (config('addon.html_geolocation'))
                    <button type="button" class="btn" onclick="app.getMyLocation();"><span class="icon icon-fa fa-dot-circle-o"></span></button>
                @endif
            </div>
        </div>

        <div id="history-control-layers" style="display: none;">
            <div class="btn-group-vertical" role="group" data-toggle="buttons">
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.route')!!}">
                    <input id="showHistoryRoute" type="checkbox" autocomplete="off" onchange="app.changeSetting('showHistoryRoute', this.checked);">
                    <span class="icon routes"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.arrows')!!}">
                    <input id="showHistoryArrow" type="checkbox" autocomplete="off" onchange="app.changeSetting('showHistoryArrow', this.checked);">
                    <span class="icon device"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.stops')!!}">
                    <input id="showHistoryStop" type="checkbox" autocomplete="off" onchange="app.changeSetting('showHistoryStop', this.checked);">
                    <span class="icon parking"></span>
                </label>
                <label class="btn" data-toggle="tooltip" data-placement="left" title="{!!trans('front.events')!!}">
                    <input id="showHistoryEvent" type="checkbox" autocomplete="off" onchange="app.changeSetting('showHistoryEvent', this.checked);">
                    <span class="icon event"></span>
                </label>
            </div>
        </div>
    </div>
</div>

<a class="ajax-popup-link hidden"></a>
<input id="upload_file" type="file" style="display: none;" onchange=""/>

@include('Frontend.Layouts.partials.trans')

@yield('self-scripts')

@include('Frontend.Layouts.partials.mt_tint_icon')
<style>
    /* map markers: every picture is exactly as wide as its marker box and as long as its own shape says
       (never squeezed); it stays centred on the marker point, so rotation turns it in place */
    .leaf-device-marker > img,
    .leaf-device-marker > .mt-tint-icon{ position:absolute; left:0; top:50%; translate:0 -50%; display:block; width:100%; height:auto; }
    .leaf-device-marker > .mt-tint-icon > img{ display:block; width:100%; height:auto; }
</style>
<script src="{{ asset_resource('assets/js/core.js') }}" type="text/javascript"></script>
<script src="{{ asset_resource('assets/js/app.js') }}" type="text/javascript"></script>
<script type="text/javascript">
(function () {
    // MotoTrack: use pre-colored 108x144 (3:4) top-down vehicle icons on the Overview/Map markers ONLY
    // (the 3D side-view pictures in the device list and detail panel stay untouched).
    if (typeof window.Device !== 'function') return;
    var OrigDevice = window.Device;
    var straightBase = "{{ asset('images/mt-straight-icons') }}/";
    var TYPE_TO_STRAIGHT = {
        easy_bike: 'auto', rickshaw: 'auto', auto: 'auto',
        bike: 'bike',
        bus: 'bus', minibus: 'bus',
        cng: 'cng',
        tanker: 'tanker',
        tractor: 'tructor',
        truck: 'truck', covered_van: 'truck', pickup: 'truck',
        car: 'car', jeep: 'car', microbus: 'car', ambulance: 'car'
    };
    var STATE_TO_FILE = {
        running: 'moving',
        idle: 'idle',
        stopped: 'online',
        offline: 'offline'
    };
    function resolveStraightIcon(opts) {
        var v = window.mtVehicle;
        var li = (opts && opts.id) ? document.querySelector('#ajax-items li[data-device-id="' + opts.id + '"]') : null;
        var nameStr = ((opts && opts.name) || '') + ' ' + ((opts && opts.plate_number) || '');
        var vtype = (v && typeof v.type === 'function') ? v.type(li, nameStr) : 'car';
        var straightType = TYPE_TO_STRAIGHT[vtype] || 'car';
        var state = (v && typeof v.state === 'function') ? v.state(opts || {}) : 'offline';
        var fileState = STATE_TO_FILE[state] || 'offline';
        return straightBase + 'straight_' + straightType + '_' + fileState + '.png';
    }
    function applyStraightIcon(opts) {
        if (!opts || !opts.icon) return;
        opts.icon.type = 'rotating';
        opts.icon.path = resolveStraightIcon(opts);
        opts.icon.width = 36;
        opts.icon.height = 48;
    }
    window.Device = function (data) {
        try { if (data && data.icon) applyStraightIcon(data); } catch (e) {}
        var dev = new OrigDevice(data);
        if (dev && typeof dev.updateLayer === 'function') {
            var origUpdateLayer = dev.updateLayer;
            dev.updateLayer = function () {
                try {
                    var opts = typeof dev.options === 'function' ? dev.options() : null;
                    applyStraightIcon(opts);
                } catch (e) {}
                return origUpdateLayer.apply(this, arguments);
            };
        }
        return dev;
    };
})();
</script>

<div id="bottombar">
    @include('Frontend.History.bottom')
    @include('Frontend.Widgets.index')
</div>

<div id="conversations"></div>


<script type="text/javascript">
    var handlers = L.drawLocal.draw.handlers;
    handlers.polygon.tooltip.start = '{{ trans('front.click_to_start_drawing_shape') }}';
    handlers.polygon.tooltip.cont = '{{ trans('front.click_to_continue_drawing_shape') }}';
    handlers.polygon.tooltip.end = '{{ trans('front.click_first_point_to_close_this_shape') }}';
    handlers.polyline.error = '{{ trans('front.shape_edges_cannot_cross') }}';
    handlers.polyline.tooltip.start = '{{ trans('front.click_to_start_drawing_line') }}';
    handlers.polyline.tooltip.cont = '{{ trans('front.click_to_continue_drawing_line') }}';
    handlers.polyline.tooltip.end = '{{ trans('front.click_last_point_to_finish_line') }}';

    handlers.circle.radius = '{{ trans('front.radius') }}';
    handlers.circle.tooltip.start = '{{ trans('front.click_and_drag_to_draw_shape') }}';
    handlers.simpleshape.tooltip.end = '{{ trans('front.release_mouse_to_finish_drawing') }}';

    /*** Config for MOD*/ 
    var urlBase = '{{url("/")}}/';
    var titleCommands = '{{ trans('front.command') }}';
    var titleReports = '{{ trans('front.reports') }}';
    var titleAlerts = '{{ trans('front.alerts') }}';
    var titleGeofences = '{{ trans('front.geofencing') }}';

</script>

@yield('scripts')
@include('Frontend.Layouts.partials.app')

<script type="text/javascript">
    // "Fit objects" button removed: objects on the map are always kept in view.
    $(window).on("load", function() {
        if (typeof app === 'undefined') return;

        // ignore a previously saved "fit objects = off" setting
        if (app.settings) app.settings.fitBounds = true;

        // show every vehicle icon on the map instead of numbered clusters
        // (runs before app.init; the "Cluster" switch in the map controls still works)
        if (app.settings) app.settings.clusterDevice = false;

        // MotoTrack: vehicles are always drawn on the map when the page opens, even if the "Devices" map button
        // was switched off earlier (that saved "off" hid every vehicle); the button still hides them until reload
        if (app.settings) app.settings.showDevice = true;

        if (!app.devices || typeof app.devices.disableFitBounds !== 'function') return;

        // fitting is paused while the user clicks a cluster / shows a point / uses history;
        // on the Objects tab it switches back on automatically after 30 seconds
        var originalDisable = app.devices.disableFitBounds;
        var resumeTimer = null;

        app.devices.disableFitBounds = function () {
            var result = originalDisable.apply(this, arguments);

            clearTimeout(resumeTimer);
            resumeTimer = setTimeout(function tryResume() {
                // a notification shown on the map keeps the map there a bit longer
                var wait = (window.mtFitPauseUntil || 0) - Date.now();
                if (wait > 0) {
                    resumeTimer = setTimeout(tryResume, wait);
                    return;
                }

                if (!app.settings.fitBounds && $('#objects_tab').hasClass('active')) {
                    app.devices.enableFitBounds();
                    app.devices.fitBounds(true);
                }
            }, 30000);

            return result;
        };
    });
</script>

@if(config('fcm.web.enabled'))
<script src="{{ asset_resource('assets/js/web-push.js') }}" type="text/javascript"></script>
@endif

@if(!empty($selected_user_id))
<script type="text/javascript">
    @if($selected_user_id === 'all')
        app.urls.devicesMap = app.urls.devicesMap + (app.urls.devicesMap.indexOf('?') >= 0 ? '&' : '?') + 'account=all';
        app.urls.devicesSidebar = app.urls.devicesSidebar + (app.urls.devicesSidebar.indexOf('?') >= 0 ? '&' : '?') + 'account=all';
        app.urls.check = app.urls.check + (app.urls.check.indexOf('?') >= 0 ? '&' : '?') + 'account=all';
    @else
        app.urls.devicesMap = app.urls.devicesMap + (app.urls.devicesMap.indexOf('?') >= 0 ? '&' : '?') + 'user_id={{ $selected_user_id }}';
        app.urls.devicesSidebar = app.urls.devicesSidebar + (app.urls.devicesSidebar.indexOf('?') >= 0 ? '&' : '?') + 'user_id={{ $selected_user_id }}';
        app.urls.check = app.urls.check + (app.urls.check.indexOf('?') >= 0 ? '&' : '?') + 'user_id={{ $selected_user_id }}';
    @endif
</script>
@endif

<script type="text/javascript">
    $(window).on("load", function() {
        app.init();
        @if($dashboard)
            app.dashboard.init();
        @endif
    });
</script>

<div class="modal" id="js-confirm-link" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-body">
                loading
            </div>
            <div class="modal-footer" style="margin-top: 0">
                <button type="button" value="confirm" class="btn btn-primary btn-main submit js-confirm-link-yes">{{ trans('admin.confirm') }}</button>
                <button type="button" value="cancel" class="btn btn-side" data-dismiss="modal">{{ trans('admin.cancel') }}</button>
            </div>
        </div>
    </div>
</div>

@include('Frontend.Popups.index')
@if (Auth::check() && Auth::User()->isAdmin())
@include('admin::Layouts.partials.system_alerts')
@endif
</body>
</html>