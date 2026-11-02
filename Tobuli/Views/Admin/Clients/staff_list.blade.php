@extends('Admin.Layouts.default')

@section('styles')
<style>
    /* ---------- Users page: modern card + table ---------- */
    #table_staff{
        --u-red:var(--mt-red, #e11d2e); --u-red-dark:var(--mt-red-dark, #b8141f); --u-red-soft:var(--mt-red-soft, #fdecee);
        --u-red-soft2:var(--mt-red-soft2, #fff5f6); --u-ink:#1f2937; --u-muted:#6b7280; --u-line:#eef0f4;
        border:1px solid #e8ebf0; border-radius:14px; overflow:hidden; background:#fff;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 12px 30px -18px rgba(15,23,42,.22);
    }
    #table_staff > .panel-heading{ background:#fff; border-bottom:1px solid var(--u-line); padding:16px 20px; display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
    #table_staff > .panel-heading .panel-title{ order:1; margin-right:auto; display:flex; align-items:center; gap:10px; font-size:18px; font-weight:800; color:var(--u-ink); }
    #table_staff > .panel-heading .panel-title .icon{ width:36px; height:36px; border-radius:10px; background:var(--u-red-soft); display:inline-flex; align-items:center; justify-content:center; }
    #table_staff > .panel-heading .panel-form{ order:2; display:flex; gap:10px; margin:0; float:none; }
    #table_staff > .panel-heading .panel-form .form-group{ margin:0; width:220px; }
    #table_staff > .panel-heading .panel-form .form-control{ height:38px; border-radius:10px; border:1px solid #e3e7ee; background-color:#f8fafc; font-size:13px; box-shadow:none; }
    #table_staff > .panel-heading .panel-form .form-control:focus{ border-color:var(--u-red); background-color:#fff; box-shadow:0 0 0 3px rgba(225,29,46,.12); }
    #table_staff > .panel-heading .nav-icons{ order:3; float:none !important; display:flex; gap:8px; border:0; margin:0; }
    #table_staff > .panel-heading .nav-icons > li{ float:none; margin:0; }
    #table_staff > .panel-heading .nav-icons > li > a{ width:38px; height:38px; padding:0; margin:0; border-radius:10px; border:1px solid #e3e7ee !important; background:#fff;
        display:flex; align-items:center; justify-content:center; transition:all .15s ease; }
    #table_staff > .panel-heading .nav-icons > li > a:hover{ background:var(--u-red-soft); border-color:var(--u-red) !important; transform:translateY(-1px); }

    #table_staff > .panel-body{ padding:0; }
    #table_staff .table-responsive{ border:0; margin:0; }
    #table_staff table.table-list{ margin:0; border-collapse:separate; border-spacing:0; }
    #table_staff table.table-list > thead > tr > th{ background:var(--u-red-soft2); color:#475569; font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:.04em;
        padding:12px 14px; border-bottom:1px solid #f6d5d9 !important; border-top:0; white-space:nowrap; vertical-align:middle; }
    #table_staff table.table-list > thead > tr > th a{ color:#475569; }
    #table_staff table.table-list > tbody > tr > td{ padding:12px 14px; border-top:0; border-bottom:1px solid var(--u-line); vertical-align:middle; color:var(--u-ink); font-size:13.5px; }
    #table_staff table.table-list > tbody > tr:not(.row-table-inner){ transition:background .15s ease; }
    #table_staff table.table-list > tbody > tr:not(.row-table-inner):hover > td{ background:#fafbfd; }
    #table_staff table.table-list > tbody > tr.row-table-inner > td{ padding:0; border-bottom:0; background:#f8fafc; }
    #table_staff table.table-list > tbody > tr.row-table-inner > td.in{ padding:10px 14px; border-bottom:1px solid var(--u-line); }

    #table_staff .u-user{ display:flex; align-items:center; gap:10px; min-width:200px; }
    #table_staff .u-avatar{ width:34px; height:34px; border-radius:50%; flex-shrink:0; display:inline-flex; align-items:center; justify-content:center;
        font-weight:800; font-size:14px; color:#fff; background:linear-gradient(135deg, #f43f5e, var(--u-red)); box-shadow:0 4px 10px -4px rgba(225,29,46,.55); text-transform:uppercase; }
    #table_staff .u-avatar.admin{ background:linear-gradient(135deg, #6366f1, #4338ca); box-shadow:0 4px 10px -4px rgba(67,56,202,.55); }
    #table_staff .u-email{ font-weight:600; color:var(--u-ink); word-break:break-all; }
    #table_staff .u-sub{ display:block; font-size:11.5px; color:var(--u-muted); font-weight:500; }

    #table_staff .u-pill{ display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:700; white-space:nowrap; }
    #table_staff .u-pill:before{ content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }
    #table_staff .u-pill.on{ background:#dcfce7; color:#15803d; }
    #table_staff .u-pill.off{ background:#fee2e2; color:#dc2626; }
    #table_staff .u-group{ display:inline-block; padding:3px 10px; border-radius:7px; font-size:12px; font-weight:700; background:#f1f5f9; color:#334155; }
    #table_staff .u-group.g1{ background:#e0e7ff; color:#4338ca; }
    #table_staff .u-group.g3{ background:#fef3c7; color:#b45309; }
    #table_staff .u-count{ display:inline-flex; min-width:30px; height:26px; padding:0 8px; border-radius:8px; align-items:center; justify-content:center; font-weight:800; background:#f1f5f9; color:var(--u-ink); }
    #table_staff .u-count.zero{ color:#94a3b8; font-weight:600; }
    #table_staff .u-limit{ min-width:120px; }
    #table_staff .u-limit small{ display:block; font-size:12px; font-weight:700; color:var(--u-ink); margin-bottom:4px; }
    #table_staff .u-limit small em{ font-style:normal; color:var(--u-muted); font-weight:500; }
    #table_staff .u-bar{ height:6px; border-radius:99px; background:#eef0f4; overflow:hidden; }
    #table_staff .u-bar i{ display:block; height:100%; border-radius:99px; background:#16a34a; }
    #table_staff .u-bar i.warn{ background:#f59e0b; }
    #table_staff .u-bar i.full{ background:var(--u-red); }
    #table_staff .u-date{ white-space:nowrap; font-size:13px; }
    #table_staff .u-date i{ margin-right:5px; opacity:.6; }
    #table_staff .u-date.ok{ color:#15803d; }
    #table_staff .u-date.soon{ color:#b45309; font-weight:700; }
    #table_staff .u-date.exp{ color:#dc2626; font-weight:700; }
    #table_staff .u-date.inf{ color:#6366f1; font-weight:600; }
    #table_staff .u-date.never{ color:#94a3b8; }

    #table_staff td.actions{ white-space:nowrap; text-align:right; }
    #table_staff td.actions .btn.icon{ width:32px; height:32px; border-radius:9px; border:1px solid #e3e7ee; background-color:#fff; background-position:center; margin-left:4px;
        transition:all .15s ease; }
    #table_staff td.actions .btn.icon:hover{ background-color:var(--u-red-soft); border-color:var(--u-red); }
    #table_staff td.actions .dropdown-menu{ border-radius:10px; padding:6px; border:1px solid #e8ebf0; box-shadow:0 14px 30px -12px rgba(15,23,42,.3); }
    #table_staff td.actions .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #table_staff td.actions .dropdown-menu > li > a:hover{ background:var(--u-red-soft2); color:var(--u-red); }
    #table_staff td.no-data{ text-align:center; padding:40px 10px !important; color:var(--u-muted); }

    #table_staff .nav-pagination{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:12px 16px; border-top:1px solid var(--u-line); background:#fff; }
    #table_staff .nav-pagination .pull-left{ float:none !important; }
    #table_staff .pagination{ margin:0; }
    #table_staff .pagination > li > a, #table_staff .pagination > li > span{ border-radius:8px; margin-left:4px; border-color:#e3e7ee; color:var(--u-ink); }
    #table_staff .pagination > .active > a, #table_staff .pagination > .active > span{ background:var(--u-red); border-color:var(--u-red); color:#fff; }
    #table_staff select.form-control{ border-radius:8px; }

    @media (max-width:991px){
        #table_staff > .panel-heading .panel-form{ width:100%; order:4; }
        #table_staff > .panel-heading .panel-form .form-group{ flex:1; width:auto; }
    }

    #table_staff .panel-form form{ display:flex; gap:10px; margin:0; }
    #table_staff .panel-form select.form-control{ height:38px; }
</style>
@stop

@section('content')
<div class="panel panel-default" id="table_staff">

    <div class="panel-heading">
        <ul class="nav nav-tabs nav-icons pull-right">
            <li role="presentation" class="">
                <a href="javascript:" type="button" data-modal="clients_create_staff" data-url="{{ route('admin.clients.create_staff') }}">
                    <i class="fa fa-user-secret" title="Add staff"></i>
                </a>
            </li>
        </ul>

        <div class="panel-title"><i class="icon user"></i> Staff</div>

        <div class="panel-form">
            <form method="GET" action="{{ route('admin.staff.index') }}">
                <div class="form-group search">
                    {!! Form::text('q', $q, ['class' => 'form-control', 'placeholder' => 'Name, username, phone or email']) !!}
                </div>
                <div class="form-group search">
                    {!! Form::select('role', $roleFilter, $role ?: '', ['class' => 'form-control', 'onchange' => 'this.form.submit()']) !!}
                </div>
            </form>
        </div>
    </div>

    <div class="panel-body">
        <div class="table-responsive">
            <table class="table table-list">
                <thead>
                <tr>
                    <th>Status</th>
                    <th>Name / Phone</th>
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
                        $__name  = $u->getFullName();
                        $__title = $__name !== '' ? $__name : ($u->phone_number ?: $u->username);
                        $__login = Formatter::time()->human($u->loged_at);
                    @endphp
                    <tr>
                        <td>
                            <span class="u-pill {{ $u->active ? 'on' : 'off' }}">{{ $u->active ? trans('validation.attributes.active') : 'Inactive' }}</span>
                        </td>
                        <td>
                            <div class="u-user">
                                <span class="u-avatar">{{ mb_strtoupper(mb_substr((string) $__title, 0, 1)) }}</span>
                                <span class="u-email">{{ $__title }}
                                    @if ($__name !== '' && !empty($u->phone_number))<span class="u-sub"><i class="fa fa-phone"></i> {{ $u->phone_number }}</span>@endif
                                </span>
                            </div>
                        </td>
                        <td>{{ $u->username }}@if ($u->email)<span class="u-sub">{{ $u->email }}</span>@endif</td>
                        <td><span class="u-group g{{ $u->group_id }}">{!! trans('admin.group_' . $u->group_id) !!}</span></td>
                        <td>{{ optional($u->region)->title ?: '-' }}</td>
                        <td>
                            <span class="u-date {{ $__login === '-' ? 'never' : '' }}"><i class="fa fa-clock-o"></i>{!! $__login === '-' ? 'Never' : $__login !!}</span>
                        </td>
                        <td class="actions">
                            <div class="btn-group dropdown droparrow" data-position="fixed">
                                <i class="btn icon edit" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true"></i>
                                <ul class="dropdown-menu">
                                    <li>
                                        <a href="javascript:" data-modal="clients_edit_staff" data-url="{{ route('admin.clients.edit_staff', $u->id) }}">{!! trans('global.edit') !!}</a>
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td class="no-data" colspan="7">{!! trans('admin.no_data') !!}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="nav-pagination">
            <span style="color:#6b7280;font-size:13px">{{ $items->total() }} staff &middot; list v4</span>
            <div>{!! $items->links() !!}</div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
    function clients_create_staff_modal_callback() { window.location.reload(); }
    function clients_edit_staff_modal_callback() { window.location.reload(); }
</script>
@stop
