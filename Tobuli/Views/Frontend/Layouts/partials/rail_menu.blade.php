@if (Auth::User()->perm('reports', 'view'))
    <a class="rail-item {{ Route::currentRouteName() === 'dashboard' ? 'active' : '' }}" href="{{ route('dashboard') }}"><i class="fa fa-tachometer"></i>Dashboard</a>
@endif
<a class="rail-item" id="railTogglePanel" href="javascript:void(0)" onclick="app.toggleUsersPanel()"><i class="fa fa-users"></i>Accounts</a>
<a class="rail-item" href="{{ route('logout') }}"><i class="fa fa-sign-out"></i>Logout</a>
