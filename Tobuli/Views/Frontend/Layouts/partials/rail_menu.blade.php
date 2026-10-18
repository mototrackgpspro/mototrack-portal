{{-- Same menu as the admin panel sidebar (one shared file, so both sidebars always match) --}}
@include('Admin.Layouts.partials.rail_menu')

{{-- Map page only: show / hide the Accounts panel --}}
@if (!empty($user_panel_users))
    <a class="rail-item" id="railTogglePanel" href="javascript:void(0)" onclick="app.toggleUsersPanel()" title="Accounts"><i class="fa fa-users"></i><span class="rail-label">Accounts</span></a>
@endif
