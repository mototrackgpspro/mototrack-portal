@if (Auth::User()->perm('reports', 'view'))
    <a class="rail-item {{ Route::currentRouteName() === 'dashboard' ? 'active' : '' }}" href="{{ route('dashboard') }}" title="Dashboard"><i class="fa fa-tachometer"></i><span class="rail-label">Dashboard</span></a>
@endif
<a class="rail-item {{ Route::currentRouteName() === 'objects.index' ? 'active' : '' }}" href="{{ route('objects.index') }}" title="Overview"><i class="fa fa-th-large"></i><span class="rail-label">Overview</span></a>
@if (Auth::User()->perm('reports', 'view'))
    <div class="dropdown rail-dropdown" id="railReportDropdown">
        <a class="rail-item {{ in_array(Route::currentRouteName(), ['reports.index', 'reports.distance_report_monthly', 'reports.distance_report_hourly', 'reports.distance_report_daily', 'reports.distance_report_location', 'reports.distance_report_objects', 'reports.distance_report_speed', 'reports.distance_report_trip', 'reports.distance_report_lastlocation', 'reports.distance_report_activity', 'reports.distance_report_movement_summary', 'reports.payment_report']) ? 'active' : '' }}" href="javascript:;" title="My report">
            <i class="fa fa-bar-chart"></i><span class="rail-label">My report</span><i class="fa fa-angle-right rail-caret"></i>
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
            <li class="{{ Route::currentRouteName() == 'reports.distance_report_movement_summary' ? 'active' : '' }}">
                <a href="{{ route('reports.distance_report_movement_summary') }}"><i class="fa fa-exchange"></i>Movement Summary</a>
            </li>
            <li class="{{ Route::currentRouteName() == 'reports.payment_report' ? 'active' : '' }}">
                <a href="{{ route('reports.payment_report') }}"><i class="fa fa-credit-card"></i>Payment Report</a>
            </li>
        </ul>
    </div>
@endif

{{-- Customer: pay for one or more devices with DGePay --}}
<a class="rail-item {{ request()->routeIs('payments.devices') ? 'active' : '' }}" href="{{ route('payments.devices') }}" title="Pay for Devices"><i class="fa fa-money"></i><span class="rail-label">Pay for Devices</span></a>

{{-- Admin shortcuts: same routes and permission checks as the top navigation (Tobuli/Helpers/NavigationHelper.php) --}}
@if (Auth::User()->can('view', new \Tobuli\Entities\User()))
    <a class="rail-item {{ request()->routeIs('admin.clients.*') ? 'active' : '' }}" href="{{ route('admin.clients.index') }}" title="Users"><i class="fa fa-users"></i><span class="rail-label">Users</span></a>
@endif
@if (Auth::User()->can('view', new \Tobuli\Entities\Device()))
    <a class="rail-item {{ request()->routeIs('admin.objects.*') ? 'active' : '' }}" href="{{ route('admin.objects.index') }}" title="Objects"><i class="fa fa-car"></i><span class="rail-label">Objects</span></a>
@endif
@if (Auth::User()->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.events.*') ? 'active' : '' }}" href="{{ route('admin.events.index') }}" title="Alerts"><i class="fa fa-bell"></i><span class="rail-label">Alerts</span></a>
@endif
@if (Auth::User()->isAdmin() || Auth::User()->canChangeAppearance())
    <a class="rail-item {{ request()->routeIs('admin.companies.*') ? 'active' : '' }}" href="{{ route('admin.companies.index') }}" title="Companies"><i class="fa fa-building"></i><span class="rail-label">Companies</span></a>
    <a class="rail-item {{ request()->routeIs('admin.sliders.*') ? 'active' : '' }}" href="{{ route('admin.sliders.index') }}" title="App Sliders"><i class="fa fa-sliders"></i><span class="rail-label">App Sliders</span></a>
@endif
@if (Auth::User()->isAdmin())
    <a class="rail-item {{ request()->routeIs('admin.device_plan.*') ? 'active' : '' }}" href="{{ route('admin.device_plan.index') }}" title="Device Plans"><i class="fa fa-cubes"></i><span class="rail-label">Device Plans</span></a>
    <a class="rail-item {{ request()->routeIs('admin.billing.*') ? 'active' : '' }}" href="{{ route('admin.billing.index') }}" title="Billing Plans"><i class="fa fa-credit-card"></i><span class="rail-label">Billing Plans</span></a>
@endif
@if (Auth::User()->isAdmin() || Auth::User()->canChangeAppearance())
    <a class="rail-item {{ request()->routeIs('admin.main_server_settings.*') ? 'active' : '' }}" href="{{ route('admin.main_server_settings.index') }}" title="Server Settings"><i class="fa fa-cogs"></i><span class="rail-label">Server Settings</span></a>
@endif
