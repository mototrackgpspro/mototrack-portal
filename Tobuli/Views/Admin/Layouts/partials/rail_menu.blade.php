@if (Auth::User()->perm('reports', 'view'))
    <a class="rail-item {{ Route::currentRouteName() === 'dashboard' ? 'active' : '' }}" href="{{ route('dashboard') }}" title="Dashboard"><i class="fa fa-tachometer"></i><span class="rail-label">Dashboard</span></a>
@endif
<a class="rail-item {{ Route::currentRouteName() === 'objects.index' ? 'active' : '' }}" href="{{ route('objects.index') }}" title="Overview"><i class="fa fa-th-large"></i><span class="rail-label">Overview</span></a>
@if (Auth::User()->perm('history', 'view'))
    <a class="rail-item {{ request()->routeIs('playback.*') ? 'active' : '' }}" href="{{ route('playback.index') }}" title="Playback"><i class="fa fa-play-circle"></i><span class="rail-label">Playback</span></a>
@endif
@if (Auth::User()->perm('reports', 'view'))
    <div class="dropdown rail-dropdown" id="railReportDropdown">
        <a class="rail-item {{ in_array(Route::currentRouteName(), ['reports.index', 'reports.distance_report_monthly', 'reports.distance_report_hourly', 'reports.distance_report_daily', 'reports.distance_report_location', 'reports.distance_report_objects', 'reports.distance_report_speed', 'reports.distance_report_trip', 'reports.distance_report_lastlocation', 'reports.distance_report_activity', 'reports.distance_report_movement_summary', 'reports.payment_report', 'reports.due_report', 'reports.alert_report', 'reports.fuel_alert_report', 'reports.device_activation_report']) ? 'active' : '' }}" href="javascript:;" title="My report">
            <i class="fa fa-bar-chart"></i><span class="rail-label">My report</span><i class="fa fa-angle-right rail-caret"></i>
        </a>
        <ul class="dropdown-menu" role="menu">
            @if (Auth::User()->perm('rpt_daily', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_daily' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_daily') }}"><i class="fa fa-calendar"></i>Daily Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_monthly', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_monthly' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_monthly') }}"><i class="fa fa-calendar"></i>Monthly Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_hourly', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_hourly' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_hourly') }}"><i class="fa fa-clock-o"></i>Hourly Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_location', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_location' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_location') }}"><i class="fa fa-map-marker"></i>Location Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_engine', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_objects' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_objects') }}"><i class="fa fa-list-alt"></i>Engine Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_speed', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_speed' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_speed') }}"><i class="fa fa-tachometer"></i>Speed Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_trip', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_trip' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_trip') }}"><i class="fa fa-road"></i>Trip Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_lastlocation', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_lastlocation' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_lastlocation') }}"><i class="fa fa-map-pin"></i>Last Location</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_activity', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_activity' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_activity') }}"><i class="fa fa-bar-chart"></i>Vehicle Activity</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_movement', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_movement_summary' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_movement_summary') }}"><i class="fa fa-exchange"></i>Movement Summary</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_alert', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.alert_report' ? 'active' : '' }}">
                <a href="{{ route('reports.alert_report') }}"><i class="fa fa-bell"></i>Alert Report</a>
            </li>
            @endif
            {{-- MotoTrack: Fuel Alert Report hidden for now. To show it again, remove this line and the closing line below.
            @if (Auth::User()->perm('rpt_fuel_alert', 'view'))
            <li class="{{ Route::currentRouteName() == 'reports.fuel_alert_report' ? 'active' : '' }}">
                <a href="{{ route('reports.fuel_alert_report') }}"><i class="fa fa-tint"></i>Fuel Alert Report</a>
            </li>
            @endif
            --}}
            @if (Auth::User()->perm('rpt_device_activation', 'view') && ! Auth::User()->isSubAccount())
            <li class="{{ Route::currentRouteName() == 'reports.device_activation_report' ? 'active' : '' }}">
                <a href="{{ route('reports.device_activation_report') }}"><i class="fa fa-paper-plane"></i>Device Activation</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_payment', 'view') && ! Auth::User()->isSubAccount())
            <li class="{{ Route::currentRouteName() == 'reports.payment_report' ? 'active' : '' }}">
                <a href="{{ route('reports.payment_report') }}"><i class="fa fa-credit-card"></i>Payment Report</a>
            </li>
            @endif
            @if (Auth::User()->perm('rpt_due', 'view') && ! Auth::User()->isSubAccount())
            <li class="{{ Route::currentRouteName() == 'reports.due_report' ? 'active' : '' }}">
                <a href="{{ route('reports.due_report') }}"><i class="fa fa-hourglass-half"></i>Due Report</a>
            </li>
            @endif
        </ul>
    </div>
@endif

{{-- Sub Accounts: main customer accounts only --}}
@if (Auth::User()->canManageSubAccounts())
    <a class="rail-item {{ request()->routeIs('sub_accounts.*') ? 'active' : '' }}" href="{{ route('sub_accounts.index') }}" title="Sub Accounts"><i class="fa fa-users"></i><span class="rail-label">Sub Accounts</span></a>
@endif

{{-- Pay for Devices: admin only --}}
@if (Auth::User()->isAdmin())
    <a class="rail-item {{ request()->routeIs('payments.devices*') ? 'active' : '' }}" href="{{ route('payments.devices') }}" title="Pay for Devices"><i class="fa fa-money"></i><span class="rail-label">Pay for Devices</span></a>
@endif

{{-- Admin shortcuts. Each check matches the page's own access rule:
     /admin/users/* pages need admin or manager (auth.manager middleware) plus the view permission;
     Alerts and Device Plans need admin (auth.admin middleware). --}}
@php
    $__railUser = Auth::User();
    $__railAdminOrManager = $__railUser->isAdmin() || $__railUser->isManager();
@endphp
@if ($__railAdminOrManager && $__railUser->can('view', new \Tobuli\Entities\User()))
    <a class="rail-item {{ request()->routeIs('admin.clients.*') ? 'active' : '' }}" href="{{ route('admin.clients.index') }}" title="Users"><i class="fa fa-users"></i><span class="rail-label">Users</span></a>
@endif
@if ($__railUser->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.staff.*') ? 'active' : '' }}" href="{{ route('admin.staff.index') }}" title="Staff"><i class="fa fa-user-secret"></i><span class="rail-label">Staff</span></a>
@endif
@if ($__railAdminOrManager && $__railUser->can('view', new \Tobuli\Entities\Device()))
    <a class="rail-item {{ request()->routeIs('admin.objects.*') ? 'active' : '' }}" href="{{ route('admin.objects.index') }}" title="Devices"><i class="fa fa-car"></i><span class="rail-label">Devices</span></a>
@endif
@if ($__railUser->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.alert_center.*') ? 'active' : '' }}" href="{{ (Route::has('admin.alert_center.index') ? route('admin.alert_center.index') : route('admin.events.index')) }}" title="Alerts"><i class="fa fa-bell"></i><span class="rail-label">Alerts</span></a>
@endif
@if ($__railUser->isAdmin() || ($__railUser->isManager() && $__railUser->canChangeAppearance()))
    <a class="rail-item {{ request()->routeIs('admin.sliders.*') ? 'active' : '' }}" href="{{ route('admin.sliders.index') }}" title="App Sliders"><i class="fa fa-sliders"></i><span class="rail-label">App Sliders</span></a>
@endif
@if ($__railUser->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.tutorials.*') ? 'active' : '' }}" href="{{ route('admin.tutorials.index') }}" title="App Tutorials"><i class="fa fa-play-circle"></i><span class="rail-label">App Tutorials</span></a>
@endif
@if ($__railUser->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.device_plan.*') ? 'active' : '' }}" href="{{ route('admin.device_plan.index') }}" title="Monthly Plans"><i class="fa fa-cubes"></i><span class="rail-label">Monthly Plans</span></a>
@endif
@if ($__railUser->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.erp_clients.*') ? 'active' : '' }}" href="{{ route('admin.erp_clients.index') }}" title="API Clients"><i class="fa fa-plug"></i><span class="rail-label">API Clients</span></a>
@endif
@if ($__railUser->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.server_status.*') ? 'active' : '' }}" href="{{ route('admin.server_status.index') }}" title="Server Status"><i class="fa fa-heartbeat"></i><span class="rail-label">Server Status</span></a>
    <a class="rail-item {{ request()->routeIs('admin.device_postmortem.*') ? 'active' : '' }}" href="{{ route('admin.device_postmortem.index') }}" title="Device Postmortem"><i class="fa fa-stethoscope"></i><span class="rail-label">Device Postmortem</span></a>
@endif
