@extends('Admin.Layouts.default')

@section('styles')
<style>
    #staff_list{ border:1px solid #e8ebf0; border-radius:14px; overflow:hidden; background:#fff; box-shadow:0 1px 2px rgba(15,23,42,.04), 0 12px 30px -18px rgba(15,23,42,.22); }
    #staff_list > .panel-heading{ background:#fff; border-bottom:1px solid #eef0f4; padding:16px 20px; display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
    #staff_list .s-title{ margin-right:auto; display:flex; align-items:center; gap:10px; font-size:18px; font-weight:800; color:#1f2937; }
    #staff_list .s-title i{ width:36px; height:36px; border-radius:10px; background:var(--mt-red-soft, #fdecee); display:inline-flex; align-items:center; justify-content:center; color:var(--mt-red, #e11d2e); }
    #staff_list form.s-filter{ display:flex; gap:8px; margin:0; flex-wrap:wrap; }
    #staff_list form.s-filter .form-control{ height:38px; border-radius:10px; border:1px solid #e3e7ee; background-color:#f8fafc; font-size:13px; box-shadow:none; }
    #staff_list .btn-add{ height:38px; border-radius:10px; padding:0 14px; font-weight:700; }
    #staff_list table{ margin:0; }
    #staff_list thead th{ background:var(--mt-red-soft2, #fff5f6); color:#475569; font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; padding:12px 14px; border-bottom:1px solid #f6d5d9 !important; white-space:nowrap; }
    #staff_list tbody td{ padding:12px 14px; border-top:0; border-bottom:1px solid #eef0f4; vertical-align:middle; font-size:13.5px; color:#1f2937; }
    #staff_list tbody tr:hover td{ background:#fafbfd; }
    #staff_list .s-name{ font-weight:700; }
    #staff_list .s-sub{ display:block; font-size:11.5px; color:#6b7280; font-weight:500; }
    #staff_list .s-pill{ display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:700; }
    #staff_list .s-pill:before{ content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }
    #staff_list .s-pill.on{ background:#dcfce7; color:#15803d; }
    #staff_list .s-pill.off{ background:#fee2e2; color:#dc2626; }
    #staff_list .s-role{ display:inline-block; padding:3px 10px; border-radius:7px; font-size:12px; font-weight:700; background:#f1f5f9; color:#334155; }
    #staff_list .s-role.admin{ background:#e0e7ff; color:#4338ca; }
    #staff_list td.s-act{ text-align:right; white-space:nowrap; }
    #staff_list .s-empty{ text-align:center; padding:40px 10px !important; color:#6b7280; }
    #staff_list .s-foot{ padding:12px 16px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; }
    #staff_list .pagination{ margin:0; }
</style>
@stop

@section('content')
<div class="panel panel-default" id="staff_list">
    <div class="panel-heading">
        <div class="s-title"><i class="fa fa-user-secret"></i> Staff</div>

        <form class="s-filter" method="GET" action="{{ route('admin.staff.index') }}">
            {!! Form::text('q', $q, ['class' => 'form-control', 'placeholder' => 'Name, username, phone or email']) !!}
            {!! Form::select('role', $roleFilter, $role ?: '', ['class' => 'form-control', 'onchange' => 'this.form.submit()']) !!}
            <button type="submit" class="btn btn-default" style="height:38px;border-radius:10px"><i class="fa fa-search"></i></button>
        </form>

        <a href="javascript:" class="btn btn-action btn-add" data-modal="clients_create_staff" data-url="{{ route('admin.clients.create_staff') }}">
            <i class="fa fa-plus"></i> Add staff
        </a>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>Status</th>
                <th>Name</th>
                <th>Username</th>
                <th>Role</th>
                <th>Region</th>
                <th>Last login</th>
                <th style="text-align:right">Actions</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($items as $u)
                @php
                    $__name = $u->getFullName();
                    $__editable = array_key_exists((int) $u->group_id, $staffRoles);
                    $__login = Formatter::time()->human($u->loged_at);
                @endphp
                <tr>
                    <td><span class="s-pill {{ $u->active ? 'on' : 'off' }}">{{ $u->active ? 'Active' : 'Inactive' }}</span></td>
                    <td>
                        <span class="s-name">{{ $__name !== '' ? $__name : '-' }}</span>
                        @if ($u->email)<span class="s-sub">{{ $u->email }}</span>@endif
                    </td>
                    <td>{{ $u->username }}@if ($u->phone_number)<span class="s-sub"><i class="fa fa-phone"></i> {{ $u->phone_number }}</span>@endif</td>
                    <td><span class="s-role {{ (int) $u->group_id === 1 ? 'admin' : '' }}">{!! trans('admin.group_' . $u->group_id) !!}</span></td>
                    <td>{{ optional($u->region)->title ?: '-' }}</td>
                    <td>{!! $__login === '-' ? 'Never' : $__login !!}</td>
                    <td class="s-act">
                        @if ($__editable)
                            <a href="javascript:" class="btn btn-default btn-sm" data-modal="clients_edit_staff" data-url="{{ route('admin.clients.edit_staff', $u->id) }}">
                                <i class="fa fa-pencil"></i> {!! trans('global.edit') !!}
                            </a>
                        @else
                            <a href="javascript:" class="btn btn-default btn-sm" data-modal="clients_edit" data-url="{{ route('admin.clients.edit', $u->id) }}">
                                <i class="fa fa-pencil"></i> {!! trans('global.edit') !!}
                            </a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="s-empty">{!! trans('admin.no_data') !!}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="s-foot">
        <span class="text-muted">{{ $items->total() }} staff <small>(admins and customers are not listed) &middot; list v3</small></span>
        {!! $items->links() !!}
    </div>
</div>
@stop

@section('javascript')
<script>
    function clients_create_staff_modal_callback() { window.location.reload(); }
    function clients_edit_staff_modal_callback() { window.location.reload(); }
    function clients_edit_modal_callback() { window.location.reload(); }
</script>
@stop
