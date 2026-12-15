<?php $item = new \Tobuli\Entities\Device(); ?>
@extends('Frontend.Layouts.modal')

@section('modal_class', 'modal-lg mt-wizard-modal')

@section('title')
    <span class="mt-title-icon"><i class="icon device"></i></span>
    <span class="mt-title-text">
        {!!trans('global.add_new')!!}
        <small>Fill in the device details and save</small>
    </span>
@stop

@section('body')
@php
    // Rotating icons are shown directly; fall back to the default icon type if none exist.
    $defaultIcon   = \Tobuli\Entities\DeviceIcon::find(settings('device.icon_id'));
    $iconGroups    = collect($device_icons_grouped);
    $iconType      = $iconGroups->has('rotating') && count($iconGroups->get('rotating')) ? 'rotating' : ($defaultIcon->type ?? $iconGroups->keys()->first());
    $iconList      = collect($iconGroups->get($iconType, []));
    $selectedIcon  = ($defaultIcon && $defaultIcon->type == $iconType) ? $defaultIcon->id : ($iconList->first()->id ?? 0);

    // Defaults: expiry in one month, warranty in one year
    $defaultExpiry   = Formatter::time()->convert(date('Y-m-d H:i:s', strtotime('+1 month')));
    $defaultWarranty = date('Y-m-d', strtotime('+1 year'));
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
    {!!Form::open(['route' => 'devices.store', 'method' => 'POST'])!!}
    {!!Form::hidden('id')!!}
    <?php
    $additional_fields_on = settings('plugins.additional_installation_fields.status');
    ?>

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
                        {!!Form::text('name', null, ['class' => 'form-control'])!!}
                    </div>
                </div>
            </div>
            @if(Auth::user()->can('edit', $item, 'imei'))
                <div class="col-sm-6">
                    <div class="form-group">
                        <label for="imei">
                            {{ trans('front.device_imei') }} {!! tooltipMarkImei(asset('assets/images/tracker-imei.jpg'), trans('front.tracker_imei_info')) !!}
                            <span class="mt-required">*</span>
                        </label>
                        <div class="mt-input-icon">
                            <i class="fa fa-barcode"></i>
                            {!!Form::text('imei', null, ['class' => 'form-control', 'placeholder' => '15-digit IMEI (CalAmp: 10-digit ESN)', 'inputmode' => 'numeric', 'autocomplete' => 'off', 'oninput' => "this.value = this.value.replace(/\\D/g, '').slice(0, 15)"] )!!}
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="row">
            @if(Auth::user()->can('edit', $item, 'sim_number'))
                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('sim_number', trans('validation.attributes.sim_number') . ' <span class="mt-required">*</span>', [], false) !!}
                        <div class="mt-input-icon">
                            <i class="fa fa-mobile"></i>
                            {!!Form::text('sim_number', null, ['class' => 'form-control', 'placeholder' => '01XXXXXXXXX (11 digits)', 'inputmode' => 'numeric', 'autocomplete' => 'off', 'oninput' => "var v = this.value.replace(/\\D/g, ''); if (v.indexOf('880') === 0) { v = '0' + v.slice(3); } this.value = v.slice(0, 11)"])!!}
                        </div>
                    </div>
                </div>
            @endif
            <div class="col-sm-6">
                <div class="form-group">
                    {!!Form::label('plate_number', trans('validation.attributes.plate_number').':')!!}
                    <div class="mt-input-icon">
                        <i class="fa fa-car"></i>
                        {!!Form::text('plate_number', null, ['class' => 'form-control'])!!}
                    </div>
                </div>
            </div>
        </div>

        <div class="form-group">
            {!!Form::label('device_model', trans('validation.attributes.device_model').':')!!}
            {!!Form::text('device_model', null, ['class' => 'form-control'])!!}
        </div>

        {{-- MotoTrack: vehicle type - decides the vehicle picture in the device list (Automatic = from name / plate / group) --}}
        @php(require_once base_path('Tobuli/Views/Frontend/Objects/partials/mt_vehicle_types.php'))
        <div class="form-group">
            {!!Form::label('vehicle_type', 'Vehicle type:')!!}
            {!!Form::select('vehicle_type', mt_vehicle_options(null), null, ['class' => 'form-control'])!!}
        </div>
    </div>

    @if(Auth::user()->perm('drivers', 'edit'))
        {{-- MotoTrack: driver (saved in user_drivers and set as the device's current driver) --}}
        <div class="mt-section">
            <div class="mt-section-head">
                <span class="mt-section-icon"><i class="fa fa-id-card-o"></i></span>
                <div>
                    <div class="mt-section-title">Driver</div>
                    <div class="mt-section-sub">Optional: add the driver of this vehicle</div>
                </div>
            </div>
            <div class="form-group">
                <div class="checkbox-inline">
                    {!! Form::checkbox('assign_driver', 1, false, ['data-disabler' => '#device-form-driver;hide-disable']) !!}
                    {!! Form::label(null, 'Assign driver') !!}
                </div>
            </div>
            <div id="device-form-driver">
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('driver_name', 'Driver name <span class="mt-required">*</span>', [], false) !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-user"></i>
                                {!! Form::text('driver_name', null, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('driver_phone', 'Driver phone:') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-phone"></i>
                                {!! Form::text('driver_phone', null, ['class' => 'form-control', 'placeholder' => '01XXXXXXXXX', 'inputmode' => 'tel', 'autocomplete' => 'off']) !!}
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('driver_email', 'Driver email:') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-envelope-o"></i>
                                {!! Form::email('driver_email', null, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('driver_rfid', 'RFID card:') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-credit-card"></i>
                                {!! Form::text('driver_rfid', null, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
                            </div>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    {!! Form::label('driver_description', 'Description:') !!}
                    {!! Form::text('driver_description', null, ['class' => 'form-control', 'placeholder' => 'e.g. licence number, address']) !!}
                </div>
            </div>
        </div>
    @endif

    @if(Auth::User()->isAdmin() || Auth::User()->able('configure_device'))
        {{-- Activation SMS --}}
        <div class="mt-section">
            <div class="mt-section-head">
                <span class="mt-section-icon"><i class="fa fa-commenting-o"></i></span>
                <div>
                    <div class="mt-section-title">Send activation SMS</div>
                    <div class="mt-section-sub">Sends the setup commands by SMS to the SIM number above when you save</div>
                </div>
            </div>
            <div class="form-group">
                <div class="checkbox-inline">
                    {!! Form::checkbox('configure_device', 1, true, ['data-disabler' => '#device-form-configurator;hide-disable']) !!}
                    {!! Form::label(null, trans('front.device_configuration')) !!}
                </div>
            </div>
            <div class="form-group" id="device-form-configurator">
                @include('Frontend.DeviceConfig.form', ['showDeviceSelect' => false, 'apnOptional' => true])
            </div>
        </div>
    @endif

    @if (isAdmin())
        {{-- Validity --}}
        <div class="mt-section">
            <div class="mt-section-head">
                <span class="mt-section-icon"><i class="fa fa-calendar"></i></span>
                <div>
                    <div class="mt-section-title">Validity</div>
                    <div class="mt-section-sub">Expiry defaults to one month, warranty to one year</div>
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
                                    {!! Form::checkbox('enable_expiration_date', 1, true, Auth::user()->can('edit', $item, 'expiration_date') ? [] : ['disabled' => 'disabled']) !!}
                                    {!! Form::label(null) !!}
                                </div>
                                {!! Form::text('expiration_date', $defaultExpiry, ['class' => 'form-control datetimepicker']) !!}
                            </div>
                        </div>
                    </div>
                @endif

                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('warranty_date', 'Warranty date:') !!}
                        {!! Form::text('warranty_date', $defaultWarranty, ['class' => 'form-control datepicker', 'autocomplete' => 'off']) !!}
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
                {!! Form::select('user_id[]', [], auth()->user()->id, [
                    'class' => 'form-control', // MotoTrack: one-line dropdown with search (name / phone)
                    'multiple' => 'multiple',
                    'data-live-search' => 'true',
                    'data-actions-box' => 'false',
                    'data-selected-text-format' => 'count > 2',
                    'data-live-search-placeholder' => 'Search by name or phone',
                    'title' => 'Select users',
                    'data-ajax' => route('devices.users.index')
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
            {!! Form::select('plan_id', ['' => 'Select plan'] + ($device_plans ?? []), null, ['class' => 'form-control', 'required' => 'required']) !!}
        </div>
    </div>

    {{-- Map icon --}}
    <div class="mt-section">
        <div class="mt-section-head">
            <span class="mt-section-icon"><i class="fa fa-map-marker"></i></span>
            <div>
                <div class="mt-section-title">Device icon</div>
                <div class="mt-section-sub">Click an icon to choose how the device appears on the map</div>
            </div>
        </div>

        {!! Form::hidden('device_icons_type', $iconType) !!}
        {!! Form::hidden('icon_id', 0) !!}
        <div class="mt-icon-grid">
            @foreach($iconList as $icon)
                <div class="checkbox-inline">
                    {!! Form::radio('icon_id', $icon->id, $icon->id == $selectedIcon, ['id' => 'mt-icon-' . $icon->id]) !!}
                    <label for="mt-icon-{{ $icon->id }}">
                        <img src="{!!asset($icon->path)!!}" alt="ICON" style="width: {!!$icon->width!!}px; height: {!!$icon->height!!}px;" />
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

    {{-- Fields not shown in this simplified form: sent with the same default values as before --}}
    <div style="display:none">
        @if(Auth::user()->can('edit', $item, 'active'))
            {!! Form::hidden('active', 1) !!}
        @endif
        {!! Form::hidden('icon_moving', 'green') !!}
        {!! Form::hidden('icon_stopped', 'red') !!}
        {!! Form::hidden('icon_offline', 'black') !!}
        {!! Form::hidden('icon_engine', 'yellow') !!}
        {!! Form::hidden('icon_power_cut', 'orange') !!}
        @if (\Tobuli\Sensors\Types\Blocked::isEnabled())
            {!! Form::hidden('icon_blocked', settings('device.status_colors.colors.blocked')) !!}
        @endif
        {!! Form::hidden('group_id', 0) !!}
        @if(Auth::user()->can('edit', $item, 'device_type_id'))
            {!! Form::hidden('device_type_id', '') !!}
        @endif
        @if(Auth::user()->can('view', $item, 'authentication') && Auth::user()->can('edit', $item, 'authentication'))
            {!! Form::hidden('authentication', '') !!}
        @endif
        @if(Auth::user()->can('view', $item, 'msisdn') && Auth::user()->can('edit', $item, 'msisdn'))
            {!! Form::hidden('msisdn', '') !!}
        @endif
        @if($additional_fields_on && Auth::user()->can('edit', $item, 'sim_activation_date'))
            {!! Form::hidden('sim_activation_date', '') !!}
        @endif
        @if($additional_fields_on && Auth::user()->can('edit', $item, 'sim_expiration_date'))
            {!! Form::hidden('sim_expiration_date', '') !!}
        @endif
        @if($additional_fields_on && Auth::user()->can('edit', $item, 'installation_date'))
            {!! Form::hidden('installation_date', '') !!}
        @endif
        {!! Form::hidden('vin', '') !!}
        {!! Form::hidden('registration_number', '') !!}
        {!! Form::hidden('object_owner', '') !!}
        {!! Form::hidden('additional_notes', '') !!}
        {!! Form::hidden('comment', '') !!}
        @if (config('addon.device_tracker_app_login'))
            {!! Form::hidden('app_tracker_login', 0) !!}
        @endif
        {!! Form::hidden('gprs_templates_only', 0) !!}
        {!! Form::hidden('fuel_measurement_id', 1) !!}
        {!! Form::hidden('fuel_quantity', '') !!}
        {!! Form::hidden('fuel_price', '') !!}
        {!! Form::hidden('timezone_id', 0) !!}
        @if (isAdmin())
            {!! Form::hidden('sensor_group_id', 0) !!}
        @endif
        {!! Form::hidden('valid_by_avg_speed', 1) !!}
        {!! Form::hidden('min_moving_speed', settings('device.min_moving_speed')) !!}
        {!! Form::hidden('min_fuel_fillings', settings('device.min_fuel_fillings')) !!}
        {!! Form::hidden('min_fuel_thefts', settings('device.min_fuel_thefts')) !!}
        {!! Form::hidden('fuel_detect_sec_after_stop', '') !!}
        {!! Form::hidden('tail_color', settings('device.tail.color')) !!}
        {!! Form::hidden('tail_length', settings('device.tail.length')) !!}
    </div>

    {!!Form::close()!!}
</div>

    <script>
        $(document).ready(function() {
            $(document).on('change', '#devices_create input[name="enable_expiration_date"]', function () {
                if ($(this).prop('checked'))
                    $('#devices_create input[name="expiration_date"]').removeAttr('disabled');
                else
                    $('#devices_create input[name="expiration_date"]').attr('disabled', 'disabled');
            });

            $('#devices_create input[name="enable_expiration_date"]').trigger('change');
        });
    </script>
    @include('Frontend.Layouts.mt_wizard')
@stop

@section('buttons')
    <button type="button" class="btn btn-action" data-submit="modal">{!!trans('global.save')!!}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!!trans('global.cancel')!!}</button>
@stop
