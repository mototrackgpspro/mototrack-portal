<!DOCTYPE html>
<!--[if IE 8]> <html lang="{{ Language::iso() }}" class="ie8 no-js"> <![endif]-->
<!--[if IE 9]> <html lang="{{ Language::iso() }}" class="ie9 no-js"> <![endif]-->
<!--[if !IE]><!-->
<html lang="{{ Language::iso() }}" class="no-js">
<!--<![endif]-->

<head>
    <meta charset="utf-8"/>
    <title>{{ Appearance::getSetting('server_name') }}</title>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="app-version" content="{{ config('tobuli.version') }}">
    <meta name="app-build" content="{{ config('app.build') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="author" content="Seosmart Ecuador" />
    <meta name="copyright" content="Software desarrollado por Seosmart Ecuador" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <link rel="shortcut icon" href="{{ Appearance::getAssetFileUrl('favicon') }}"/>

    <!-- Bootstrap 3.3.5 (matches existing project) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/3.3.5/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" type="text/css" href="{{ asset_resource('assets/css/'.Appearance::getSetting('template_color').'.css') }}" />

    <style>
      :root{
        --navy-dark:   #0d2b52;
        --navy:        #123a6b;
        --navy-light:  #1a4a86;
        --blue-accent: #2f7bd1;
        --blue-soft:   #eaf2fc;
        --border-grey: #e3e7ee;
        --text-dark:   #23324a;
        --text-mute:   #7c8aa0;
        --ok-green:    #35b26f;
        --warn-orange: #f2a93b;
        --danger-red:  #e5484d;
      }

      html, body{
        height:100%;
        background:#f2f4f7;
        font-family:"Helvetica Neue", Arial, "PingFang SC", sans-serif;
        color:var(--text-dark);
        font-size:13px;
      }

      a{ cursor:pointer; }
      a:focus, a:hover{ text-decoration:none; }

      /* ============ TOP NAVBAR ============ */
      .top-nav{
        height:56px;
        background:var(--navy);
        display:flex;
        align-items:stretch;
        padding:0;
        box-shadow:0 1px 3px rgba(0,0,0,.15);
        position:relative;
        z-index:50;
      }
      .brand-block{
        width:230px;
        background:#fff;
        display:flex;
        align-items:center;
        padding:0 18px;
        flex-shrink:0;
      }
      .brand-block img.logo-mark{
        max-width:220px;
        max-height:150px;
        width:auto;
        height:auto;
        margin-right:8px;
        object-fit:contain;
      }
      .brand-block .brand-text{
        font-weight:700;
        font-size:15px;
        letter-spacing:.5px;
        color:var(--navy);
        line-height:1.1;
      }
      .brand-block .brand-text small{
        display:block;
        font-size:9px;
        font-weight:600;
        color:var(--blue-accent);
        letter-spacing:1px;
      }

      .main-nav{
        display:flex;
        flex:1;
        margin:0;
        padding:0;
        list-style:none;
      }
      .main-nav > li{
        display:flex;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        color:#c4d3ea;
        width:110px;
        font-size:12px;
        border-right:1px solid rgba(255,255,255,.06);
        position:relative;
      }
      .main-nav > li > a{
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
      }
      .main-nav > li > a:hover{ color:#fff; background:var(--navy-dark); }
      .main-nav > li.active > a,
      .main-nav > li.open > a{
        background:var(--navy-dark);
        color:#fff;
        box-shadow:inset 0 -3px 0 var(--blue-accent);
      }
      .main-nav li .icon{ font-size:16px; line-height:1.2; }
      .main-nav li .caret{ border-top-color:currentColor; margin-left:2px; }
      .main-nav > li:last-child{
        margin-left:auto;
        width:auto;
        min-width:150px;
        padding:0 16px;
        border-right:none;
        border-left:1px solid rgba(255,255,255,.06);
        font-weight:600;
        color:#fff;
      }
      .main-nav > li:last-child > a{
        flex-direction:row;
        font-weight:600;
        color:#fff;
      }
      .main-nav > li > ul.dropdown-menu{
        top:100%;
        margin-top:0;
        border:none;
        border-radius:0 0 4px 4px;
        box-shadow:0 6px 16px rgba(0,0,0,.12);
        padding:6px 0;
        min-width:220px;
      }
      .main-nav > li > ul.dropdown-menu > li > a{
        padding:9px 16px;
        font-size:12.5px;
        color:var(--text-dark);
      }
      .main-nav > li > ul.dropdown-menu > li > a .icon{ margin-right:8px; color:var(--blue-accent); font-size:13px; }
      .main-nav > li > ul.dropdown-menu > li > a:hover{ background:var(--blue-soft); color:var(--navy); }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu{
        border:1px solid var(--border-grey);
        border-radius:4px;
        box-shadow:0 6px 16px rgba(0,0,0,.12);
        padding:6px 0;
        min-width:220px;
      }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a{
        padding:9px 16px;
        font-size:12.5px;
        color:var(--text-dark);
      }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a .icon{ margin-right:8px; color:var(--blue-accent); font-size:13px; }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a:hover{ background:var(--blue-soft); color:var(--navy); }

      /* mobile nav toggle */
      .nav-toggle{
        display:none;
        background:transparent;
        border:none;
        cursor:pointer;
        margin-left:auto;
        padding:0 16px;
        outline:none;
      }
      .nav-toggle .icon-bar{
        display:block;
        width:20px;
        height:2px;
        background:#fff;
        border-radius:1px;
        margin:4px 0;
      }

      /* ============ APP BODY LAYOUT ============ */
      .app-body{
        display:flex;
        min-height:calc(100vh - 56px - 34px);
      }

      /* left icon rail */
      .icon-rail{
        width:96px;
        background:#fff;
        flex-shrink:0;
        display:flex;
        flex-direction:column;
        align-items:center;
        padding-top:14px;
        border-right:1px solid var(--border-grey);
      }
      .icon-rail .rail-item{
        width:80px;
        text-align:center;
        padding:14px 0;
        color:var(--text-mute);
        font-size:11.5px;
        font-weight:600;
        border-radius:8px;
        margin-bottom:8px;
        display:block;
        text-decoration:none;
        box-sizing:border-box;
      }
      .icon-rail .rail-item i{ display:block; font-size:20px; margin-bottom:6px; }
      .icon-rail .rail-item.active{ background:var(--blue-accent); color:#fff; box-shadow:0 4px 10px rgba(47,123,209,.35); }
      .icon-rail .rail-item:hover:not(.active){ background:#f5f8fc; color:var(--navy); text-decoration:none; }

      /* dropdown toggle box — same size/box as a plain rail-item, no caret icon at all */
      .rail-dropdown{
        position:relative;
        width:80px;
        margin-bottom:8px;
      }
      .rail-dropdown .rail-item{
        width:100%;
        margin-bottom:0;
      }
      .rail-dropdown .rail-item:hover:not(.active){
        background:#f5f8fc;
        color:var(--navy);
      }

      /* submenu — plain flat list, intentionally NOT styled like the parent rail-item boxes */
      .rail-dropdown .dropdown-menu{
        left:88px;
        top:0;
        width:180px;
        border:1px solid var(--border-grey);
        border-radius:6px;
        box-shadow:0 6px 16px rgba(0,0,0,.14);
        padding:4px 0;
        background:#fff;
      }
      .rail-dropdown .dropdown-menu > li{
        display:block;
        margin:0;
      }
      .rail-dropdown .dropdown-menu > li > a{
        display:flex;
        align-items:center;
        gap:10px;
        text-align:left;
        padding:9px 14px;
        color:var(--text-dark);
        font-size:12.5px;
        font-weight:500;
        border-left:2px solid transparent;
        text-decoration:none;
        border-radius:0;
      }
      .rail-dropdown .dropdown-menu > li > a > i{
        font-size:13px;
        width:14px;
        text-align:center;
        color:var(--text-mute);
        margin:0;
        display:inline-block;
      }
      .rail-dropdown .dropdown-menu > li > a:hover,
      .rail-dropdown .dropdown-menu > li > a:focus{
        background:var(--blue-soft);
        color:var(--navy);
        text-decoration:none;
      }
      .rail-dropdown .dropdown-menu > li > a:hover > i{ color:var(--blue-accent); }
      .rail-dropdown .dropdown-menu > li.active > a{
        background:var(--blue-soft);
        color:var(--blue-accent);
        border-left-color:var(--blue-accent);
        font-weight:600;
        box-shadow:none;
      }
      .rail-dropdown .dropdown-menu > li.active > a > i{ color:var(--blue-accent); }

      /* ============ CONTENT ============ */
      .content{
        flex:1;
        min-width:0;
      }
      .content .alert{
        border-radius:4px;
        box-shadow:0 1px 3px rgba(0,0,0,.06);
      }

      /* admin data panels */
      .content .panel-default{
        background:#fff;
        border:1px solid var(--border-grey);
        border-radius:6px;
        box-shadow:0 1px 3px rgba(0,0,0,.06);
        margin-bottom:20px;
      }
      .content .panel-default > .panel-heading{
        background:#fff;
        border-bottom:1px solid var(--border-grey);
        padding:16px 18px;
        border-radius:6px 6px 0 0;
      }
      .content .panel-default > .panel-heading .panel-title{
        font-size:14px;
        font-weight:700;
        color:var(--text-dark);
        line-height:34px;
      }
      .content .panel-form{
        display:flex;
        gap:10px;
        float:right;
      }
      .content .panel-form .form-group.search{ width:220px; margin-bottom:0; }
      .content .panel-form .form-control{
        border:1px solid var(--border-grey);
        border-radius:4px;
        font-size:12.5px;
        height:34px;
        box-shadow:none;
      }
      .content .panel-form .form-control:focus{
        border-color:var(--blue-accent);
        box-shadow:inset 0 1px 1px rgba(0,0,0,.06), 0 0 4px rgba(47,123,209,.25);
      }
      .content .panel-default > .panel-body{
        padding:14px;
        overflow-x:auto;
      }
      .content .table-list{
        margin-bottom:0;
      }
      .content .table-list > thead > tr > th{
        border-bottom:1px solid var(--border-grey);
        background:#f7f9fc;
        font-size:11.5px;
        font-weight:600;
        color:var(--text-mute);
        padding:12px 14px;
        white-space:nowrap;
      }
      .content .table-list > tbody > tr > td{
        padding:12px 14px;
        border-top:1px solid var(--border-grey);
        vertical-align:middle;
        white-space:nowrap;
        color:var(--text-dark);
      }
      .content .table-list > tbody > tr:hover{ background:#fafcff; }
      .content .table-list .checkbox label{ margin:0; }
      .nav-pagination{
        padding:12px 18px;
        border-top:1px solid var(--border-grey);
        overflow:hidden;
      }
      .nav-pagination .pagination{ margin:0; }
      .nav-pagination .pagination > li > a,
      .nav-pagination .pagination > li > span{
        border:1px solid var(--border-grey);
        color:var(--blue-accent);
        font-size:12px;
        padding:5px 10px;
      }
      .nav-pagination .pagination > .active > a,
      .nav-pagination .pagination > .active > a:hover{
        background:var(--blue-accent);
        border-color:var(--blue-accent);
      }

      /* ============ FOOTER ============ */
      #footer{
        height:34px;
        line-height:34px;
        background:#fff;
        border-top:1px solid var(--border-grey);
        font-size:11.5px;
        color:var(--text-mute);
      }
      #footer .container-fluid{ padding:0 20px; }

      /* scrollbars */
      ::-webkit-scrollbar{ width:6px; height:6px; }
      ::-webkit-scrollbar-thumb{ background:#d3dae5; border-radius:3px; }

      /* ============ RESPONSIVE ============ */
      /* placed LAST so these overrides actually win on small screens */
      @media (max-width: 1199px){
        .brand-block{ width:200px; }
        .main-nav > li{ width:96px; }
      }
      @media (max-width: 991px){
        .brand-block{ width:170px; padding:0 14px; }
        .brand-block img.logo-mark{ max-width:130px; }
        .main-nav > li{ width:86px; }
        .main-nav > li:last-child{ min-width:120px; padding:0 10px; }
      }
      @media (max-width: 767px){
        .nav-toggle{ display:block; }
        .top-nav{
          flex-wrap:wrap;
          height:auto;
          min-height:56px;
        }
        .brand-block{
          width:auto;
          flex:1;
        }
        .main-nav{
          display:none;
          width:100%;
          flex-direction:column;
          align-items:stretch;
          background:var(--navy-dark);
          border-top:1px solid rgba(255,255,255,.08);
          max-height:calc(100vh - 56px);
          overflow-y:auto;
        }
        .top-nav.open .main-nav{ display:flex; }
        .main-nav > li{
          width:100%;
          border-right:none;
          border-bottom:1px solid rgba(255,255,255,.06);
        }
        .main-nav > li > a{
          flex-direction:row;
          justify-content:flex-start;
          padding:13px 16px;
          gap:10px;
        }
        .main-nav li .icon{ font-size:15px; }
        .main-nav > li:last-child{
          margin-left:0;
          width:100%;
          min-width:0;
          padding:0;
          border-left:none;
        }
        .main-nav > li:last-child > a{ flex-direction:row; justify-content:flex-start; }
        .main-nav > li > ul.dropdown-menu,
        .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu{
          position:static;
          float:none;
          box-shadow:none;
          border:none;
          border-radius:0;
          background:rgba(255,255,255,.06);
          min-width:0;
        }
        .main-nav > li > ul.dropdown-menu > li > a,
        .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a{
          color:#e4ecf8;
          padding-left:28px;
        }
        .main-nav > li > ul.dropdown-menu > li > a:hover,
        .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a:hover{ background:rgba(255,255,255,.12); color:#fff; }
        .app-body{ flex-direction:column; min-height:calc(100vh - 56px - 34px); }
        .icon-rail{
          width:100%;
          flex-direction:row;
          justify-content:flex-start;
          padding:8px 10px;
          border-right:none;
          border-bottom:1px solid var(--border-grey);
          overflow-x:auto;
        }
        .icon-rail .rail-item{
          width:auto;
          display:flex;
          align-items:center;
          gap:6px;
          padding:8px 14px;
          margin-bottom:0;
          margin-right:8px;
          white-space:nowrap;
          flex-shrink:0;
        }
        .icon-rail .rail-item i{ font-size:15px; margin-bottom:0; }
        .rail-dropdown{ width:auto; margin-bottom:0; }
        .rail-dropdown .dropdown-menu{ left:0; top:100%; width:auto; min-width:200px; }
        .content{ padding:12px 10px; }
        .content .panel-form{ float:none; flex-direction:column; }
        .content .panel-form .form-group.search{ width:100%; }
        .nav-pagination{ overflow-x:auto; }
      }
    </style>

    @yield('styles')
</head>

<body class="admin-layout">

<!-- ============ TOP NAVIGATION ============ -->
<div class="top-nav">
    <div class="brand-block">
        @if ( Appearance::assetFileExists('logo') )
            <img class="logo-mark" src="{{ Appearance::getAssetFileUrl('logo') }}">
        @endif
    </div>

    <button class="nav-toggle" type="button" id="navToggle">
        <span class="icon-bar"></span>
        <span class="icon-bar"></span>
        <span class="icon-bar"></span>
    </button>

    <ul class="main-nav">
        {!! getNavigation() !!}
    </ul>
</div>

<!-- ============ APP BODY ============ -->
<div class="app-body">

    <!-- left icon rail -->
    <div class="icon-rail">
        <a class="rail-item active" href="{{ route('objects.index') }}"><i class="fa fa-th-large"></i>Overview</a>

        <div class="dropdown rail-dropdown" id="railReportDropdown">
            <a class="rail-item {{ in_array(Route::currentRouteName(), ['reports.index', 'reports.distance_report_monthly', 'reports.distance_report_hourly']) ? 'active' : '' }}"
               href="javascript:;">
                <i class="fa fa-bar-chart"></i>My report
            </a>
            <ul class="dropdown-menu" role="menu">
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_daily' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_daily') }}"><i class="fa fa-calendar"></i>Daily Report</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_monthly' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_monthly') }}"><i class="fa fa-calendar"></i>Monthly Report</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_hourly' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_hourly') }}"><i class="fa fa-clock-o"></i>Hourly Report</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_location' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_location') }}"><i class="fa fa-map-marker"></i>Location Report</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_objects' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_objects') }}"><i class="fa fa-list-alt"></i>Engine Report</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_speed' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_speed') }}"><i class="fa fa-tachometer"></i>Speed Report</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_trip' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_trip') }}"><i class="fa fa-road"></i>Trip Report</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_lastlocation' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_lastlocation') }}"><i class="fa fa-map-pin"></i>Last Location</a>
                </li>
                <li class="{{ Route::currentRouteName() == 'reports.distance_report_activity' ? 'active' : '' }}">
                    <a href="{{ route('reports.distance_report_activity') }}"><i class="fa fa-bar-chart"></i>Vehicle Activity</a>
                </li>
                
            </ul>
        </div>

        <a class="rail-item" href="#"><i class="fa fa-file-text-o"></i>Auto report</a>
        <a class="rail-item" href="{{ route('tasks.index') }}"><i class="fa fa-list-alt"></i>Task center</a>
    </div>

    <div class="content">
        <div class="container-fluid">
            @if (Session::has('success'))
                <div class="alert alert-success">
                    {!! Session::get('success') !!}
                </div>
            @endif
            @if (Session::has('error'))
                <div class="alert alert-danger">
                    {!! Session::get('error') !!}
                </div>
            @endif

            @yield('content')
        </div>
    </div>

</div>

<div id="footer">
    <div class="container-fluid">
        <p>
            <span>{{ date('Y') }} &copy; {{ Appearance::getSetting('server_name') }}
            | {{ CustomFacades\Server::ip() }}
            | v{{ config('tobuli.version') }}
            @if (Auth::User()->isAdmin())
                @if ( $limit = CustomFacades\Server::getDeviceLimit())
                     | {{ "1-$limit " . strtolower(trans('front.objects')) }}
                @endif

                | {{ trans('front.last_update') }}: {{ Formatter::time()->human(CustomFacades\Server::lastUpdate()) }}

                @if (CustomFacades\Server::isSpacePercentageWarning())
                    | <i style="color: red;">Server disk space is almost full</i>
                @endif

                @foreach(CustomFacades\Server::getMessages() as $message)
                    | {!! $message !!}
                @endforeach
            @endif
            </span>
        </p>
    </div>
</div>

@include('Frontend.Layouts.partials.trans')

<script src="{{ asset_resource('assets/js/core.js') }}"></script>
<script src="{{ asset_resource('assets/js/app.js') }}"></script>

@include('Frontend.Layouts.partials.app')

@yield('javascript')
@stack('javascript')

<script>
    $.ajaxSetup({cache: false});
    window.lang = {
        nothing_selected: '{{ trans('front.nothing_selected') }}',
        color: '{{ trans('validation.attributes.color') }}',
        from: '{{ trans('front.from') }}',
        to: '{{ trans('front.to') }}',
        add: '{{ trans('global.add') }}'
    };
    app.lang = {!! json_encode(Language::get()) !!};
    app.initSocket();

    $('#navToggle').on('click', function() {
        $('.top-nav').toggleClass('open');
    });

    // Rail "My report" dropdown — plain click toggle, independent of Bootstrap's dropdown JS
    (function () {
        var $rail = $('#railReportDropdown');

        $rail.on('click', '> .rail-item', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var isOpen = $rail.hasClass('open');
            $('.rail-dropdown.open').not($rail).removeClass('open');
            $rail.toggleClass('open', !isOpen);
        });

        // clicking an actual menu link closes the dropdown and lets navigation happen
        $rail.on('click', '.dropdown-menu a', function () {
            $rail.removeClass('open');
        });

        // click anywhere else closes it
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#railReportDropdown').length) {
                $rail.removeClass('open');
            }
        });
    })();
</script>

<div class="modal" id="modalDeleteConfirm">
    <div class="contents">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-hidden="true">×</button>
                    <h3 class="modal-title thin" id="modalConfirmLabel">{{ trans('admin.delete') }}</h3>
                </div>
                <div class="modal-body">
                    <p>{{ trans('admin.do_delete') }}</p>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-main" onclick="modal_delete.del();">{{ trans('admin.yes') }}</button>
                    <button class="btn btn-side" data-dismiss="modal" aria-hidden="true">{{ trans('global.cancel') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal" id="js-confirm-link" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-body">
                loading
            </div>
            <div class="modal-footer" style="margin-top: 0">
                <button type="button" value="confirm" class="btn btn-main submit js-confirm-link-yes">{{ trans('admin.confirm') }}</button>
                <button type="button" value="cancel" class="btn btn-side" data-dismiss="modal">{{ trans('admin.cancel') }}</button>
            </div>
        </div>
    </div>
</div>
<div class="modal" id="modalError">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">×</button>
                <h3 class="modal-title thin" id="modalErrorLabel">{{ trans('global.error_occurred') }}</h3>
            </div>
            <div class="modal-body">
                <p class="alert alert-danger"></p>
            </div>
            <div class="modal-footer">
                <button class="btn default" data-dismiss="modal" aria-hidden="true">{{ trans('global.close') }}</button>
            </div>
        </div>
    </div>
</div>

<div class="modal" id="modalSuccess">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">×</button>
                <h3 class="modal-title thin" id="modalSuccessLabel">{{ trans('global.warning') }}</h3>
            </div>
            <div class="modal-body">
                <p class="alert alert-success"></p>
            </div>
            <div class="modal-footer">
                <button class="btn default" data-dismiss="modal" aria-hidden="true">{{ trans('global.close') }}</button>
            </div>
        </div>
    </div>
</div>

</body>
</html>