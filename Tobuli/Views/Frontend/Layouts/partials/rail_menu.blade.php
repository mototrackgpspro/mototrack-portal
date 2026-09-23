@if (Auth::User()->perm('reports', 'view'))
    <a class="rail-item {{ Route::currentRouteName() === 'dashboard' ? 'active' : '' }}" href="{{ route('dashboard') }}" title="Dashboard"><i class="fa fa-tachometer"></i><span class="rail-label">Dashboard</span></a>
@endif
<a class="rail-item" id="railTogglePanel" href="javascript:void(0)" onclick="app.toggleUsersPanel()" title="Accounts"><i class="fa fa-users"></i><span class="rail-label">Accounts</span></a>
