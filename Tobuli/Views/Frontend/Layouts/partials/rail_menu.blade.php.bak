@if (Auth::User()->perm('reports', 'view'))
    <a class="rail-item {{ Route::currentRouteName() === 'dashboard' ? 'active' : '' }}" href="{{ route('dashboard') }}" title="Dashboard"><i class="fa fa-tachometer"></i><span class="rail-label">Dashboard</span></a>
@endif
@if (Auth::User()->perm('history', 'view'))
    <a class="rail-item {{ request()->routeIs('playback.*') ? 'active' : '' }}" href="{{ route('playback.index') }}" title="Playback"><i class="fa fa-play-circle"></i><span class="rail-label">Playback</span></a>
@endif
@if (Auth::User()->perm('devices', 'view'))
    <a class="rail-item {{ request()->routeIs('payments.devices*') ? 'active' : '' }}" href="{{ route('payments.devices') }}" title="Pay for Devices"><i class="fa fa-money"></i><span class="rail-label">Pay for Devices</span></a>
@endif
@if (!empty($user_panel_users))
    <a class="rail-item" id="railTogglePanel" href="javascript:void(0)" onclick="app.toggleUsersPanel()" title="Accounts"><i class="fa fa-users"></i><span class="rail-label">Accounts</span></a>
@endif
