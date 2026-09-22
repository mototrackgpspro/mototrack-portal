<style>
    /* ===== navy top-nav for the objects (map) page — mirrors Admin/Layouts/default ===== */
    :root{
        --navy:#123a6b;
        --navy-dark:#0d2b52;
        --navy-light:#1a4a86;
        --blue-accent:#2f7bd1;
        --blue-soft:#eaf2fc;
        --text-dark:#23324a;
        --border-grey:#e3e7ee;
    }

    /* remove old top white strip / fold effects */
    #header.folded{
        position:relative;
        z-index:1100;
        background:var(--navy);
    }
    #header.folded:before{ display:none; }

    /* ============ TOP NAVBAR (same look as admin panel) ============ */
    #header .top-nav{
        height:56px;
        background:var(--navy) !important;
        background-color:var(--navy) !important;
        display:flex;
        align-items:stretch;
        padding:0;
        margin:0;
        box-shadow:0 1px 3px rgba(0,0,0,.15);
        position:relative;
        z-index:50;
        border:none;
        font-size:13px;
        font-weight:400;
    }
    #header .top-nav .brand-block{
        width:230px;
        background:#fff;
        display:flex;
        align-items:center;
        padding:0 18px;
        flex-shrink:0;
    }
    #header .top-nav .brand-block .navbar-brand{
        background:transparent;
        border:none;
        max-width:260px;
        height:100%;
        width:100%;
        padding:0;
        margin:0;
        color:#202020;
        display:flex;
        align-items:center;
    }
    #header .top-nav .brand-block .navbar-brand:before,
    #header .top-nav .brand-block .navbar-brand:after{ display:none; }
    #header .top-nav .brand-block .navbar-brand img{
        max-width:220px;
        max-height:150px;
        width:auto;
        height:auto;
        margin-right:8px;
        object-fit:contain;
        display:inline;
        vertical-align:middle;
    }

    #header .top-nav .main-nav{
        display:flex;
        flex:1;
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
        flex-direction:column;
        align-items:center;
        justify-content:center;
        color:#c4d3ea;
        width:110px;
        font-size:12px;
        border-right:1px solid rgba(255,255,255,.06);
        position:relative;
        float:none;
    }
    #header .top-nav .main-nav > li > a{
        display:flex;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        gap:3px;
        width:100%;
        height:100%;
        color:#c4d3ea;
        font-size:12px;
        background:transparent;
        text-decoration:none;
        padding:0;
        line-height:1.3;
    }
    #header .top-nav .main-nav > li > a:hover{ color:#fff; background:var(--navy-dark); }
    #header .top-nav .main-nav > li.active > a,
    #header .top-nav .main-nav > li.open > a{
        background:var(--navy-dark);
        color:#fff;
        box-shadow:inset 0 -3px 0 var(--blue-accent);
    }
    #header .top-nav .main-nav li .icon{ font-size:16px; line-height:1.2; }
    #header .top-nav .main-nav > li > a .icon+.text{ display:inline; }
    #header .top-nav .main-nav li .text{ vertical-align:middle; }
    #header .top-nav .main-nav li .caret{ border-top-color:currentColor; margin-left:2px; }
    #header .top-nav .main-nav > li:last-child{
        margin-left:auto;
        width:auto;
        min-width:150px;
        padding:0 16px;
        border-right:none;
        border-left:1px solid rgba(255,255,255,.06);
        font-weight:600;
        color:#fff;
    }
    #header .top-nav .main-nav > li:last-child > a{
        flex-direction:row;
        font-weight:600;
        color:#fff;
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

    /* ============ RESPONSIVE (same breakpoints as admin) ============ */
    @media (max-width: 1199px){
        #header .top-nav .brand-block{ width:200px; }
        #header .top-nav .main-nav > li{ width:96px; }
    }
    @media (max-width: 991px){
        #header .top-nav .brand-block{ width:170px; padding:0 14px; }
        #header .top-nav .brand-block .navbar-brand img{ max-width:130px; }
        #header .top-nav .main-nav > li{ width:88px; font-size:11px; }
        #header .top-nav .main-nav > li:last-child{ min-width:120px; padding:0 10px; }
    }
    @media (max-width: 767px){
        #header .top-nav .navbar-toggle{ display:block !important; margin-left:auto !important; padding:0 16px !important; }
        #header .top-nav{
            flex-wrap:nowrap !important;
            height:56px !important;
            min-height:56px !important;
            position:relative !important;
        }
        #header .top-nav .brand-block{ width:auto !important; flex:1 !important; padding:0 14px !important; }
        #header .top-nav .brand-block .navbar-brand img{ max-width:130px !important; height:auto !important; }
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
            border-right:none !important;
            border-bottom:1px solid rgba(255,255,255,.06) !important;
            float:none !important;
            display:block !important;
        }
        #header .top-nav .main-nav > li > a{
            flex-direction:row !important;
            justify-content:flex-start !important;
            padding:13px 16px !important;
            gap:10px !important;
            width:100% !important;
            height:auto !important;
            color:#c4d3ea !important;
            font-size:13px !important;
            background:transparent !important;
            text-decoration:none !important;
        }
        #header .top-nav .main-nav > li > a:hover,
        #header .top-nav .main-nav > li > a:focus{ color:#fff !important; background:var(--navy-dark) !important; }
        #header .top-nav .main-nav li .icon{ font-size:15px !important; }
        #header .top-nav .main-nav li .text{ display:inline !important; }
        #header .top-nav .main-nav > li:last-child{
            margin-left:0 !important;
            width:100% !important;
            min-width:0 !important;
            padding:0 !important;
            border-left:none !important;
        }
        #header .top-nav .main-nav > li:last-child > a{ flex-direction:row !important; justify-content:flex-start !important; }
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
        <div class="brand-block">
            @if ( Appearance::assetFileExists('logo') )
                <a class="navbar-brand" href="/" title="{{ Appearance::getSetting('server_name') }}"><img src="{{ Appearance::getAssetFileUrl('logo') }}"></a>
            @endif
        </div>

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

            @if ( Auth::User()->perm('chat', 'view') )
            <li>
                <a href="javascript:" data-url="{!!route('chat.index')!!}" data-modal="chat" role="button" rel="tooltip" data-placement="bottom" title="{!!trans('front.chat')!!}">
                    <span class="icon chat"></span>
                    <span class="text">{!!trans('front.chat')!!}</span>
                    <span id="unread-msg-count" class="badge"></span>
                </a>
            </li>
            @endif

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