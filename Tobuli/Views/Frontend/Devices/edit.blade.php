@extends('Frontend.Layouts.modal')

@section('modal_class', 'modal-lg mt-wizard-modal')

@section('title')
    <span class="mt-title-icon"><i class="icon device"></i></span>
    <span class="mt-title-text">
        {!!trans('global.edit')!!}
        <small>{{ $item->name }}</small>
    </span>
@stop

@section('body')
@php
    // Rotating icons are shown directly. The device's current icon is always included so it stays selected.
    $iconGroups = collect($device_icons_grouped);
    $iconList   = collect($iconGroups->get('rotating', []));
    if ($iconList->isEmpty()) {
        $iconList = collect($iconGroups->get($item->icon->type ?? 'icon', []));
    }
    if ($item->icon_id && ! $iconList->contains('id', $item->icon_id) && $item->icon) {
        $iconList->prepend($item->icon);
    }
@endphp
<style>
    .mt-wizard .mt-required{color:var(--mt)}
    .mt-wizard .mt-icon-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(64px,1fr));gap:8px;margin-bottom:14px}
    .mt-wizard .mt-icon-grid>.checkbox-inline{margin:0!important;padding:0!important;position:relative}
    .mt-wizard .mt-icon-grid>.checkbox-inline>input{position:absolute;opacity:0;pointer-events:none}
    .mt-wizard .mt-icon-grid>.checkbox-inline>label{display:flex!important;align-items:center;justify-content:center;height:64px;margin:0;padding:6px!important;border:1px solid var(--mt-line);border-radius:10px;background:#fff;cursor:pointer;transition:border-color .15s,background .15s,box-shadow .15s}
    .mt-wizard .mt-icon-grid>.checkbox-inline>label::before,.mt-wizard .mt-icon-grid>.checkbox-inline>label::after{display:none!important}
    .mt-wizard .mt-icon-grid>.checkbox-inline>label:hover{border-color:rgba(229,50,62,.45)}
    .mt-wizard .mt-icon-grid>.checkbox-inline>input:checked+label{border-color:var(--mt);background:var(--mt-soft);box-shadow:0 0 0 3px var(--mt-soft)}
    .mt-wizard .mt-icon-grid img{max-width:44px;max-height:44px;width:auto!important;height:auto!important}
    .mt-wizard-modal .modal-body{padding-top:20px}
</style>

<div class="mt-wizard">
    {!!Form::open(['route' => 'devices.update', 'method' => 'PUT'])!!}
    {!!Form::hidden('id', $item->id)!!}
    {{-- Settings not shown here (sensors, advanced, accuracy, tail, fuel...) are not sent, so they keep their current values. --}}

    {{-- Device --}}
    <div class="mt-section">
        <div class="mt-section-head">
            <span class="mt-section-icon"><i class="fa fa-microchip"></i></span>
            <div>
                <div class="mt-section-title">Device</div>
                <div class="mt-section-sub">Fields marked <span class="mt-required">*</span> are required</div>
            </div>
        </div>

        <div class="row">
            <div class="col-sm-6">
                <div class="form-group">
                    {!! Form::label('name', trans('validation.attributes.name') . ' <span class="mt-required">*</span>', [], false) !!}
                    <div class="mt-input-icon">
                        <i class="fa fa-tag"></i>
                        {!!Form::text('name', $item->name, ['class' => 'form-control'])!!}
                    </div>
                </div>
            </div>
            @if(Auth::user()->can('view', $item, 'imei'))
                <div class="col-sm-6">
                    <div class="form-group">
                        <label for="imei">
                            {{ trans('front.device_imei') }} {!! tooltipMarkImei(asset('assets/images/tracker-imei.jpg'), trans('front.tracker_imei_info')) !!}
                            <span class="mt-required">*</span>
                        </label>
                        <div class="mt-input-icon">
                            <i class="fa fa-barcode"></i>
                            {!!Form::text('imei', $item->imei, ['class' => 'form-control', 'placeholder' => '15-digit IMEI (CalAmp: 10-digit ESN)', 'inputmode' => 'numeric', 'autocomplete' => 'off', 'oninput' => "this.value = this.value.replace(/\\D/g, '').slice(0, 15)"] + ( ! Auth::user()->can('edit', $item, 'imei') ? ['disabled' => 'disabled'] : []) )!!}
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="row">
            @if(Auth::user()->can('view', $item, 'sim_number'))
                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('sim_number', trans('validation.attributes.sim_number') . ' <span class="mt-required">*</span>', [], false) !!}
                        <div class="mt-input-icon">
                            <i class="fa fa-mobile"></i>
                            {!!Form::text('sim_number', $item->sim_number, ['class' => 'form-control', 'placeholder' => '01XXXXXXXXX (11 digits)', 'inputmode' => 'numeric', 'autocomplete' => 'off', 'oninput' => "var v = this.value.replace(/\\D/g, ''); if (v.indexOf('880') === 0) { v = '0' + v.slice(3); } this.value = v.slice(0, 11)"] + ( ! Auth::user()->can('edit', $item, 'sim_number') ? ['disabled' => 'disabled'] : []))!!}
                        </div>
                    </div>
                </div>
            @endif
            <div class="col-sm-6">
                <div class="form-group">
                    {!!Form::label('plate_number', trans('validation.attributes.plate_number').':')!!}
                    <div class="mt-input-icon">
                        <i class="fa fa-car"></i>
                        {!!Form::text('plate_number', $item->plate_number, ['class' => 'form-control'])!!}
                    </div>
                </div>
            </div>
        </div>

        <div class="form-group">
            {!!Form::label('device_model', trans('validation.attributes.device_model').':')!!}
            {!!Form::text('device_model', $item->device_model, ['class' => 'form-control'])!!}
        </div>

        {{-- MotoTrack: vehicle type - decides the vehicle picture in the device list (Automatic = from name / plate / group) --}}
        @php(require_once base_path('Tobuli/Views/Frontend/Objects/partials/mt_vehicle_types.php'))
        <div class="form-group">
            {!!Form::label('vehicle_type', 'Vehicle type:')!!}
            {!!Form::select('vehicle_type', mt_vehicle_options($item), mt_vehicle_manual($item), ['class' => 'form-control'])!!}
        </div>
    </div>

    @if (isAdmin())
        {{-- Validity --}}
        <div class="mt-section">
            <div class="mt-section-head">
                <span class="mt-section-icon"><i class="fa fa-calendar"></i></span>
                <div>
                    <div class="mt-section-title">Validity</div>
                    <div class="mt-section-sub">Subscription expiry and warranty</div>
                </div>
            </div>

            <div class="row">
                @if (Auth::user()->can('view', $item, 'expiration_date'))
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('expiration_date', trans('validation.attributes.expiration_date').':') !!}
                            <div class="input-group">
                                <div class="checkbox input-group-btn">
                                    {!! Form::hidden('enable_expiration_date', 0) !!}
                                    {!! Form::checkbox('enable_expiration_date', 1, ($item->hasExpireDate()), Auth::user()->can('edit', $item, 'expiration_date') ? [] : ['disabled' => 'disabled']) !!}
                                    {!! Form::label(null) !!}
                                </div>
                                {!! Form::text(
                                    'expiration_date',
                                    $item->hasExpireDate()
                                        ? Formatter::time()->convert($item->expiration_date)
                                        : null,
                                    [
                                        'class' => 'form-control datetimepicker',
                                        'disabled' => 'disabled'
                                    ])
                                !!}
                            </div>
                        </div>
                    </div>
                @endif

                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('warranty_date', 'Warranty date:') !!}
                        {!! Form::text('warranty_date', $item->warranty_date, ['class' => 'form-control datepicker', 'autocomplete' => 'off']) !!}
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if (isAdmin() && Auth::User()->can('view', new \Tobuli\Entities\User()))
        {{-- Users --}}
        <div class="mt-section">
            <div class="mt-section-head">
                <span class="mt-section-icon"><i class="fa fa-users"></i></span>
                <div>
                    <div class="mt-section-title">{!!trans('front.users')!!}</div>
                    <div class="mt-section-sub">Users who can see this device</div>
                </div>
            </div>
            <div class="form-group">
                {!! Form::select('user_id[]', [], null, [
                    'class' => 'form-control', // MotoTrack: one-line dropdown with search (name / phone)
                    'multiple' => 'multiple',
                    'data-live-search' => 'true',
                    'data-actions-box' => 'false',
                    'data-selected-text-format' => 'count > 2',
                    'data-live-search-placeholder' => 'Search by name or phone',
                    'title' => 'Select users',
                    'data-ajax' => route('devices.users.get', $item->id)
                    ]) !!}
            </div>
        </div>
    @endif

    {{-- MotoTrack: device plan (required) --}}
    <div class="mt-section">
        <div class="mt-section-head">
            <span class="mt-section-icon"><i class="fa fa-tag"></i></span>
            <div>
                <div class="mt-section-title">Device plan <span class="mt-required">*</span></div>
                <div class="mt-section-sub">The monthly plan for this device</div>
            </div>
        </div>
        <div class="form-group">
            {!! Form::select('plan_id', ['' => 'Select plan'] + ($device_plans ?? []), $item->plan_id, ['class' => 'form-control', 'required' => 'required']) !!}
        </div>
    </div>

    {{-- Device icon --}}
    <div class="mt-section">
        <div class="mt-section-head">
            <span class="mt-section-icon"><i class="fa fa-map-marker"></i></span>
            <div>
                <div class="mt-section-title">Device icon</div>
                <div class="mt-section-sub">Click an icon to choose how the device appears on the map</div>
            </div>
        </div>

        {!! Form::hidden('icon_id', $item->icon_id) !!}
        <div class="mt-icon-grid">
            @foreach($iconList as $icon)
                <div class="checkbox-inline">
                    {!! Form::radio('icon_id', $icon->id, $item->icon_id == $icon->id, ['id' => 'mt-edit-icon-' . $icon->id]) !!}
                    <label for="mt-edit-icon-{{ $icon->id }}">
                        <img src="{!!asset($icon->path)!!}" alt="ICON" style="width: {!!$icon->width!!}px; height: {!!$icon->height!!}px;"/>
                    </label>
                </div>
            @endforeach
        </div>
    </div>

    @if (Auth::user()->can('view', $item, 'custom_fields') && $item->hasCustomFields())
        <div class="mt-section">
            @include('Frontend.CustomFields.panel')
        </div>
    @endif

    {!!Form::close()!!}
</div>

    <script>
        $(document).ready(function () {
            $(document).on('change', '#devices_edit input[name="enable_expiration_date"]', function () {
                if ($(this).prop('checked'))
                    $('#devices_edit input[name="expiration_date"]').removeAttr('disabled');
                else
                    $('#devices_edit input[name="expiration_date"]').attr('disabled', 'disabled');
            });

            $('#devices_edit input[name="enable_expiration_date"]').trigger('change');
        });

        function set_engine_hours_modal_callback() {
            app.devices.loadData({{ $item->id }});
        }
    </script>
    @include('Frontend.Layouts.mt_wizard')
@stop

@section('buttons')
    <button type="button" class="btn btn-action update">{!!trans('global.save')!!}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!!trans('global.cancel')!!}</button>
@stop
