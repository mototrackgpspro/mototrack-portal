@extends('Admin.Layouts.default')

@section('styles')
<style>
    .panel-form .form-group { margin-bottom: 0; display: inline-block; vertical-align: top; }
    .panel-form .form-group label { display: block; font-size: 10.5px; font-weight: 600; color: var(--text-mute); margin-bottom: 3px; text-transform: uppercase; letter-spacing: 0.3px; }
    .panel-form .form-group.search { width: 180px; }
    .panel-form select.form-control { height: 30px; font-size: 12.5px; min-width: 130px; }
    .panel-form input[type="date"].form-control { height: 30px; font-size: 12.5px; min-width: 140px; }
    .panel-form input[type="text"].form-control { height: 30px; font-size: 12.5px; min-width: 130px; }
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
                <li role="presentation" class="">
                    <a href="javascript:" type="button" class="" data-multi="bulk_payment">
                        <i class="fa fa-credit-card" title="{{ trans('admin.bulk_payment') }}"></i>
                    </a>
                </li>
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
                <div class="form-group">
                    <label>{{ trans('validation.attributes.user') }}</label>
                    <select name="filter_user" class="form-control" data-filter="true">
                        <option value="">All users</option>
                        @foreach ($userOptions as $u)
                            <option value="{{ $u['id'] }}" {{ request('filter_user') == $u['id'] ? 'selected' : '' }}>{{ $u['label'] }}</option>
                        @endforeach
                    </select>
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

    // Activate every device matching the current filters (all pages), e.g. all vehicles of one user.
    document.addEventListener('click', function (e) {
        var t = e.target.closest ? e.target.closest('[data-act-filtered]') : null;
        if (!t) return;
        e.preventDefault();
        e.stopPropagation();

        var box = document.getElementById('table_{{ $section }}');
        var total = parseInt($('#table_{{ $section }} .table_error').attr('data-total') || '0', 10);
        if (!total) { alert('No devices in the list.'); return; }
        if (!confirm('Activate ALL ' + total + ' devices in the current list (every page, current filters)?')) return;

        var data = {_token: '{{ csrf_token() }}', all_filtered: 1};
        $(box).find('[data-filter]').each(function () {
            if (this.name && this.name.indexOf('sorting') !== 0 && this.value !== '') data[this.name] = this.value;
        });

        $.ajax({
            url: '{{ route("admin.objects.set_active", 1) }}',
            method: 'POST',
            data: data,
            success: function () { tables.get('table_{{ $section }}'); },
            error: function () { alert('Activation failed. Please try again.'); }
        });
    }, true);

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
