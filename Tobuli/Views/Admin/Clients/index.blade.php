@extends('Admin.Layouts.default')

@section('styles')
<style>
    /* ---------- Users page: modern card + table ---------- */
    #table_{{ $section }}{
        --u-red:var(--mt-red, #e11d2e); --u-red-dark:var(--mt-red-dark, #b8141f); --u-red-soft:var(--mt-red-soft, #fdecee);
        --u-red-soft2:var(--mt-red-soft2, #fff5f6); --u-ink:#1f2937; --u-muted:#6b7280; --u-line:#eef0f4;
        border:1px solid #e8ebf0; border-radius:14px; overflow:hidden; background:#fff;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 12px 30px -18px rgba(15,23,42,.22);
    }
    #table_{{ $section }} > .panel-heading{ background:#fff; border-bottom:1px solid var(--u-line); padding:16px 20px; display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
    #table_{{ $section }} > .panel-heading .panel-title{ order:1; margin-right:auto; display:flex; align-items:center; gap:10px; font-size:18px; font-weight:800; color:var(--u-ink); }
    #table_{{ $section }} > .panel-heading .panel-title .icon{ width:36px; height:36px; border-radius:10px; background:var(--u-red-soft); display:inline-flex; align-items:center; justify-content:center; }
    #table_{{ $section }} > .panel-heading .panel-form{ order:2; display:flex; gap:10px; margin:0; float:none; }
    #table_{{ $section }} > .panel-heading .panel-form .form-group{ margin:0; width:220px; }
    #table_{{ $section }} > .panel-heading .panel-form .form-control{ height:38px; border-radius:10px; border:1px solid #e3e7ee; background-color:#f8fafc; font-size:13px; box-shadow:none; }
    #table_{{ $section }} > .panel-heading .panel-form .form-control:focus{ border-color:var(--u-red); background-color:#fff; box-shadow:0 0 0 3px rgba(225,29,46,.12); }
    #table_{{ $section }} > .panel-heading .nav-icons{ order:3; float:none !important; display:flex; gap:8px; border:0; margin:0; }
    #table_{{ $section }} > .panel-heading .nav-icons > li{ float:none; margin:0; }
    #table_{{ $section }} > .panel-heading .nav-icons > li > a{ width:38px; height:38px; padding:0; margin:0; border-radius:10px; border:1px solid #e3e7ee !important; background:#fff;
        display:flex; align-items:center; justify-content:center; transition:all .15s ease; }
    #table_{{ $section }} > .panel-heading .nav-icons > li > a:hover{ background:var(--u-red-soft); border-color:var(--u-red) !important; transform:translateY(-1px); }

    #table_{{ $section }} > .panel-body{ padding:0; }
    #table_{{ $section }} .table-responsive{ border:0; margin:0; }
    #table_{{ $section }} table.table-list{ margin:0; border-collapse:separate; border-spacing:0; }
    #table_{{ $section }} table.table-list > thead > tr > th{ background:var(--u-red-soft2); color:#475569; font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:.04em;
        padding:12px 14px; border-bottom:1px solid #f6d5d9 !important; border-top:0; white-space:nowrap; vertical-align:middle; }
    #table_{{ $section }} table.table-list > thead > tr > th a{ color:#475569; }
    #table_{{ $section }} table.table-list > tbody > tr > td{ padding:12px 14px; border-top:0; border-bottom:1px solid var(--u-line); vertical-align:middle; color:var(--u-ink); font-size:13.5px; }
    #table_{{ $section }} table.table-list > tbody > tr:not(.row-table-inner){ transition:background .15s ease; }
    #table_{{ $section }} table.table-list > tbody > tr:not(.row-table-inner):hover > td{ background:#fafbfd; }
    #table_{{ $section }} table.table-list > tbody > tr.row-table-inner > td{ padding:0; border-bottom:0; background:#f8fafc; }
    #table_{{ $section }} table.table-list > tbody > tr.row-table-inner > td.in{ padding:10px 14px; border-bottom:1px solid var(--u-line); }

    #table_{{ $section }} .u-user{ display:flex; align-items:center; gap:10px; min-width:200px; }
    #table_{{ $section }} .u-avatar{ width:34px; height:34px; border-radius:50%; flex-shrink:0; display:inline-flex; align-items:center; justify-content:center;
        font-weight:800; font-size:14px; color:#fff; background:linear-gradient(135deg, #f43f5e, var(--u-red)); box-shadow:0 4px 10px -4px rgba(225,29,46,.55); text-transform:uppercase; }
    #table_{{ $section }} .u-avatar.admin{ background:linear-gradient(135deg, #6366f1, #4338ca); box-shadow:0 4px 10px -4px rgba(67,56,202,.55); }
    #table_{{ $section }} .u-email{ font-weight:600; color:var(--u-ink); word-break:break-all; }
    #table_{{ $section }} .u-sub{ display:block; font-size:11.5px; color:var(--u-muted); font-weight:500; }

    #table_{{ $section }} .u-pill{ display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:700; white-space:nowrap; }
    #table_{{ $section }} .u-pill:before{ content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }
    #table_{{ $section }} .u-pill.on{ background:#dcfce7; color:#15803d; }
    #table_{{ $section }} .u-pill.off{ background:#fee2e2; color:#dc2626; }
    #table_{{ $section }} .u-group{ display:inline-block; padding:3px 10px; border-radius:7px; font-size:12px; font-weight:700; background:#f1f5f9; color:#334155; }
    #table_{{ $section }} .u-group.g1{ background:#e0e7ff; color:#4338ca; }
    #table_{{ $section }} .u-group.g3{ background:#fef3c7; color:#b45309; }
    #table_{{ $section }} .u-count{ display:inline-flex; min-width:30px; height:26px; padding:0 8px; border-radius:8px; align-items:center; justify-content:center; font-weight:800; background:#f1f5f9; color:var(--u-ink); }
    #table_{{ $section }} .u-count.zero{ color:#94a3b8; font-weight:600; }
    #table_{{ $section }} .u-limit{ min-width:120px; }
    #table_{{ $section }} .u-limit small{ display:block; font-size:12px; font-weight:700; color:var(--u-ink); margin-bottom:4px; }
    #table_{{ $section }} .u-limit small em{ font-style:normal; color:var(--u-muted); font-weight:500; }
    #table_{{ $section }} .u-bar{ height:6px; border-radius:99px; background:#eef0f4; overflow:hidden; }
    #table_{{ $section }} .u-bar i{ display:block; height:100%; border-radius:99px; background:#16a34a; }
    #table_{{ $section }} .u-bar i.warn{ background:#f59e0b; }
    #table_{{ $section }} .u-bar i.full{ background:var(--u-red); }
    #table_{{ $section }} .u-date{ white-space:nowrap; font-size:13px; }
    #table_{{ $section }} .u-date i{ margin-right:5px; opacity:.6; }
    #table_{{ $section }} .u-date.ok{ color:#15803d; }
    #table_{{ $section }} .u-date.soon{ color:#b45309; font-weight:700; }
    #table_{{ $section }} .u-date.exp{ color:#dc2626; font-weight:700; }
    #table_{{ $section }} .u-date.inf{ color:#6366f1; font-weight:600; }
    #table_{{ $section }} .u-date.never{ color:#94a3b8; }

    #table_{{ $section }} td.actions{ white-space:nowrap; text-align:right; }
    #table_{{ $section }} td.actions .btn.icon{ width:32px; height:32px; border-radius:9px; border:1px solid #e3e7ee; background-color:#fff; background-position:center; margin-left:4px;
        transition:all .15s ease; }
    #table_{{ $section }} td.actions .btn.icon:hover{ background-color:var(--u-red-soft); border-color:var(--u-red); }
    #table_{{ $section }} td.actions .dropdown-menu{ border-radius:10px; padding:6px; border:1px solid #e8ebf0; box-shadow:0 14px 30px -12px rgba(15,23,42,.3); }
    #table_{{ $section }} td.actions .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #table_{{ $section }} td.actions .dropdown-menu > li > a:hover{ background:var(--u-red-soft2); color:var(--u-red); }
    #table_{{ $section }} td.no-data{ text-align:center; padding:40px 10px !important; color:var(--u-muted); }

    #table_{{ $section }} .nav-pagination{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:12px 16px; border-top:1px solid var(--u-line); background:#fff; }
    #table_{{ $section }} .nav-pagination .pull-left{ float:none !important; }
    #table_{{ $section }} .pagination{ margin:0; }
    #table_{{ $section }} .pagination > li > a, #table_{{ $section }} .pagination > li > span{ border-radius:8px; margin-left:4px; border-color:#e3e7ee; color:var(--u-ink); }
    #table_{{ $section }} .pagination > .active > a, #table_{{ $section }} .pagination > .active > span{ background:var(--u-red); border-color:var(--u-red); color:#fff; }
    #table_{{ $section }} select.form-control{ border-radius:8px; }

    @media (max-width:991px){
        #table_{{ $section }} > .panel-heading .panel-form{ width:100%; order:4; }
        #table_{{ $section }} > .panel-heading .panel-form .form-group{ flex:1; width:auto; }
    }
</style>
@stop

@section('content')

    <div class="panel panel-default" id="table_{{ $section }}">

        <input type="hidden" name="sorting[sort_by]" value="{{ $items->sorting['sort_by'] }}" data-filter>
        <input type="hidden" name="sorting[sort]" value="{{ $items->sorting['sort'] }}" data-filter>

        <div class="panel-heading">
            <ul class="nav nav-tabs nav-icons pull-right">
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="{{ $section }}_create" data-url="{{ route("admin.{$section}.create") }}">
                        <i class="icon user-add" title="{{ trans('admin.add_new_user') }}"></i>
                    </a>
                </li>
                @if (Auth::User()->isAdmin())
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="{{ $section }}_create_staff" data-url="{{ route('admin.clients.create_staff') }}">
                        <i class="fa fa-user-secret" title="Add staff"></i>
                    </a>
                </li>
                <li role="presentation" class="">
                    <a href="{{ route('admin.staff.index') }}" title="Staff list">
                        <i class="fa fa-id-badge"></i>
                    </a>
                </li>
                @endif
                @if( Auth::User()->perm('devices', 'edit') )
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="devices_create" data-url="{{ route("devices.create") }}">
                        <i class="icon device-add" title="{{ trans('admin.add_new_device') }}"></i>
                    </a>
                </li>
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="devices_import" data-url="{{ route("admin.objects.import") }}">
                        <i class="icon device-import" title="{{ trans('front.import_devices') }}"></i>
                    </a>
                </li>
                @endif
                @if( Auth::User()->perm('geofences', 'view') )
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="geofences_import" data-url="{{ route("admin.clients.import_geofences") }}">
                        <i class="icon geofence-import" title="{{ trans('front.import_geofences') }}"></i>
                    </a>
                </li>
                @endif
                @if( Auth::User()->perm('poi', 'view') )
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="poi_import" data-url="{{ route("admin.clients.import_poi") }}">
                        <i class="icon poi-import" title="{{ trans('front.import_map_icon') }}"></i>
                    </a>
                </li>
                @endif
            </ul>

            <div class="panel-title"><i class="icon user"></i> {!! trans('admin.users') !!}</div>

            <div class="panel-form">
                <div class="form-group search">
                    {!! Form::text('search_phrase', null, ['class' => 'form-control', 'placeholder' => trans('admin.search_it'), 'data-filter' => 'true']) !!}
                </div>
                <div class="form-group search">
                    {!! Form::text('search_device', null, ['class' => 'form-control', 'placeholder' => trans('admin.search_device_imei'), 'data-filter' => 'true']) !!}
                </div>
                {{-- MotoTrack: show deleted users --}}
                <div class="form-group" style="width:170px;">
                    {!! Form::select('deleted', ['' => 'Current users', 'only' => 'Deleted users', 'with' => 'All users'], null, ['class' => 'form-control', 'data-filter' => 'true', 'id' => 'users-deleted-filter']) !!}
                </div>
            </div>
        </div>

        <div class="panel-body" data-table>
            @include('Admin.'.ucfirst($section).'.table')
        </div>
    </div>
@stop

@section('javascript')
<script>
    // MotoTrack: deleted users filter + restore
    $(document).on('change', '#users-deleted-filter', function () {
        tables.get('table_{{ $section }}');
    });
    $(document).on('click', '.js-user-restore', function (e) {
        e.preventDefault();
        if (!confirm('Restore this user? The account will be active again.')) return;
        $.ajax({
            url: $(this).data('url'),
            type: 'POST',
            data: { _token: '{{ csrf_token() }}' },
            success: function () { tables.get('table_{{ $section }}'); },
            error: function (xhr) {
                alert((xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not restore the user.');
            }
        });
    });

    $(document).ready(function() {
        $(document).on('change', 'select[name="group_id"]', showHideClientFields);

        $(document).on('change', 'input[name="enable_devices_limit"]', function() {
            if ($(this).prop('checked'))
                $('input[name="devices_limit"]').removeAttr('disabled');
            else
                $('input[name="devices_limit"]').attr('disabled', 'disabled');
        });

        $(document).on('change', 'input[name="enable_expiration_date"]', function() {
            if ($(this).prop('checked'))
                $('input[name="expiration_date"]').removeAttr('disabled');
            else
                $('input[name="expiration_date"]').attr('disabled', 'disabled');
        });

        $(document).on('change', 'input[name="password_generate"]', function() {
            var
                $this = $(this),
                _checked = $this.is(':checked'),
                $siblings = $('input[name="password_generate"]').not(this);

            if (_checked) {
                $siblings.prop('checked', false);
                $siblings.removeAttr('checked');
                $siblings.trigger('change');

                $this.prop('checked', true);
                $this.attr('checked', 'checked');
            }
        });

        $(document).on('change', 'select[name="billing_plan_id"], select[name="group_id"]', function () {
            var el = $(this);
            var url = el.data('url');
            var parent = el.closest('.modal-dialog');
            var table = parent.find('.user_permissions_ajax');
            var user_id = parent.find('input[name="id"]').val();

            var data = {
                id: el.val(),
                user_id: user_id
            };

            if (el.attr('name') === 'group_id') {
                var billing_plan_select = $('select[name="billing_plan_id"]');

                if (billing_plan_select.length > 0 && billing_plan_select.val() != 0)
                    return;

                data = {
                    group_id: el.val(),
                    user_id: user_id
                };
            }


            $.ajax({
                type: 'GET',
                dataType: "html",
                url: url,
                data: data,
                beforeSend: function() {
                    loader.add( table );
                },
                success: function(res){
                    table.html(res);
                },
                complete: function() {
                    loader.remove( table );
                },
            });
        });
    });

    function showHideClientFields() {
        var group_id = $('select[name="group_id"]').val();
        if (group_id == 2) {
            $('.field_manager_id').show();
        }
        else {
            $('.field_manager_id').hide();
        }
    }

    tables.set_config('table_{{ $section }}', {
        url:'{{ route("admin.{$section}.index") }}',
        do_destroy: {
            url: '{{ route("admin.{$section}.do_destroy") }}',
            modal: '{{$section}}_delete',
            method: 'GET'
        },
        set_active: {
            url: '{{ route("admin.{$section}.set_active", 1) }}',
            method: 'POST'
        },
        set_inactive: {
            url: '{{ route("admin.{$section}.set_active", 0) }}',
            method: 'POST'
        }
    });

    function {{ $section }}_edit_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function {{ $section }}_create_staff_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function {{ $section }}_create_modal_callback() {
        tables.get('table_{{ $section }}');
    }


    function {{ $section }}_delete_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function devices_import_modal_callback() {
        tables.get('table_{{ $section }}');
    }
</script>
@stop