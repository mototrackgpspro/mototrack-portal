<style>
    /* ===== top-nav for the objects (map) page — same design as Admin/Layouts/default ===== */
    :root{
        --navy:#123a6b;
        --navy-dark:#0d2b52;
        --navy-light:#1a4a86;
        --blue-accent:#2f7bd1;
        --blue-soft:#eaf2fc;
        --text-dark:#23324a;
        --border-grey:#e3e7ee;
        --topnav-h:64px;
        --brand-w:240px;
        --ui-font:14px;
        --ui-icon:17px;
        --topnav-bg:#0e4e9f;
        --topnav-hover:#0c3f88;
        --topnav-active:#0a2a5a;
    }

    #header.folded{
        position:relative;
        z-index:1100;
        background:var(--topnav-bg);
    }
    #header.folded:before{ display:none; }

    /* Bootstrap modals sit at z-index 1040 (backdrop) / 1050 (dialog). The header must stay above the
       map (1100) normally, but drop below the modal while one is open — otherwise it covers the
       top of the dialog and isn't dimmed by the backdrop. */
    body.modal-open #header.folded{ z-index:1030; }

    /* ============ TOP NAVBAR ============ */
    #header .top-nav{
        height:var(--topnav-h);
        min-height:var(--topnav-h);
        background:var(--topnav-bg) !important;
        background-color:var(--topnav-bg) !important;
        display:flex;
        align-items:stretch;
        padding:0;
        margin:0;
        box-shadow:0 2px 4px rgba(0,0,0,.18);
        position:relative;
        z-index:50;
        border:none;
        border-radius:0;
        font-size:13px;
        font-weight:400;
    }

    /* white logo tab with rounded, tapered sides */
    #header .top-nav .brand-block{
      position:relative;
      width:var(--brand-w);
      margin:0;
      display:flex;
      align-items:center;
      justify-content:center;
      padding:0 28px 8px;
      flex-shrink:0;
      background:transparent;
      z-index:1;
    }
    /* white "hanging tab": rounded bottom corners, slightly tapered sides,
       soft grey-blue fade at the bottom and a shadow under the edge */
    /* one smooth vector shape: wide flare at the top, gently tapered sides, rounded bottom corners */
    #header .top-nav .brand-block::before{
      content:"";
      position:absolute;
      top:0; bottom:7px;
      left:0; right:0;
      background:url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 240 57' preserveAspectRatio='none'%3E%3Cdefs%3E%3ClinearGradient id='g' x1='0' y1='0' x2='0' y2='1'%3E%3Cstop offset='0' stop-color='%23fff'/%3E%3Cstop offset='.55' stop-color='%23fff'/%3E%3Cstop offset='1' stop-color='%23d9e1ee'/%3E%3C/linearGradient%3E%3C/defs%3E%3Cpath fill='url(%23g)' d='M0 0C11 0 17 5 20 14C23 24 24 33 26 42C28 52 34 57 47 57L193 57C206 57 212 52 214 42C216 33 217 24 220 14C223 5 229 0 240 0Z'/%3E%3C/svg%3E") no-repeat center / 100% 100%;
      filter:drop-shadow(0 2px 2px rgba(0,0,0,.25)) drop-shadow(0 4px 6px rgba(8,30,70,.25));
      z-index:-1;
    }
    /* curved "shoulders" where the tab meets the top edge of the bar */
    #header .top-nav .brand-block::after{
      display:none;
      content:"";
      position:absolute;
      top:0; left:0; right:0;
      height:18px;
      background:
        radial-gradient(circle at 0 100%, transparent 16px, #fff 16.5px) left top / 17px 18px no-repeat,
        radial-gradient(circle at 100% 100%, transparent 16px, #fff 16.5px) right top / 17px 18px no-repeat;
      pointer-events:none;
      z-index:-1;
    }
    #header .top-nav .brand-block .navbar-brand{
        background:transparent;
        border:none;
        float:none;
        height:100%;
        width:100%;
        max-width:none;
        padding:0;
        margin:0 !important;
        color:#202020;
        display:flex;
        align-items:center;
        justify-content:center;
    }
    #header .top-nav .brand-block .navbar-brand:before,
    #header .top-nav .brand-block .navbar-brand:after{ display:none; }
    /* logo fills the white tab (scaled up or down, never distorted) */
    #header .top-nav .brand-block .navbar-brand img{
        display:block;
        height:calc(var(--topnav-h) - 22px);
        width:auto;
        max-width:100%;
        max-height:none;
        margin:0;
        object-fit:contain;
    }

    #header .top-nav .main-nav{
        display:flex;
        flex:1;
        min-width:0;
        margin:0;
        padding:0;
        list-style:none;
        float:none!important;
        background-color:transparent !important;
        border-bottom:none !important;
    }
    #header .top-nav .main-nav:before,
    #header .top-nav .main-nav:after{ display:none !important; }
    #header .top-nav .main-nav > li{
        display:flex;
        align-items:stretch;
        color:#fff;
        font-size:var(--ui-font);
        position:relative;
        float:none;
    }
    #header .top-nav .main-nav > li > a{
        display:flex;
        flex-direction:row;
        align-items:center;
        justify-content:center;
        gap:9px;
        height:100%;
        padding:0 20px;
        color:#fff;
        font-size:var(--ui-font);
        font-weight:400;
        line-height:1.2;
        white-space:nowrap;
        background:transparent;
        text-decoration:none;
        transition:background .15s ease;
    }
    #header .top-nav .main-nav > li > a:hover,
    #header .top-nav .main-nav > li > a:focus{ color:#fff; background:var(--topnav-hover); }
    #header .top-nav .main-nav > li.active > a,
    #header .top-nav .main-nav > li.open > a{
        background:var(--topnav-active);
        color:#fff;
        box-shadow:none;
    }
    #header .top-nav .main-nav li .icon{ font-size:var(--ui-icon); line-height:1; color:#fff; }
    #header .top-nav .main-nav > li > a .icon+.text{ display:inline; }
    #header .top-nav .main-nav li .text{ display:inline; vertical-align:middle; }
    #header .top-nav .main-nav li .caret{ border-top-color:currentColor; margin-left:2px; }
    #header .top-nav .main-nav > li.language-selection .icon img{
        width:24px; height:auto; padding:0; border:none; border-radius:2px; background:transparent;
    }
    #header .top-nav .main-nav > li > a > .badge{ margin-left:-4px; }

    /* "My account" + language sit on the far right, account in bold with a ▼ */
    #header .top-nav .main-nav > li:nth-last-child(2){ margin-left:auto; }
    #header .top-nav .main-nav > li:nth-last-child(2) > a{ font-weight:700; padding-right:40px; }
    #header .top-nav .main-nav > li:nth-last-child(2)::after{
        content:"";
        position:absolute;
        right:18px;
        top:50%;
        margin-top:-3px;
        border-left:7px solid transparent;
        border-right:7px solid transparent;
        border-top:8px solid #fff;
        pointer-events:none;
    }

    #header .top-nav .main-nav > li > ul.dropdown-menu{
        top:100%;
        margin-top:0;
        border:none;
        border-radius:0 0 4px 4px;
        box-shadow:0 6px 16px rgba(0,0,0,.12);
        padding:6px 0;
        min-width:220px;
    }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a{
        padding:9px 16px;
        font-size:12.5px;
        color:var(--text-dark);
    }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover{ background:var(--blue-soft); color:var(--navy); }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a .icon{ margin-right:8px; color:var(--blue-accent); font-size:13px; }

    /* mobile nav toggle (hidden on desktop) */
    #header .top-nav .navbar-toggle{
        display:none;
        background:transparent;
        border:none;
        border-radius:0;
        cursor:pointer;
        margin-left:auto;
        padding:0 16px;
        outline:none;
    }
    #header .top-nav .navbar-toggle .icon-bar{
        display:block;
        width:20px;
        height:2px;
        background:#fff;
        border-radius:1px;
        margin:4px 0;
    }
    #header .top-nav .navbar-toggle .sr-only{ display:none; }
    #header .main-navbar .navbar-toggle:focus,
    #header .main-navbar .navbar-toggle:hover,
    .navbar-main .navbar-toggle:focus,
    .navbar-main .navbar-toggle:hover{ background-color:transparent !important; }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 1500px){
        :root{ --brand-w:220px; }
        #header .top-nav .brand-block{ padding:0 24px 8px; }
        #header .top-nav .main-nav > li > a{ padding:0 14px; }
        #header .top-nav .main-nav > li:nth-last-child(2) > a{ padding-right:36px; }
    }
    @media (max-width: 1199px){
        :root{ --topnav-h:58px; --brand-w:190px; --ui-font:13px; --ui-icon:16px; }
        #header .top-nav .brand-block{ margin:0 8px 0 4px; padding:0 22px 7px; }
        #header .top-nav .main-nav > li > a{ padding:0 10px; gap:6px; }
        #header .top-nav .main-nav > li:nth-last-child(2) > a{ padding-right:30px; }
        #header .top-nav .main-nav > li:nth-last-child(2)::after{ right:12px; }
    }
    @media (max-width: 991px){
        :root{ --brand-w:160px; --ui-font:12.5px; --ui-icon:15px; }
        #header .top-nav .brand-block{ padding:0 20px 7px; }
        #header .top-nav .main-nav > li > a{ padding:0 8px; }
    }
    @media (max-width: 767px){
        :root{ --topnav-h:56px; }
        #header .top-nav .navbar-toggle{ display:block !important; margin-left:auto !important; padding:0 16px !important; }
        #header .top-nav{
            flex-wrap:nowrap !important;
            position:relative !important;
        }
        #header .top-nav .brand-block{ width:auto !important; flex:1 !important; margin:0 !important; padding:0 14px !important; justify-content:flex-start !important; }
        #header .top-nav .brand-block::before{ transform:none !important; border-radius:0 !important; bottom:0 !important; left:0 !important; right:0 !important; box-shadow:none !important; background:#fff !important; filter:none !important; }
        #header .top-nav .brand-block::after{ display:none !important; }
        #header .top-nav .brand-block .navbar-brand{ justify-content:flex-start !important; }
        #header .top-nav .brand-block .navbar-brand img{ height:40px !important; max-width:170px !important; }
        #header .top-nav .main-nav{
            display:none !important;
            position:absolute !important;
            top:56px !important;
            left:0 !important;
            right:0 !important;
            width:100% !important;
            flex-direction:column !important;
            align-items:stretch !important;
            float:none !important;
            background:var(--navy-dark) !important;
            border-top:1px solid rgba(255,255,255,.08) !important;
            max-height:calc(100vh - 56px) !important;
            overflow-y:auto !important;
            margin:0 !important;
            padding:0 !important;
            list-style:none !important;
            z-index:1200 !important;
        }
        #header .top-nav.open .main-nav{ display:flex !important; }
        #header .top-nav .main-nav > li{
            width:100% !important;
            border-bottom:1px solid rgba(255,255,255,.06) !important;
            float:none !important;
            display:block !important;
            margin-left:0 !important;
        }
        #header .top-nav .main-nav > li::after{ display:none !important; }
        #header .top-nav .main-nav > li > a{
            flex-direction:row !important;
            justify-content:flex-start !important;
            padding:13px 16px !important;
            gap:10px !important;
            width:100% !important;
            height:auto !important;
            color:#c4d3ea !important;
            font-size:14px !important;
            font-weight:400 !important;
            background:transparent !important;
            text-decoration:none !important;
        }
        #header .top-nav .main-nav > li > a:hover,
        #header .top-nav .main-nav > li > a:focus{ color:#fff !important; background:var(--topnav-active) !important; }
        #header .top-nav .main-nav li .icon{ font-size:15px !important; }
        #header .top-nav .main-nav li .text{ display:inline !important; }
        #header .top-nav .main-nav > li > ul.dropdown-menu{
            position:static !important;
            float:none !important;
            box-shadow:none !important;
            border:none !important;
            border-radius:0 !important;
            background:rgba(255,255,255,.06) !important;
            min-width:0 !important;
            display:none !important;
            padding:0 !important;
            margin:0 !important;
        }
        #header .top-nav .main-nav > li.open > ul.dropdown-menu,
        #header .top-nav .main-nav > li > ul.dropdown-menu.show{ display:block !important; }
        #header .top-nav .main-nav > li > ul.dropdown-menu > li > a{
            color:#e4ecf8 !important;
            padding:10px 28px !important;
            font-size:12.5px !important;
        }
        #header .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover{ background:rgba(255,255,255,.12) !important; color:#fff !important; }
    }
</style>

<script>
(function(){
    document.addEventListener('click', function(e){
        var li = e.target.closest('#header .top-nav .main-nav > li.dropdown');
        if(!li) return;
        if(window.innerWidth > 767) return;
        var a = li.querySelector(':scope > a.dropdown-toggle');
        if(!a || !e.target.closest(a) && !e.target.closest(li.querySelector(':scope > ul.dropdown-menu'))) return;
        if(e.target.closest(li.querySelector(':scope > ul.dropdown-menu'))) return;
        e.preventDefault(); e.stopPropagation();
        var isOpen = li.classList.contains('open');
        document.querySelectorAll('#header .top-nav .main-nav > li.dropdown.open').forEach(function(o){ o.classList.remove('open'); });
        if(!isOpen) li.classList.add('open');
    }, true);
})();
</script>

<div id="header" class="folded">
    <nav class="navbar main-navbar top-nav">
        <div class="brand-block" style="margin-top: -1px">
            @if ( Appearance::assetFileExists('logo') )
                <a class="navbar-brand" href="/" title="{{ Appearance::getSetting('server_name') }}"><img src="{{ Appearance::getAssetFileUrl('logo') }}"></a>
            @endif
        </div>
<script>
/* Trim transparent / white padding around the uploaded logo so it can fill the header tab.
   Safe: on any error (e.g. image from another domain) the original logo is left untouched. */
(function () {
    var img = document.querySelector('.brand-block img');
    if (!img) return;
    function trimLogo() {
        try {
            if (img.getAttribute('data-trimmed')) return;
            var w = img.naturalWidth, h = img.naturalHeight;
            if (!w || !h) return;
            var c = document.createElement('canvas'); c.width = w; c.height = h;
            var ctx = c.getContext('2d'); ctx.drawImage(img, 0, 0);
            var d = ctx.getImageData(0, 0, w, h).data, top = h, left = w, right = -1, bottom = -1;
            for (var y = 0; y < h; y++) {
                for (var x = 0; x < w; x++) {
                    var i = (y * w + x) * 4;
                    var empty = d[i + 3] < 12 || (d[i] > 245 && d[i + 1] > 245 && d[i + 2] > 245);
                    if (!empty) {
                        if (x < left) left = x; if (x > right) right = x;
                        if (y < top) top = y; if (y > bottom) bottom = y;
                    }
                }
            }
            if (right < 0) return;
            var cw = right - left + 1, ch = bottom - top + 1;
            if (cw * ch > w * h * 0.85) return; // nothing worth trimming
            var out = document.createElement('canvas'); out.width = cw; out.height = ch;
            out.getContext('2d').drawImage(c, left, top, cw, ch, 0, 0, cw, ch);
            img.setAttribute('data-trimmed', '1');
            img.src = out.toDataURL('image/png');
        } catch (e) {}
    }
    if (img.complete) trimLogo(); else img.addEventListener('load', trimLogo);
})();
</script>

        <button type="button" class="navbar-toggle collapsed" id="navToggle" onclick="this.closest('.top-nav').classList.toggle('open'); document.querySelectorAll('#header .top-nav .main-nav > li.dropdown.open').forEach(function(o){ o.classList.remove('open'); });">
            <span class="sr-only">Toggle navigation</span>
            <span class="icon-bar"></span>
            <span class="icon-bar"></span>
            <span class="icon-bar"></span>
        </button>

        <ul class="nav navbar-nav navbar-right main-nav">
            @if (isAdmin())
                <li>
                    <a href="{!!route('admin')!!}" role="button" rel="tooltip" data-placement="bottom" title="{!!trans('global.admin')!!}">
                        <span class="icon admin"></span>
                        <span class="text">{!!trans('global.admin')!!}</span>
                    </a>
                </li>
            @endif

            @if (config('addon.external_url') && settings('external_url.enabled') && Auth::user()->perm('external_url', 'view'))
                <li>
                    <a href="{!! (new \Tobuli\Helpers\TextBuilder\UserExternalUrlBuilder())
                                    ->build(settings('external_url.external_url'), Auth::user()) !!}"
                       target="_blank" role="button" rel="tooltip" data-placement="bottom"
                       title="{!! trans('front.external_url') !!}">
                        <span class="icon external-link"></span>
                        <span class="text">{!!trans('front.external_url')!!}</span>
                    </a>
                </li>
            @endif

            <li class="dropdown">
                <a href="javascript:" class="dropdown-toggle" role="button" data-toggle="dropdown" id="dropTools" rel="tooltip" data-placement="bottom" title="{!!trans('front.tools')!!}">
                    <span class="icon tools"></span>
                    <span class="text">{!!trans('front.tools')!!}</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-left" role="menu" aria-labelledby="dropTools">
                    @if ( Auth::User()->perm('alerts', 'view') )
                    <li>
                        <a href="javascript:" data-url="{!! route('alerts.index_modal') !!}" data-modal="alerts" role="button">
                            <span class="icon alerts"></span>
                            <span class="text">{!!trans('front.alerts')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if ( Auth::User()->perm('geofences', 'view') )
                    <li>
                        <a href="javascript:" onclick="app.geofences.list();app.openTab('geofencing_tab');">
                            <span class="icon geofences"></span>
                            <span class="text">{!!trans('front.geofencing')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if ( Auth::User()->perm('routes', 'view') )
                    <li>
                        <a href="javascript:" onclick="app.routes.list();app.openTab('routes_tab');">
                            <span class="icon routes"></span>
                            <span class="text">{!!trans('front.routes')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if ( Auth::User()->perm('reports', 'view') )
                    <li>
                        <a href="javascript:" data-url="{!!route('reports.create')!!}" data-modal="reports_create" role="button">
                            <span class="icon reports"></span>
                            <span class="text">{!!trans('front.reports')!!}</span>
                        </a>
                    </li>
                    @endif
                    <li>
                        <a href="#objects_tab" data-toggle="tab" onclick="app.ruler();">
                            <span class="icon ruler"></span>
                            <span class="text">{!!trans('front.ruler')!!}</span>
                        </a>
                    </li>
                    @if ( Auth::User()->perm('poi', 'view') )
                    <li>
                        <a href="javascript:" onClick="app.pois.list();app.openTab('pois_tab');">
                            <span class="icon poi"></span>
                            <span class="text">{!!trans('front.poi')!!}</span>
                        </a>
                    </li>
                    @endif
                    <li>
                        <a href="javascript:" data-toggle="modal" data-target="#showPoint">
                            <span class="icon point"></span>
                            <span class="text">{!!trans('front.show_point')!!}</span>

                        </a>
                    </li>
                    <li>
                        <a href="javascript:" data-toggle="modal" data-target="#showAddress">
                            <span class="icon address"></span>
                            <span class="text">{!! trans('front.show_address') !!}</span>
                        </a>
                    </li>
                    @if ( Auth::User()->perm('send_command', 'view') )
                    <li>
                        <a href="javascript:" data-url="{{ route('send_command.create') }}" data-modal="send_command">
                            <span class="icon send-command"></span>
                            <span class="text">{!!trans('front.send_command')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if ( Auth::User()->perm('camera', 'view') )
                        <li>
                            <a href="javascript:" data-url="{{ route('device_media.create') }}" data-modal="camera_photos"  role="button">
                                <span class="icon camera"></span>
                                <span class="text">{!!trans('front.camera')!!}</span>
                            </a>
                        </li>
                    @endif
                    @if ( Auth::User()->perm('tasks', 'view') )
                    <li>
                        <a href="javascript:" data-url="{{ route('tasks.index') }}" data-modal="tasks"  role="button">
                            <span class="icon task"></span>
                            <span class="text">{!!trans('front.tasks')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if ( Auth::User()->perm('maintenance', 'view') )
                    <li>
                        <a href="{!!route('maintenance.index')!!}" target="_blank" role="button">
                            <span class="icon services"></span>
                            <span class="text">{!!trans('front.maintenance')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if( Auth::User()->perm('device_expenses', 'view') && expensesTypesExist())
                    <li>
                        <a href="javascript:" data-url="{{ route('device_expenses.modal') }}" data-modal="devices_expenses">
                            <span class="icon money"></span>
                            <span class="text">{!!trans('front.expenses')!!}</span>
                        </a>
                    </li>
                    @endif
                    <li>
                        <a href="{{ route('dashboard') }}">
                            <span class="icon dashboard"></span>
                            <span class="text">{!!trans('front.dashboard')!!}</span>
                        </a>
                    </li>
                    @if ( Auth::User()->perm('sharing', 'view') )
                    <li>
                        <a href="javascript:" data-url="{{ route('sharing.index') }}" data-modal="sharing">
                            <span class="icon sharing"></span>
                            <span class="text">{!!trans('front.sharing')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if (Auth::user()->able('configure_device'))
                    <li>
                        <a href="javascript:" data-url="{{ route('device_config.index') }}" data-modal="device_config"  role="button">
                            <span class="icon devices"></span>
                            <span class="text">{!!trans('front.device_configuration')!!}</span>
                        </a>
                    </li>
                    @endif
                    @if (Auth::user()->perm('call_actions', 'view') && Auth::user()->perm('events', 'view'))
                    <li>
                        <a href="javascript:" data-url="{{ route('call_actions.index') }}" data-modal="call_actions">
                            <span class="icon call_action"></span>
                            <span class="text">{!! trans('front.call_actions') !!}</span>
                        </a>
                    </li>
                    @endif
                    @if ( Auth::User()->perm('forwards', 'view') )
                    <li>
                        <a href="javascript:" data-url="{{ route('forwards.index') }}" data-modal="forwards">
                            <span class="icon forwards"></span>
                            <span class="text">{!! trans('front.forwards') !!}</span>
                        </a>
                    </li>
                    @endif
                </ul>
            </li>

            <li>
                <a href="javascript:" data-url="{!!route('my_account_settings.edit')!!}" data-modal="my_account_settings_edit" role="button" rel="tooltip" data-placement="bottom" title="{!!trans('front.setup')!!}">
                    <span class="icon setup"></span>
                    <span class="text">{!!trans('front.setup')!!}</span>
                </a>
            </li>

            @include('Frontend.Layouts.partials.notification_bell')

            <li class="dropdown">
                <a href="javascript:" class="dropdown-toggle" role="button" id="dropMyAccount" data-toggle="dropdown" rel="tooltip" data-placement="bottom" title="{!!trans('front.my_account')!!}">
                    <span class="icon account"></span>
                    <span class="text">{!!trans('front.my_account')!!}</span>
                </a>
                <ul class="dropdown-menu dropdown-menu-right" role="menu" aria-labelledby="dropMyAccount">
                    <li>
                        <a href="javascript:" data-url="{{ route('subscriptions.index') }}" data-modal="subscriptions_edit">
                            <span class="icon membership"></span>
                            <span class="text">{!!trans('front.subscriptions')!!}</span>
                        </a>
                    </li>
                    @if (Auth::User()->perm('custom_device_add', 'view'))
                        <li>
                            <a href="javascript:" data-url="{{ route('devices.subscriptions') }}" data-modal="device_subscriptions_index">
                                <span class="icon device"></span>
                                <span class="text">{!!trans('admin.device_plans')!!}</span>
                            </a>
                        </li>
                    @elseif (settings('main_settings.enable_device_plans') ?? false)
                    <li>
                        <a href="javascript:" data-url="{{ route('device_plans.index') }}" data-modal="device_plans_index">
                            <span class="icon device"></span>
                            <span class="text">{!!trans('admin.device_plans')!!}</span>
                        </a>
                    </li>
                    @endif
                    <li>
                        @if (isPublic())
                        <a href="{{ config('tobuli.frontend_change_password').auth()->user()->email }}">
                            <span class="icon password"></span>
                            <span class="text">{!!trans('front.change_password')!!}</span>
                        </a>
                        @else
                        <a href="javascript:" data-url="{{ route('my_account.edit') }}" data-modal="subscriptions_edit">
                            <span class="icon password"></span>
                            <span class="text">{!!trans('front.change_password')!!}</span>
                        </a>
                        @endif
                    </li>
                    <li>
                        <a href="{!!route('logout')!!}">
                            <span class="icon logout"></span>
                            <span class="text">{!!trans('global.log_out')!!}</span>
                        </a>
                    </li>
                </ul>
            </li>
            <li class="language-selection">
                <a href="javascript:" data-url="{{ route('languages.index') }}" data-modal="language-selection">
                    <span class="icon">
                        <img src="{{ Language::flag() }}" alt="Language" class="img-thumbnail">
                    </span>
                    <span class="text">{!!trans('global.language')!!}</span>
                </a>
            </li>
        </ul>
    </nav>
</div>