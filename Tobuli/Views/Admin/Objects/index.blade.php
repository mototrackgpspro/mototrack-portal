@extends('Admin.Layouts.default')

@section('styles')
<style>
    .panel-form .form-group { margin-bottom: 0; display: inline-block; vertical-align: top; }
    .panel-form .form-group label { display: block; font-size: 10.5px; font-weight: 600; color: var(--text-mute); margin-bottom: 3px; text-transform: uppercase; letter-spacing: 0.3px; }
    .panel-form .form-group.search { width: 180px; }
    .panel-form select.form-control { height: 30px; font-size: 12.5px; min-width: 130px; }
    .panel-form input[type="date"].form-control { height: 30px; font-size: 12.5px; min-width: 140px; }
    .panel-form input[type="text"].form-control { height: 30px; font-size: 12.5px; min-width: 130px; }
    .mt-usersel { position: relative; }
    .mt-usersel #mt-user-q { min-width: 190px; }
    .mt-user-list { position: absolute; z-index: 1050; top: 100%; left: 0; min-width: 260px; max-height: 280px; overflow-y: auto; background: #fff; border: 1px solid #d9dde3; border-radius: 4px; box-shadow: 0 6px 18px rgba(0,0,0,.12); }
    .mt-user-item { padding: 6px 10px; font-size: 12.5px; cursor: pointer; white-space: nowrap; text-transform: none; font-weight: 400; color: #1f2937; }
    .mt-user-item:hover, .mt-user-item.on { background: #fdecee; }
</style>
@stop

@section('content')
    @if (Session::has('messages'))
        <div class="alert alert-success">
            <ul>
                @foreach (Session::get('messages') as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="panel panel-default" id="table_{{ $section }}">

        <input type="hidden" name="sorting[sort_by]" value="{{ $items->sorting['sort_by'] }}" data-filter>
        <input type="hidden" name="sorting[sort]" value="{{ $items->sorting['sort'] }}" data-filter>

        <div class="panel-heading">
            <ul class="nav nav-tabs nav-icons pull-right">
                @if( Auth::User()->perm('devices', 'edit') )
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="devices_create" data-url="{{ route("devices.create") }}">
                        <i class="icon device-add" title="{{ trans('admin.add_new_device') }}"></i>
                    </a>
                </li>
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="{{ $section }}_import" data-url="{{ route("admin.objects.import") }}">
                        <i class="icon device-import" title="{{ trans('front.import_devices') }}"></i>
                    </a>
                </li>
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-modal="{{ $section }}_export_modal" data-url="{{ route("admin.objects.export_modal") }}">
                        <i class="fa fa-download" title="{{ trans('admin.export_devices') }}"></i>
                    </a>
                </li>
                @if (Auth::User()->isAdmin())
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-multi="bulk_payment">
                        <i class="fa fa-credit-card" title="{{ trans('admin.bulk_payment') }}"></i>
                    </a>
                </li>
                @endif
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-multi="set_active">
                        <i class="fa fa-check-circle" title="Activate selected devices"></i>
                    </a>
                </li>
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-multi="set_inactive">
                        <i class="fa fa-ban" title="Inactivate selected devices"></i>
                    </a>
                </li>
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-act-filtered="1">
                        <i class="fa fa-bolt" title="Activate ALL devices in the current list (all pages, current filters)"></i>
                    </a>
                </li>
                @endif
                @if(config('addon.devices_bulk_delete') && Auth::User()->isAdmin())
                    <li role="presentation" class="">
                        <a href="javascript:" type="button" data-modal="{{ $section }}_bulk_delete"
                           data-url="{{ route('admin.objects.bulk_delete') }}">
                            <i class="fa fa-trash" title="Bulk delete"></i>
                        </a>
                    </li>
                @endif
            </ul>

            <div class="panel-title"><i class="icon device"></i> {{ trans('admin.'.$section) }}</div>

            <div class="panel-form">
                <div class="search">
                    <label>{{ trans('Search') }}</label>
                    {!! Form::text('search_phrase', request('search_phrase'), ['class' => 'form-control', 'placeholder' => trans('admin.search_it'), 'data-filter' => 'true']) !!}
                </div>
                <div class="form-group">
                    <label>{{ trans('Status') }}</label>
                    <select name="filter_live" class="form-control" data-filter="true">
                        <option value="">{{ trans('admin.all_statuses') }}</option>
                        <option value="online" {{ request('filter_live') == 'online' ? 'selected' : '' }}>Online</option>
                        <option value="offline" {{ request('filter_live') == 'offline' ? 'selected' : '' }}>Offline</option>
                        <option value="expired" {{ request('filter_live') == 'expired' ? 'selected' : '' }}>Expired</option>
                        <option value="inactive" {{ request('filter_live') == 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                @if (Auth::user()->can('view', new \Tobuli\Entities\Device(), 'expiration_date'))
                <div class="form-group">
                    <label>{{ trans('admin.plan_status') }}</label>
                    <select name="filter_status" class="form-control" data-filter="true">
                        <option value="">{{ trans('admin.all_statuses') }}</option>
                        <option value="active" {{ request('filter_status') == 'active' ? 'selected' : '' }}>{{ trans('admin.active') }}</option>
                        <option value="expired" {{ request('filter_status') == 'expired' ? 'selected' : '' }}>{{ trans('admin.expired') }}</option>
                        <option value="expiring" {{ request('filter_status') == 'expiring' ? 'selected' : '' }}>{{ trans('admin.expiring_soon') }}</option>
                        <option value="unlimited" {{ request('filter_status') == 'unlimited' ? 'selected' : '' }}>{{ trans('front.unlimited') }}</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>{{ trans('validation.attributes.expiration_date') }} {{ trans('front.from') }}</label>
                    <input type="date" name="filter_expiry_from" value="{{ request('filter_expiry_from') }}" class="form-control" data-filter="true">
                </div>
                <div class="form-group">
                    <label>{{ trans('validation.attributes.expiration_date') }} {{ trans('front.to') }}</label>
                    <input type="date" name="filter_expiry_to" value="{{ request('filter_expiry_to') }}" class="form-control" data-filter="true">
                </div>
                @endif
                <div class="form-group mt-usersel">
                    <label>{{ trans('validation.attributes.user') }}</label>
                    @php
                        $selUser = collect($userOptions)->firstWhere('id', (int) request('filter_user'));
                    @endphp
                    <input type="hidden" name="filter_user" value="{{ request('filter_user') }}" data-filter="true">
                    <input type="text" id="mt-user-q" class="form-control" placeholder="All users - type to search" autocomplete="off" value="{{ $selUser['label'] ?? '' }}">
                    <div class="mt-user-list" style="display:none">
                        <div class="mt-user-item" data-id="">All users</div>
                        @foreach ($userOptions as $u)
                            <div class="mt-user-item" data-id="{{ $u['id'] }}">{{ $u['label'] }}</div>
                        @endforeach
                    </div>
                </div>
                <div class="form-group">
                    <label>{{ trans('validation.attributes.plate_number') }}</label>
                    <input type="text" name="filter_plate" value="{{ request('filter_plate') }}" class="form-control" data-filter="true">
                </div>
            </div>
        </div>

        <div class="panel-body" data-table>
            @include('Admin.'.ucfirst($section).'.table')
        </div>
    </div>

    <div class="modal fade" id="mt-activate-modal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-sm" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Activate devices</h4>
                </div>
                <div class="modal-body">
                    <p id="mt-activate-info"></p>
                    <label for="mt-activate-date">Next expiry date</label>
                    <input type="date" id="mt-activate-date" class="form-control">
                    <div id="mt-activate-err" class="text-danger" style="margin-top:6px;display:none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="mt-activate-go">Activate</button>
                </div>
            </div>
        </div>
    </div>
@stop

@section('javascript')
<script>
    // Bulk payment: open the "Pay for Devices" page with the ticked vehicles selected.
    // Runs in the capture phase so it takes over from the generic table handler; with no
    // vehicle ticked the click is left alone and the existing "select a device" message shows.
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest ? e.target.closest('[data-multi="bulk_payment"]') : null;
        if (!trigger) return;

        var table = document.getElementById('table_{{ $section }}');
        if (!table) return;

        var ids = Array.prototype.slice
            .call(table.querySelectorAll('input[type="checkbox"]:checked'))
            .map(function (cb) { return cb.value; })
            .filter(function (v) { return /^\d+$/.test(v); });

        if (!ids.length) return;

        e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) e.stopImmediatePropagation();

        window.location.href = '{{ route('payments.devices') }}?' + ids.map(function (id) {
            return 'device_id%5B%5D=' + encodeURIComponent(id);
        }).join('&');
    }, true);

    // Searchable user filter
    (function () {
        var $q = $('#mt-user-q'), $list = $('.mt-user-list'), $hid = $('input[name="filter_user"]');
        function filter() {
            var t = $.trim($q.val()).toLowerCase();
            $list.find('.mt-user-item').each(function () {
                var show = !t || !$(this).attr('data-id') || $(this).text().toLowerCase().indexOf(t) !== -1;
                $(this).toggle(show);
            });
        }
        $q.on('focus click', function () { this.select(); $list.find('.mt-user-item').show(); $list.show(); });
        $q.on('input', function () { $list.show(); filter(); });
        $list.on('click', '.mt-user-item', function () {
            var id = $(this).attr('data-id') || '';
            $q.val(id ? $(this).text() : '');
            $list.hide();
            if ($hid.val() !== id) { $hid.val(id).trigger('change'); }
        });
        $(document).on('click', function (e) {
            if (!$(e.target).closest('.mt-usersel').length) {
                $list.hide();
                if (!$hid.val()) { $q.val(''); }
            }
        });
    })();

    // Activate (selected rows, or every device in the current list) with a new expiry date.
    var mtActivate = {all: false, ids: []};

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest ? e.target.closest('[data-multi="set_active"], [data-act-filtered]') : null;
        if (!trigger) return;

        var table = document.getElementById('table_{{ $section }}');
        var all = trigger.hasAttribute('data-act-filtered');
        var ids = [];

        if (all) {
            var total = parseInt($('#table_{{ $section }} .table_error').attr('data-total') || '0', 10);
            if (!total) { e.preventDefault(); e.stopPropagation(); alert('No devices in the list.'); return; }
            $('#mt-activate-info').text('Activate ALL ' + total + ' devices in the current list (every page, current filters).');
        } else {
            ids = Array.prototype.slice
                .call(table.querySelectorAll('tbody input[type="checkbox"]:checked'))
                .map(function (cb) { return cb.value; })
                .filter(function (v) { return /^\d+$/.test(v); });
            if (!ids.length) return;   // nothing ticked: let the standard "select a device" message show
            $('#mt-activate-info').text('Activate ' + ids.length + ' selected device(s).');
        }

        e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) e.stopImmediatePropagation();

        mtActivate = {all: all, ids: ids};
        $('#mt-activate-err').hide();
        $('#mt-activate-date').val('');
        $('#mt-activate-modal').modal('show');
    }, true);

    $('#mt-activate-go').on('click', function () {
        var date = $('#mt-activate-date').val();
        if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) { $('#mt-activate-err').text('Choose the next expiry date.').show(); return; }

        var data = {_token: '{{ csrf_token() }}', expiration_date: date};
        if (mtActivate.all) {
            data.all_filtered = 1;
            $('#table_{{ $section }}').find('[data-filter]').each(function () {
                if (this.name && this.name.indexOf('sorting') !== 0 && this.value !== '') data[this.name] = this.value;
            });
        } else {
            data.id = mtActivate.ids;
        }

        var $b = $(this).prop('disabled', true);
        $.ajax({
            url: '{{ route("admin.objects.set_active", 1) }}',
            method: 'POST',
            data: data,
            success: function () { $('#mt-activate-modal').modal('hide'); tables.get('table_{{ $section }}'); },
            error: function () { $('#mt-activate-err').text('Activation failed. Please try again.').show(); },
            complete: function () { $b.prop('disabled', false); }
        });
    });

    tables.set_config('table_{{ $section }}', {
        url: '{{ route("admin.{$section}.index") }}',
        do_destroy: {
            url: '{{ route("admin.objects.do_destroy") }}',
            modal: '{{$section}}_delete',
            method: 'GET'
        },
        assign: {
            url: '{{ route("admin.objects.assignForm") }}',
            modal: '{{$section}}_assign',
            method: 'GET'
        },
        set_active: {
            url: '{{ route("admin.objects.set_active", 1) }}',
            method: 'POST'
        },
        set_inactive: {
            url: '{{ route("admin.objects.set_active", 0) }}',
            method: 'POST'
        },
        bulk_payment: {
            url: '{{ route("admin.objects.bulk_payment.modal") }}',
            modal: '{{$section}}_bulk_payment',
            method: 'GET'
        }
    });

    function {{ $section }}_bulk_payment_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function {{ $section }}_assign_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function {{ $section }}_edit_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function {{ $section }}_create_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function {{ $section }}_import_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    function {{ $section }}_delete_modal_callback() {
        tables.get('table_{{ $section }}');
    }

    $(document).on('bulk_delete_object', function (e, res) {
        $('#objects_bulk_delete .alert-success').css('display', 'block').html(res.content);
    });

</script>
@stop
