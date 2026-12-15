{{--
    MotoTrack map page look (Dec 2026): floating device list over a full width map, status tiles, vehicle rows with
    pictures, dark map buttons and a vehicle details panel on the right when one vehicle is selected.
    Display only: it reads the live device data the map already has (app.devices) and one read-only JSON
    (objects.today_activity). Remove the @include in Frontend/Layouts/loged.blade.php to go back to the previous look.
--}}
<style>
    :root{
        --mt-blue:#1d4ed8; --mt-blue-dark:#0b3b8f;
        --mt-green:#16a34a; --mt-orange:#f59e0b; --mt-redc:#ef4444; --mt-grey:#9ca3af;
        --mt-dp-w:290px;
    }

    /* ---------- map: full width behind the floating panels ---------- */
    html body #sidebar{ background:transparent !important; }
    @media (min-width:768px){ html body #sidebar:not(.collapsed){ width:360px; } }
    @media (min-width:1200px){ html body #sidebar:not(.collapsed){ width:400px; } }
    html body #sidebar:not(.collapsed) .sidebar-content{
        margin:8px 0 8px 8px !important;
        width:calc(100% - 8px) !important;
        height:calc(100% - 16px) !important;
        border:1px solid #e5e7eb !important;
        border-radius:14px !important;
        box-shadow:0 10px 30px rgba(17,24,39,.16) !important;
        overflow:hidden;
        display:flex; flex-direction:column;
        background:#fff !important;
    }
    html body #sidebar:not(.collapsed) .sidebar-content > .tab-content{ flex:1; min-height:0; display:flex; flex-direction:column; }
    html body #sidebar:not(.collapsed) .sidebar-content > .tab-content > .tab-pane.active{ flex:1; min-height:0; display:flex !important; flex-direction:column; }
    html body #sidebar:not(.collapsed) .sidebar-content > .tab-content > .tab-pane.active > .tab-pane-body{ flex:1; min-height:0; height:auto !important; }
    html body #sidebar .btn-collapse{ top:50% !important; }

    /* ---------- tabs: Devices / Notifications / History / Geofence ---------- */
    html body #sidebar .sidebar-content > .nav-tabs{
        margin:8px 10px 6px !important; padding:4px !important;
        background:#f3f4f6 !important; border:none !important; border-radius:10px !important; gap:2px !important;
        order:-1;
    }
    html body #sidebar .sidebar-content > .nav-tabs > li > a{
        font-size:13px !important; padding:8px 4px !important; color:#4b5563 !important; border-radius:8px !important;
        white-space:nowrap;
    }
    html body #sidebar .sidebar-content > .nav-tabs > li > a:hover{ background:#fff !important; color:var(--mt-blue) !important; }
    html body #sidebar .sidebar-content > .nav-tabs > li.active > a,
    html body #sidebar .sidebar-content > .nav-tabs > li.active > a:hover,
    html body #sidebar .sidebar-content > .nav-tabs > li.active > a:focus{
        background:#fff !important; color:var(--mt-blue) !important; font-weight:600;
        box-shadow:0 1px 4px rgba(17,24,39,.12) !important;
    }

    /* ---------- status tiles ---------- */
    #objects_tab .mt-objects-header{ padding:8px 10px 0 !important; }
    .mt-tiles-wrap{ display:flex; align-items:center; gap:4px; margin-bottom:8px; }
    .mt-tiles-arrow{ flex:0 0 auto; color:#e11d2e; font-size:22px; line-height:1; text-decoration:none !important; padding:0 2px; }
    .mt-tiles-arrow:hover{ color:#b8141f; }
    .mt-tiles{ flex:1; display:flex; gap:6px; overflow-x:auto; scrollbar-width:none; }
    .mt-tiles::-webkit-scrollbar{ display:none; }
    .mt-tile{
        flex:1 0 auto; min-width:58px; padding:6px 5px; border-radius:8px; cursor:pointer; user-select:none;
        color:#fff; text-align:center; line-height:1.1; border:2px solid transparent;
        box-shadow:0 2px 6px rgba(17,24,39,.15); transition:transform .1s;
    }
    .mt-tile b{ display:block; font-size:19px; font-weight:700; }
    .mt-tile small{ display:block; font-size:11px; font-weight:500; opacity:.95; }
    .mt-tile:hover{ transform:translateY(-1px); }
    .mt-tile.active{ border-color:#fff; box-shadow:0 0 0 2px var(--mt-blue-dark), 0 2px 6px rgba(17,24,39,.2); }
    .mt-t-all{ background:var(--mt-blue-dark); }
    .mt-t-running{ background:var(--mt-green); }
    .mt-t-idle{ background:var(--mt-orange); }
    .mt-t-stopped{ background:var(--mt-redc); }
    .mt-t-inactive{ background:#2563eb; }
    .mt-t-running.active{ box-shadow:0 0 0 2px var(--mt-green); }
    .mt-t-idle.active{ box-shadow:0 0 0 2px var(--mt-orange); }
    .mt-t-stopped.active{ box-shadow:0 0 0 2px var(--mt-redc); }
    .mt-t-inactive.active{ box-shadow:0 0 0 2px #2563eb; }

    /* ---------- search row ---------- */
    .mt-search-row{ display:flex; align-items:center; gap:10px; }
    .mt-search-row .mt-search-label{ margin:0; font-weight:700; font-size:14px; color:#1f2937; }
    .mt-search-row > .form{ flex:1; min-width:0; }
    .mt-search-row .input-group{ display:flex !important; align-items:center; gap:6px; width:100%; }
    .mt-search-row .input-group .form-group.search{ flex:1; margin:0 !important; min-width:0; }
    .mt-search-row .input-group .form-control{ border-radius:8px !important; height:36px; border-color:#e5e7eb; }
    .mt-search-row .input-group-btn{ display:flex !important; gap:6px; width:auto !important; }
    .mt-search-row .input-group-btn > .btn,
    .mt-search-row .input-group-btn > .btn-group > .btn{ border-radius:8px !important; height:36px; min-width:36px; margin:0 !important; }
    .mt-search-row .mt-hbtn{ background:#fff !important; border:1px solid #fecaca !important; color:#e11d2e !important; }
    .mt-search-row .mt-hbtn:hover{ background:#fff5f6 !important; }

    .mt-list-tools{
        display:flex; align-items:center; gap:16px; margin:8px -10px 0; padding:7px 14px;
        background:#f9fafb; border-top:1px solid #eef0f3; border-bottom:1px solid #eef0f3; font-size:13px; color:#4b5563;
    }
    .mt-list-tools a{ color:#6b7280; text-decoration:none !important; }
    .mt-list-tools a:hover, .mt-list-tools a.on{ color:#e11d2e; }
    .mt-list-tools #mt-sort{ font-weight:500; }

    /* ---------- FontAwesome glyphs used here ---------- */
    .mt-ico{ font-family:FontAwesome; font-style:normal; font-weight:normal; line-height:1; display:inline-block; -webkit-font-smoothing:antialiased; }
    .mt-ico-refresh:before{ content:"\f021"; }
    .mt-ico-expand:before{ content:"\f065"; }
    .mt-ico-eye:before{ content:"\f06e"; }
    .mt-ico-eye-slash:before{ content:"\f070"; }
    .mt-ico-target:before{ content:"\f05b"; }
    .mt-ico-sort:before{ content:"\f0dc"; }
    .mt-spin{ animation:mtSpin 1s linear infinite; }
    @keyframes mtSpin{ to{ transform:rotate(360deg); } }

    /* ---------- device rows ---------- */
    #ajax-items .group-heading{ background:#fff; }
    #ajax-items ul.group-list{ display:block !important; width:100% !important; }
    #ajax-items ul.group-list > li[data-device-id]{ width:100% !important; box-sizing:border-box; }
    #ajax-items ul.group-list > li[data-device-id] > .name{ max-width:none !important; overflow:hidden; vertical-align:middle; }
    #ajax-items ul.group-list > li[data-device-id] > .details > *{ margin-left:0 !important; }
    #ajax-items ul.group-list > li[data-device-id] > .details > .mt-spd{ display:block !important; }
    #ajax-items ul.group-list > li[data-device-id] > .details > .mt-flags{ display:flex !important; }
    #ajax-items ul.group-list > li[data-device-id] > .details > .btn-group{ display:inline-block !important; }
    #ajax-items ul.group-list > li[data-device-id] .mt-flag{ display:block !important; }
    #ajax-items ul.group-list > li[data-device-id] > *:last-child{ border-right:0 !important; }
    #ajax-items li[data-device-id]{
        display:flex; align-items:center; gap:6px; padding:7px 8px 7px 10px !important;
        border-bottom:1px solid #f0f1f4; min-height:58px; position:relative;
    }
    #ajax-items li[data-device-id]:hover{ background:#fafbfc; }
    #ajax-items li[data-device-id].active{ background:#fff5f6; box-shadow:inset 3px 0 0 #e11d2e; }
    #ajax-items li[data-device-id] > .checkbox{ flex:0 0 22px; width:22px; min-height:18px; margin:0 !important; padding:0 !important; position:relative !important; float:none !important; }
    #ajax-items li[data-device-id] > .name{
        flex:1 1 auto; min-width:0; display:flex !important; align-items:center; gap:8px; cursor:pointer;
        float:none !important; width:auto !important; padding:0 !important; margin:0 !important;
    }
    #ajax-items li[data-device-id] .mt-veh{ flex:0 0 46px; width:46px; height:36px; display:flex; align-items:center; justify-content:center; }
    #ajax-items li[data-device-id] .mt-veh img{ max-width:46px; max-height:36px; display:block; }
    #ajax-items li[data-device-id] .mt-txt{ min-width:0; display:flex; flex-direction:column; gap:3px; }
    #ajax-items li[data-device-id] [data-device="name"]{
        display:block; font-weight:600; font-size:13px; color:#111827; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
    }
    #ajax-items li[data-device-id] .mt-time-row{ display:flex; align-items:center; gap:4px; min-width:0; font-size:11px; color:#6b7280; }
    #ajax-items li[data-device-id] .mt-time-row [data-device="time"]{ white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:block; font-size:11px; }
    .mt-dot{ flex:0 0 7px; width:7px; height:7px; border-radius:50%; display:inline-block; background:var(--mt-grey); }
    .mt-dot.mt-st-running{ background:var(--mt-green); }
    .mt-dot.mt-st-idle{ background:var(--mt-orange); }
    .mt-dot.mt-st-stopped{ background:var(--mt-redc); }
    .mt-dot.mt-st-offline{ background:var(--mt-grey); }

    #ajax-items li[data-device-id] > .details{
        flex:0 0 auto; display:flex !important; align-items:center; gap:6px; float:none !important;
        position:static !important; width:auto !important; padding:0 !important; margin:0 !important;
    }
    /* the original live spans stay in the page (they are kept up to date by the map), the new look shows the values */
    #ajax-items li[data-device-id] > .details > [data-device="speed"],
    #ajax-items li[data-device-id] > .details > [data-device="status"],
    #ajax-items li[data-device-id] > .details > [data-device="detect_engine"]{ display:none !important; }
    .mt-spd{ width:38px; text-align:center; line-height:1; }
    .mt-spd b{ display:block; font-size:15px; font-weight:700; color:#111827; }
    .mt-spd small{ display:block; font-size:9.5px; color:#6b7280; margin-top:2px; }
    .mt-flags{ display:flex; gap:4px; }
    .mt-flag{ width:26px; text-align:center; font-size:8.5px; font-weight:600; line-height:1; color:#c0c4cc; letter-spacing:.2px; }
    .mt-flag i{ display:block; font-family:FontAwesome; font-style:normal; font-size:13px; margin-bottom:2px; }
    .mt-ign i:before{ content:"\f1b9"; }
    .mt-gps i:before{ content:"\f1eb"; }
    .mt-pwr i:before{ content:"\f011"; }
    .mt-lock i:before{ content:"\f023"; }
    .mt-lock.unlocked i:before{ content:"\f09c"; }
    .mt-sat i:before{ content:"\f012"; }
    .mt-flag.on{ color:var(--mt-green); }
    .mt-flag.off{ color:var(--mt-redc); }
    .mt-flag.na{ color:#c0c4cc; }
    #ajax-items li[data-device-id] .details .btn-group .icon.options{ color:#6b7280; }

    /* ---------- map buttons: dark rounded squares ---------- */
    html body #map-controls{ top:8px !important; right:8px !important; transition:right .2s ease; }
    html body #map-controls .btn-group-vertical{ margin-bottom:6px !important; display:flex; flex-direction:column; gap:6px; }
    html body #map-controls .btn,
    html body #map-controls .btn + .btn{
        width:38px !important; height:38px !important; line-height:38px !important; border-radius:9px !important;
        background:#23272f !important; color:#fff !important; border:none !important; margin:0 !important;
        box-shadow:0 3px 8px rgba(17,24,39,.25);
    }
    html body #map-controls .btn:hover{ background:#374151 !important; }
    html body #map-controls .btn.active{ background:#e11d2e !important; }
    html body #map-controls .btn .icon,
    html body #map-controls .btn .icon:before{ color:#fff !important; }
    body.mt-dp-open #map-controls{ right:calc(var(--mt-dp-w) + 18px) !important; }

    /* ---------- vehicle details panel ---------- */
    #mtDevicePanel{
        display:none; position:absolute; z-index:1001; top:calc(var(--topnav-h, 56px) + 8px); right:8px; bottom:8px;
        width:var(--mt-dp-w); background:#f3f4f6; border:1px solid #e5e7eb; border-radius:14px;
        box-shadow:0 10px 30px rgba(17,24,39,.18); overflow:hidden; flex-direction:column; font-size:13px; color:#1f2937;
    }
    body.mt-dp-open #mtDevicePanel{ display:flex; }
    #mtDevicePanel .dp-scroll{ flex:1; overflow-y:auto; padding:8px; display:flex; flex-direction:column; gap:8px; }
    #mtDevicePanel .dp-card{ background:#fff; border-radius:10px; padding:12px; }
    #mtDevicePanel .dp-head{ display:flex; align-items:flex-start; gap:8px; }
    #mtDevicePanel .dp-name{ flex:1; font-weight:700; font-size:14px; word-break:break-word; }
    #mtDevicePanel .dp-close{ border:0; background:transparent; color:#6b7280; font-size:20px; line-height:1; cursor:pointer; padding:0 2px; }
    #mtDevicePanel .dp-close:hover{ color:#e11d2e; }
    #mtDevicePanel .dp-img{ text-align:center; margin:10px 0 6px; }
    #mtDevicePanel .dp-img img{ max-width:150px; max-height:90px; }
    #mtDevicePanel .dp-row{ display:flex; justify-content:space-between; gap:10px; padding:5px 0; color:#6b7280; }
    #mtDevicePanel .dp-row b{ color:#111827; font-weight:500; text-align:right; }
    #mtDevicePanel .dp-status{ display:flex; justify-content:space-between; align-items:center; margin:6px 0 10px; }
    #mtDevicePanel .dp-badge{ color:#fff; font-weight:600; font-size:12px; padding:4px 10px; border-radius:6px; background:var(--mt-grey); }
    #mtDevicePanel .dp-badge.running{ background:var(--mt-green); }
    #mtDevicePanel .dp-badge.idle{ background:var(--mt-orange); }
    #mtDevicePanel .dp-badge.stopped{ background:var(--mt-redc); }
    #mtDevicePanel .dp-dur{ font-weight:700; }
    #mtDevicePanel .dp-odo{ display:flex; justify-content:center; gap:4px; }
    #mtDevicePanel .dp-odo span{
        width:22px; height:28px; line-height:28px; text-align:center; font-weight:700; border-radius:5px;
        background:#fff; border:1px solid #e5e7eb; box-shadow:0 1px 2px rgba(0,0,0,.06);
    }
    #mtDevicePanel .dp-odo-label{ text-align:center; color:#6b7280; font-size:12px; margin:4px 0 8px; }
    #mtDevicePanel .dp-flags{ display:flex; justify-content:space-around; padding-top:10px; margin-top:6px; border-top:1px solid #f0f1f4; }
    #mtDevicePanel .dp-flags .mt-flag{ width:44px; font-size:10px; }
    #mtDevicePanel .dp-flags .mt-flag i{ font-size:17px; margin-bottom:4px; }
    #mtDevicePanel h4{ margin:0 0 8px; font-size:14px; font-weight:700; }
    #mtDevicePanel .dp-addr{ color:#374151; line-height:1.4; }
    #mtDevicePanel .dp-coords{ color:var(--mt-blue); font-size:12px; margin-top:4px; }
    #mtDevicePanel .dp-km{ display:flex; align-items:center; gap:6px; margin:4px 0 8px; font-weight:700; }
    #mtDevicePanel .dp-km i{ font-family:FontAwesome; font-style:normal; }
    #mtDevicePanel .dp-km .dp-flag-start:before{ content:"\f024"; color:var(--mt-green); }
    #mtDevicePanel .dp-km .dp-car:before{ content:"\f1b9"; color:var(--mt-blue); }
    #mtDevicePanel .dp-km .dp-line{ flex:1; border-top:2px dashed #9ca3af; }
    #mtDevicePanel .dp-act .dp-row b.g{ color:var(--mt-green); }
    #mtDevicePanel .dp-act .dp-row b.o{ color:var(--mt-orange); }
    #mtDevicePanel .dp-act .dp-row b.r{ color:var(--mt-redc); }
    #mtDevicePanel .dp-speeds{ display:flex; gap:8px; margin-top:10px; }
    #mtDevicePanel .dp-speeds div{ flex:1; color:#fff; border-radius:8px; text-align:center; padding:8px 4px; }
    #mtDevicePanel .dp-speeds small{ display:block; font-size:11px; opacity:.9; }
    #mtDevicePanel .dp-speeds b{ display:block; font-size:17px; }
    #mtDevicePanel .dp-avg{ background:var(--mt-blue); }
    #mtDevicePanel .dp-max{ background:var(--mt-redc); }
    #mtDevicePanel .dp-muted{ color:#9ca3af; }
    #mtDevicePanel .dp-loading{ color:#6b7280; font-style:italic; }
    #mtDevicePanel .dp-actions{ display:grid; grid-template-columns:repeat(3, 1fr); gap:8px; }
    #mtDevicePanel .dp-actions a{
        display:flex; flex-direction:column; align-items:center; justify-content:center; gap:6px; height:58px;
        border:1px solid #e5e7eb; border-radius:9px; background:#fff; color:#1f2937 !important; font-size:12px;
        text-decoration:none !important; cursor:pointer;
    }
    #mtDevicePanel .dp-actions a:hover{ border-color:#fecaca; background:#fff5f6; color:#e11d2e !important; }
    #mtDevicePanel .dp-actions a.dp-hidden{ display:none; }
    #mtDevicePanel .dp-actions i{ font-family:FontAwesome; font-style:normal; font-size:16px; line-height:1; }
    #mtDevicePanel .dp-a-follow i:before{ content:"\f05b"; }
    #mtDevicePanel .dp-a-history i:before{ content:"\f1da"; }
    #mtDevicePanel .dp-a-street i:before{ content:"\f183"; }
    #mtDevicePanel .dp-a-share i:before{ content:"\f1e0"; }
    #mtDevicePanel .dp-a-directions i:before{ content:"\f124"; }
    #mtDevicePanel .dp-a-zoom i:before{ content:"\f00e"; }

    @media (max-width:767px){
        #mtDevicePanel{ left:8px; right:8px; top:auto; height:60%; width:auto; }
        body.mt-dp-open #map-controls{ right:8px !important; }
    }
</style>

<div id="mtDevicePanel" aria-live="polite">
    <div class="dp-scroll">
        <div class="dp-card">
            <div class="dp-head">
                <div class="dp-name" data-dp="name">-</div>
                <button type="button" class="dp-close" title="Close" data-dp="close">&times;</button>
            </div>
            <div class="dp-img"><img data-dp="img" src="" alt=""></div>
            <div class="dp-row"><span>Vehicle type</span><b data-dp="type">-</b></div>
            <div class="dp-status">
                <span class="dp-badge" data-dp="badge">-</span>
                <span class="dp-dur" data-dp="dur"></span>
            </div>
            <div class="dp-odo" data-dp="odo"></div>
            <div class="dp-odo-label">Odometer (km)</div>
            <div class="dp-row"><span>Speed</span><b data-dp="speed">-</b></div>
            <div class="dp-row"><span>Last update</span><b data-dp="time">-</b></div>
            <div class="dp-row"><span>Driver</span><b data-dp="driver">-</b></div>
            <div class="dp-flags">
                <span class="mt-flag mt-ign na" data-dp="ign"><i></i>IGN</span>
                <span class="mt-flag mt-gps na" data-dp="gps"><i></i>GPS</span>
                <span class="mt-flag mt-pwr na" data-dp="pwr"><i></i>PWR</span>
                <span class="mt-flag mt-lock na" data-dp="lock"><i></i>LOCK</span>
                <span class="mt-flag mt-sat na" data-dp="sat"><i></i>SAT</span>
            </div>
        </div>

        <div class="dp-card">
            <h4>Location</h4>
            <div class="dp-addr" data-dp="addr">-</div>
            <div class="dp-coords" data-dp="coords"></div>
        </div>

        <div class="dp-card dp-act">
            <h4>Today Activity</h4>
            <div class="dp-loading" data-dp="loading">Loading...</div>
            <div class="dp-km"><i class="dp-flag-start"></i><span class="dp-line"></span><span data-dp="km">- Km</span><span class="dp-line"></span><i class="dp-car"></i></div>
            <div class="dp-row"><span>Running</span><b class="g" data-dp="running">-</b></div>
            <div class="dp-row"><span>Idle</span><b class="o" data-dp="idle">-</b></div>
            <div class="dp-row"><span>Stop</span><b class="r" data-dp="stop">-</b></div>
            <div class="dp-row"><span>Engine hours</span><b data-dp="engine">-</b></div>
            <div class="dp-row"><span>Overspeeds</span><b data-dp="overspeeds">-</b></div>
            <div class="dp-speeds">
                <div class="dp-avg"><small>Avg Speed</small><b data-dp="avg">-</b></div>
                <div class="dp-max"><small>Max Speed</small><b data-dp="max">-</b></div>
            </div>
        </div>

        <div class="dp-card">
            <div class="dp-actions">
                <a href="javascript:" class="dp-a-follow" data-dp-act="follow" title="Follow this vehicle in a window"><i></i>Follow</a>
                @if (Auth::User()->perm('history', 'view'))
                    <a href="javascript:" class="dp-a-history" data-dp-act="history" title="Today's history"><i></i>History</a>
                @endif
                <a href="javascript:" class="dp-a-street" data-dp-act="street" title="Google Street View"><i></i>Street</a>
                @if (Auth::User()->perm('sharing', 'view'))
                    <a href="javascript:" class="dp-a-share" data-dp-act="share" data-modal="device_sharing"
                       data-url-tpl="{{ route('sharing.index', ['devices_id' => '__ID__']) }}" data-url="" title="Share"><i></i>Share</a>
                @endif
                <a href="javascript:" class="dp-a-directions" data-dp-act="directions" title="Directions in Google Maps"><i></i>Directions</a>
                <a href="javascript:" class="dp-a-zoom" data-dp-act="zoom" title="Zoom to the vehicle"><i></i>Zoom</a>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var activityUrl = '{{ route('objects.today_activity', ['id' => '__ID__']) }}';
    var currentId = null, sig = '', addrKey = '', act = {id: null, at: 0, busy: false};
    var STATUS_TEXT = {running: 'Running', idle: 'Idling', stopped: 'Stopped', offline: 'Inactive'};
    var TYPE_TEXT = {car: 'Car', truck: 'Truck', bike: 'Bike'};

    function $p(name) { return $('#mtDevicePanel [data-dp="' + name + '"]'); }

    function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }

    function hms(sec) {
        sec = Math.max(0, parseInt(sec, 10) || 0);
        var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60);
        return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ' hrs';
    }
    function hmsLong(sec) {
        sec = Math.max(0, parseInt(sec, 10) || 0);
        var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
        return h + 'h ' + m + 'min ' + s + 's';
    }

    function sensor(o, type) {
        var found = null;
        $.each(o.sensors || [], function (i, s) { if (s && s.type === type) { found = s; return false; } });
        return found;
    }

    function setFlag(name, v) {
        var $f = $p(name);
        if (!$f.hasClass(v)) $f.removeClass('on off na').addClass(v);
    }

    function driverName(o) {
        var d = o.driver;
        if (!d || typeof d === 'string') return '';
        if (d.length) d = d[0];
        return d && d.name ? d.name : '';
    }

    function odometer(o) {
        var km = parseFloat(o.total_distance);
        if (isNaN(km)) {
            var s = sensor(o, 'odometer');
            km = s ? parseFloat(s.value) : NaN;
        }
        return isNaN(km) ? null : Math.max(0, Math.floor(km));
    }

    function render(device) {
        var o = device.options(), V = window.mtVehicle;
        if (!V) return;

        var li = document.querySelector('#ajax-items li[data-device-id="' + o.id + '"]');
        var state = V.state(o), type = V.type(li, o.name);
        var speed = state === 'running' ? Math.round(parseFloat(o.speed) || 0) : 0;
        var odo = odometer(o);
        var lockS = sensor(o, 'blocked'), satS = sensor(o, 'satellites');
        var dur = '';
        try { dur = state === 'running' ? '' : $('<div>').html(device.dataDOM('stop_duration')).text(); } catch (e) {}

        var next = [o.id, o.name, state, type, speed, odo, o.time, o.engine_status, o.power_cut,
            lockS ? lockS.value : '', satS ? satS.text : '', driverName(o), dur, o.lat, o.lng].join('|');
        if (next === sig) return;
        sig = next;

        $p('name').text(o.name || '-');
        $p('img').attr('src', V.img(type, state));
        $p('type').text((V.label && V.label(type)) || TYPE_TEXT[type] || 'Car');
        $p('badge').attr('class', 'dp-badge ' + state).text(STATUS_TEXT[state]);
        $p('dur').text(dur && dur !== '-' ? dur : '');

        var digits = odo === null ? '-------' : String(odo);
        while (digits.length < 7) digits = '0' + digits;
        $p('odo').html($.map(digits.split(''), function (c) { return '<span>' + esc(c) + '</span>'; }).join(''));

        $p('speed').text(speed + ' kmph');
        $p('time').text(o.time || '-');
        $p('driver').text(driverName(o) || 'Not assigned');

        setFlag('ign', state === 'offline' ? 'na' : (o.engine_status === true ? 'on' : (o.engine_status === false ? 'off' : 'na')));
        setFlag('gps', state === 'offline' ? 'na' : 'on');
        setFlag('pwr', state === 'offline' ? 'na' : (o.power_cut ? 'off' : 'on'));
        if (lockS) {
            var locked = lockS.value === true || lockS.value === 1 || lockS.value === '1';
            setFlag('lock', locked ? 'off' : 'on');
            $p('lock').toggleClass('unlocked', !locked);
        } else {
            setFlag('lock', 'na');
        }
        var sat = satS ? parseInt(satS.value, 10) : NaN;
        setFlag('sat', isNaN(sat) ? 'na' : (sat > 3 ? 'on' : 'off'));
        $p('sat').contents().filter(function () { return this.nodeType === 3; }).remove();
        $p('sat').append(document.createTextNode(isNaN(sat) ? 'SAT' : 'SAT ' + sat));

        if (o.lat && o.lng) {
            var lat = parseFloat(o.lat).toFixed(6), lng = parseFloat(o.lng).toFixed(6);
            $p('coords').text(lat + '°, ' + lng + '°');
            var key = lat + ',' + lng;
            if (key !== addrKey) {
                addrKey = key;
                // same address lookup as the map popup (app.js listens to "change" on data-device="address")
                $p('addr').html('<span data-device="address" data-lat="' + esc(o.lat) + '" data-lng="' + esc(o.lng) + '"></span>');
                $p('addr').find('[data-device="address"]').trigger('change');
            }
        } else {
            addrKey = '';
            $p('coords').text('');
            $p('addr').text('-');
        }
    }

    function clearActivity() {
        $.each(['running', 'idle', 'stop', 'engine', 'overspeeds', 'avg', 'max'], function (i, k) { $p(k).text('-'); });
        $p('km').text('- Km');
        $p('loading').show();
    }

    function loadActivity(id, force) {
        if (act.busy || (!force && act.id === id && Date.now() - act.at < 60000)) return;
        act.busy = true;
        $.getJSON(activityUrl.replace('__ID__', id))
            .done(function (r) {
                if (currentId !== id || !r || r.status !== 1) return;
                act.id = id; act.at = Date.now();
                $p('loading').hide();
                $p('km').text((+r.distance || 0).toFixed(2) + ' Km');
                $p('running').text(hms(r.running));
                $p('idle').text(hms(r.idle));
                $p('stop').text(hms(r.stop));
                $p('engine').text(hmsLong(r.engine_hours));
                $p('overspeeds').text(r.overspeeds);
                $p('avg').text((r.avg_speed || 0) + ' km/h');
                $p('max').text((r.max_speed || 0) + ' km/h');
            })
            .fail(function () { if (currentId === id) $p('loading').text('Could not load today\'s activity.'); })
            .always(function () { act.busy = false; });
    }

    function tick() {
        var id = null, device = null;
        try {
            id = app.devices.getSelected();
            device = id ? app.devices.get(id) : null;
        } catch (e) { id = null; }

        if (!id || !device || !device.options) {
            if (currentId !== null) {
                currentId = null; sig = ''; addrKey = '';
                document.body.classList.remove('mt-dp-open');
            }
            return;
        }

        if (currentId !== id) {
            currentId = id; sig = ''; addrKey = '';
            act.id = null;
            clearActivity();
            $p('loading').text('Loading...');
            $('#mtDevicePanel [data-dp-act="share"]').each(function () {
                var u = $(this).attr('data-url-tpl').replace('__ID__', id);
                $(this).attr('data-url', u).data('url', u);
            });
            document.body.classList.add('mt-dp-open');
        }

        render(device);
        loadActivity(id, false);
    }

    function latLng() {
        try {
            var o = app.devices.get(currentId).options();
            if (o.lat && o.lng) return {lat: parseFloat(o.lat), lng: parseFloat(o.lng), course: Math.round(o.course || 0)};
        } catch (e) {}
        return null;
    }

    function runAction(act) {
        if (!currentId) return;
        var p = latLng();
        switch (act) {
            case 'follow':
                try { app.devices.follow(currentId); } catch (e) {}
                break;
            case 'history':
                try { app.history.device(String(currentId), 'today'); } catch (e) {}
                break;
            case 'street':
                if (p) window.open('https://maps.google.com/maps?q=&layer=c&cbll=' + p.lat.toFixed(6) + ',' + p.lng.toFixed(6) + '&cbp=11,' + p.course + ',0,0,0', '_blank', 'noopener');
                break;
            case 'directions':
                if (p) window.open('https://www.google.com/maps/dir/?api=1&destination=' + p.lat.toFixed(6) + ',' + p.lng.toFixed(6), '_blank', 'noopener');
                break;
            case 'zoom':
                try { if (p) app.map.setView([p.lat, p.lng], Math.max(app.map.getZoom(), 17)); } catch (e) {}
                break;
        }
    }

    function init() {
        // Share opens the existing sharing window (data-modal); its address is set for the selected vehicle
        $('#mtDevicePanel [data-dp-act="share"]').on('mousedown focus', function () {
            if (currentId) {
                var u = $(this).attr('data-url-tpl').replace('__ID__', currentId);
                $(this).attr('data-url', u).data('url', u);
            }
        });
        $('#mtDevicePanel [data-dp-act]').on('click', function () {
            var a = $(this).attr('data-dp-act');
            if (a !== 'share') runAction(a);
        });

        $('#mtDevicePanel [data-dp="close"]').on('click', function () {
            try { if (currentId) app.devices.select(currentId); } catch (e) {}   // same as clicking the selected row again
            tick();
        });
        setInterval(tick, 1000);
    }

    var tries = 0, wait = setInterval(function () {
        if (window.jQuery && window.app && app.devices && app.devices.getSelected) { clearInterval(wait); init(); }
        else if (++tries > 400) clearInterval(wait);
    }, 150);
})();
</script>
