{{-- Left menu for Regional Head / Sales (used by the admin layout instead of the normal menu) --}}
@php
    $__u = Auth::user();
    $__head = \Staff\Roles::isRegionalHead($__u);
    $__sales = \Staff\Roles::isSales($__u);
@endphp
<a class="rail-item {{ request()->routeIs('staff.home') ? 'active' : '' }}" href="{{ route('staff.home') }}" title="Dashboard"><i class="fa fa-tachometer"></i><span class="rail-label">Dashboard</span></a>
<a class="rail-item {{ request()->routeIs('staff.customers.*') ? 'active' : '' }}" href="{{ route('staff.customers.index') }}" title="{{ $__sales ? 'Due Customers' : 'Customers' }}"><i class="fa fa-users"></i><span class="rail-label">{{ $__sales ? 'Due Customers' : 'Customers' }}</span></a>
@if ($__head)
    <a class="rail-item {{ request()->routeIs('staff.vehicles.*') ? 'active' : '' }}" href="{{ route('staff.vehicles.index') }}" title="Vehicles"><i class="fa fa-car"></i><span class="rail-label">Vehicles</span></a>
    <a class="rail-item {{ request()->routeIs('staff.payments.*') ? 'active' : '' }}" href="{{ route('staff.payments.index') }}" title="Payments"><i class="fa fa-list-alt"></i><span class="rail-label">Payments</span></a>
    @php
        $__reports = [
            'reports.distance_report_daily'            => ['fa-calendar', 'Daily Report'],
            'reports.distance_report_monthly'          => ['fa-calendar', 'Monthly Report'],
            'reports.distance_report_hourly'           => ['fa-clock-o', 'Hourly Report'],
            'reports.distance_report_location'         => ['fa-map-marker', 'Location Report'],
            'reports.distance_report_objects'          => ['fa-list-alt', 'Engine Report'],
            'reports.distance_report_speed'            => ['fa-tachometer', 'Speed Report'],
            'reports.distance_report_trip'             => ['fa-road', 'Trip Report'],
            'reports.distance_report_lastlocation'     => ['fa-map-pin', 'Last Location'],
            'reports.distance_report_activity'         => ['fa-bar-chart', 'Vehicle Activity'],
            'reports.distance_report_movement_summary' => ['fa-exchange', 'Movement Summary'],
        ];
    @endphp
    <div class="dropdown rail-dropdown" id="railReportDropdown">
        <a class="rail-item {{ request()->routeIs('reports.distance_report_*') ? 'active' : '' }}" href="javascript:;" title="Reports">
            <i class="fa fa-bar-chart"></i><span class="rail-label">Reports</span><i class="fa fa-angle-right rail-caret"></i>
        </a>
        <ul class="dropdown-menu" role="menu">
            @foreach ($__reports as $__route => $__item)
                @if (Route::has($__route))
                    <li class="{{ Route::currentRouteName() == $__route ? 'active' : '' }}">
                        <a href="{{ route($__route) }}"><i class="fa {{ $__item[0] }}"></i>{{ $__item[1] }}</a>
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
@endif
@if ($__sales)
    <a class="rail-item {{ request()->routeIs('staff.live.*') ? 'active' : '' }}" href="{{ route('staff.live.index') }}" title="Live Status"><i class="fa fa-crosshairs"></i><span class="rail-label">Live Status</span></a>
    <a class="rail-item {{ request()->routeIs('staff.history.locations') ? 'active' : '' }}" href="{{ route('staff.history.locations') }}" title="Location History"><i class="fa fa-map-marker"></i><span class="rail-label">Location History</span></a>
    <a class="rail-item {{ request()->routeIs('staff.history.events') ? 'active' : '' }}" href="{{ route('staff.history.events') }}" title="Event History"><i class="fa fa-history"></i><span class="rail-label">Event History</span></a>
@endif
<a class="rail-item {{ request()->routeIs('staff.pay.*') ? 'active' : '' }}" href="{{ route('staff.pay.create') }}" title="Take Payment (DGePay)"><i class="fa fa-money"></i><span class="rail-label">Take Payment</span></a>
