<?php $item = new \Tobuli\Entities\User(); ?>
@extends('Frontend.Layouts.modal')

@section('modal_class', 'modal-lg mt-wizard-modal')

@section('title')
    <span class="mt-title-icon"><i class="icon user"></i></span>
    <span class="mt-title-text">
        {{ trans('admin.add_new_user') }}
        <small>Complete each step, then save</small>
    </span>
@stop

@section('body')

<div class="mt-wizard">
    <ul class="nav nav-tabs nav-default mt-stepper" role="tablist">
        <li class="active"><a href="#client-add-form-main" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.main') }}</span></a>
        </li>
        <li><a href="#client-add-form-permissions" role="tab"
               data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('validation.attributes.permissions') }}</span></a></li>
        <li><a href="#client-add-form-objects" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">Devices</span></a></li>

        @if (Auth::user()->can('view', $item, 'client_id'))
            <li><a href="#client-edit-form-client" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('validation.attributes.client') }}</span></a></li>
        @endif

        @if ($item->hasCustomFields())
            <li><a href="#user-custom-fields" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{!!trans('admin.custom_fields')!!}</span></a></li>
        @endif

        @if (settings('plugins.object_listview.status'))
            <li><a href="#client-add-form-listview" role="tab"
                   data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.object_listview') }}</span></a></li>
        @endif

        @if (Auth::user()->can('edit', $item, 'login_periods'))
            <li><a href="#client-add-form-login-periods" role="tab" data-toggle="tab" data-url="{{ route('admin.clients.login_periods', 0) }}"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.login_periods') }}</span></a></li>
        @endif

        @if (settings('user_login_methods.general.user_individual_config'))
            <li>
                <a href="#client-add-form-login-methods" role="tab" data-toggle="tab" data-url="{{ route('admin.clients.login_methods', ['id' => 0]) }}">
                    <span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.login_methods') }}</span>
                </a>
            </li>
        @endif
    </ul>

    {!! Form::open(array('route' => 'admin.clients.store', 'method' => 'POST')) !!}
    {!! Form::hidden('id') !!}

    <div class="tab-content">
        <div id="client-add-form-main" class="tab-pane active">

            {{-- Account --}}
            <div class="mt-section">
                <div class="mt-section-head">
                    <span class="mt-section-icon"><i class="fa fa-id-card-o"></i></span>
                    <div>
                        <div class="mt-section-title">Account</div>
                        <div class="mt-section-sub">Login phone number and account status</div>
                    </div>
                    <div class="mt-head-right">
                        <div class="form-group">
                            <div class="checkbox mt-active-pill">
                                {!! Form::hidden('active', 0) !!}
                                {!! Form::checkbox('active', 1, 1) !!}
                                {!! Form::label(null, trans('validation.attributes.active')) !!}
                            </div>
                        </div>
                    </div>
                </div>

                @if (Auth::user()->can('view', $item, 'client_id'))
                    @php $nameDisabled = !Auth::user()->can('edit', $item, 'client_id') @endphp
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                {!! Form::label("client[first_name]", trans("validation.attributes.first_name") . ' <span class="text-danger">*</span>:', [], false) !!}
                                {!! Form::text("client[first_name]", null, ['class' => 'form-control', 'disabled' => $nameDisabled]) !!}
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                {!! Form::label("client[last_name]", trans("validation.attributes.last_name") . ' <span class="text-danger">*</span>:', [], false) !!}
                                {!! Form::text("client[last_name]", null, ['class' => 'form-control', 'disabled' => $nameDisabled]) !!}
                            </div>
                        </div>
                    </div>
                @endif

                <div class="form-group">
                    {!! Form::label('username', 'Username*:') !!}
                    <div class="mt-input-icon">
                        <i class="fa fa-user"></i>
                        {!! Form::text('username', null, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('phone_number', trans('validation.attributes.phone_number').'*:') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-phone"></i>
                                {!! Form::text('phone_number', null, ['class' => 'form-control']) !!}
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('email', trans('validation.attributes.email').':') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-envelope"></i>
                                {!! Form::text('email', null, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('alt_phone_number', 'Alternative phone number:') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-phone-square"></i>
                                {!! Form::text('alt_phone_number', null, ['class' => 'form-control', 'placeholder' => '01XXXXXXXXX (optional)', 'inputmode' => 'numeric', 'autocomplete' => 'off']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    {!! Form::label('user_type', 'User type*:') !!}
                    {!! Form::select('user_type', ['' => '-- Select --', 'individual' => 'Individual', 'corporate' => 'Corporate'], null, ['class' => 'form-control']) !!}
                </div>

                <div class="form-group">
                    {!! Form::label('device_plan_ids', 'Device plans*:') !!}
                    {!! Form::hidden('device_plan_ids[]', '') !!}
                    {!! Form::select('device_plan_ids[]', $device_plans, $user_device_plans, ['class' => 'form-control', 'id' => 'device_plan_ids', 'multiple' => 'multiple', 'required' => true, 'data-live-search' => 'true', 'title' => '-- Select plans --']) !!}
                    <small class="help-block">Only these plans are shown to the user in the app.</small>
                </div>
            </div>

            {{-- Assignment --}}
            <div class="mt-section">
                <div class="mt-section-head">
                    <span class="mt-section-icon"><i class="fa fa-sitemap"></i></span>
                    <div>
                        <div class="mt-section-title">Assignment</div>
                        <div class="mt-section-sub">Group, manager and service region</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        @if (Auth::User()->isAdmin())
                            <div class="form-group">
                                {!! Form::label('group_id', trans('validation.attributes.group_id').'*:') !!}
                                {!! Form::select('group_id', config('lists.users_groups'), 2, ['class' => 'form-control', 'data-url' => route('admin.clients.get_permissions_table')]) !!}
                            </div>
                        @endif
                    </div>

                    <div class="col-sm-6">
                        @if (Auth::User()->isAdmin() || Auth::User()->isSupervisor())
                            <div class="form-group field_manager_id">
                                {!! Form::label('manager_id', trans('validation.attributes.manager_id').':') !!}
                                {!! Form::select('manager_id', $managers, null, ['class' => 'form-control', 'data-live-search' => 'true']) !!}
                            </div>
                        @endif
                    </div>
                </div>

                <div class="row" style="position:relative;z-index:10;">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('region_id', 'Region*:') !!}
                            {!! Form::select('region_id', $regions ?? [], null, ['class' => 'form-control', 'id' => 'region_id']) !!}
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('sub_region_id', 'Sub Region:') !!}
                            {!! Form::select('sub_region_id', [], null, ['class' => 'form-control sub_region_id', 'id' => 'sub_region_id']) !!}
                        </div>
                    </div>
                </div>
            </div>

            {{-- Limits & validity --}}
            <div class="mt-section">
                <div class="mt-section-head">
                    <span class="mt-section-icon"><i class="fa fa-sliders"></i></span>
                    <div>
                        <div class="mt-section-title">Limits &amp; validity</div>
                        <div class="mt-section-sub">Tick the box to enable a limit</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6 no_billing_plan">
                        <div class="form-group">
                            {!! Form::label('devices_limit', trans('validation.attributes.devices_limit').':') !!}

                            <div class="input-group">
                                <div class="checkbox input-group-btn">
                                    {!! Form::checkbox('enable_devices_limit', 1, (!is_null($objects_limit) || !is_null(settings('main_settings.devices_limit'))), !is_null($objects_limit) ? ['disabled' => 'disabled'] : []) !!}
                                    {!! Form::label(null, null) !!}
                                </div>
                                {!! Form::text('devices_limit', settings('main_settings.devices_limit'), ['class' => 'form-control']) !!}
                            </div>
                            @if (!is_null($objects_limit))
                                <div class="help-block"> {{ trans('front.maximum_of_objects').': '.$objects_limit }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('expiration_date', trans('validation.attributes.expiration_date').':') !!}

                            <div class="input-group">
                                <div class="checkbox input-group-btn">
                                    {!! Form::checkbox('enable_expiration_date', 1, (settings('main_settings.allow_users_registration') && !settings('main_settings.enable_plans')), ['id' => 'enable_expiration_date']) !!}
                                    {!! Form::label(null, null) !!}
                                </div>
                                <?php $expiration_days = settings('main_settings.subscription_expiration_after_days'); ?>
                                {!! Form::text('expiration_date', is_null($expiration_days) ? '' : Formatter::time()->convert(date('Y-m-d H:i:s',strtotime('+'.$expiration_days.' days'))), ['class' => 'form-control datetimepicker enable_expiration_date lock']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                @if (Auth::user()->can('view', $item, 'only_one_session'))
                    <div class="form-group">
                        <div class="checkbox">
                            {!! Form::hidden('only_one_session', 0) !!}
                            {!! Form::checkbox('only_one_session', 1, false) !!}
                            {!! Form::label(null, trans('validation.attributes.only_one_session')) !!}
                        </div>
                    </div>
                @endif
            </div>

            {{-- Maps --}}
            <div class="mt-section">
                <div class="mt-section-head">
                    <span class="mt-section-icon"><i class="fa fa-map-o"></i></span>
                    <div>
                        <div class="mt-section-title">{{ rtrim(trans('validation.attributes.available_maps'), ':') }}</div>
                        <div class="mt-section-sub">Map layers this user can switch between</div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="checkboxes mt-maps">
                        {!! Form::hidden('available_maps') !!}
                        @foreach ($maps as $id => $title)
                            <div class="checkbox">
                                {!! Form::checkbox('available_maps[]', $id, in_array($id, settings('main_settings.available_maps')) ) !!}
                                {!! Form::label(null, $title) !!}
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Password --}}
            <div class="mt-section">
                <div class="mt-section-head">
                    <span class="mt-section-icon"><i class="fa fa-lock"></i></span>
                    <div>
                        <div class="mt-section-title">{{ trans('admin.password_change') }}</div>
                        <div class="mt-section-sub">Generate a password automatically or set one yourself</div>
                    </div>
                </div>

                <div class="form-group mt-options">
                    <div class="checkbox-inline">
                        {!! Form::checkbox('password_generate', 1, true) !!}
                        {!! Form::label(null, trans('admin.autogenerate')) !!}
                    </div>
                    <div class="checkbox-inline">
                        {!! Form::checkbox('password_generate', 0, false, ['data-disabler' => '#password-fields;hide-disable']) !!}
                        {!! Form::label(null, trans('admin.manual')) !!}
                    </div>
                </div>
                <div class="row" id="password-fields">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('password', trans('validation.attributes.password').':') !!}
                            <div class="input-group">{!! Form::password('password', ['class' => 'form-control']) !!}<span class="input-group-btn"><button type="button" class="btn btn-default" tabindex="-1" title="Show / hide password" onclick="var i=this.parentNode.parentNode.querySelector('input');var s=i.type==='password';i.type=s?'text':'password';this.firstChild.className=s?'fa fa-eye-slash':'fa fa-eye';"><i class="fa fa-eye"></i></button></span></div>
                            {!! error_for('password', $errors) !!}
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('password_confirmation', trans('validation.attributes.password_confirmation').':') !!}
                            <div class="input-group">{!! Form::password('password_confirmation', ['class' => 'form-control']) !!}<span class="input-group-btn"><button type="button" class="btn btn-default" tabindex="-1" title="Show / hide password" onclick="var i=this.parentNode.parentNode.querySelector('input');var s=i.type==='password';i.type=s?'text':'password';this.firstChild.className=s?'fa fa-eye-slash':'fa fa-eye';"><i class="fa fa-eye"></i></button></span></div>
                            {!! error_for('password_confirmation', $errors) !!}
                        </div>
                    </div>
                </div>
            </div>

            {{-- Notifications --}}
            <div class="mt-section mt-notify">
                <div class="mt-section-head">
                    <span class="mt-section-icon"><i class="fa fa-envelope-o"></i></span>
                    <div>
                        <div class="mt-section-title">Notifications</div>
                        <div class="mt-section-sub">Emails sent when the account is created</div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="checkbox">
                        {!! Form::checkbox('account_created', 1, 1) !!}
                        {!! Form::label(null, trans('front.send_account_created_email')) !!}
                    </div>

                    @if (settings('main_settings.email_verification'))
                        <div class="checkbox">
                            {!! Form::checkbox('email_verification', 1, 1) !!}
                            {!! Form::label(null, trans('front.send_verification_email')) !!}
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div id="client-add-form-permissions" class="tab-pane">
            @if (!empty($plans))
                <div class="form-group">
                    {!! Form::label('billing_plan_id', trans('front.plan').':') !!}
                    {!! Form::select('billing_plan_id', $plans, 0, ['class' => 'form-control', 'data-url' => route('admin.clients.get_permissions_table')]) !!}
                </div>
            @endif
            <div class="user_permissions_ajax">
                @include('Admin.Clients._perms')
            </div>
        </div>

        <div id="client-add-form-objects" class="tab-pane">
            <div class="form-group">
                <i class="icon devices"></i> {!! Form::label('objects', 'Devices*:') !!}
                {!! Form::select('objects[]', $devices, null, [
                    'class' => 'form-control multiexpand',
                    'multiple' => 'multiple',
                    'data-live-search' => 'true',
                    'data-actions-box' => 'true',
                    'data-ajax' => route('admin.client.devices.index')
                    ]) !!}
            </div>
        </div>

        @if (Auth::user()->can('view', $item, 'client_id'))
            @php $disabled = !Auth::user()->can('edit', $item, 'client_id') @endphp

            <div id="client-edit-form-client" class="tab-pane">
                <div class="form-group">
                    <h4>{{ trans('validation.attributes.client') }}</h4>
                </div>

                <div class="row">
                    <div class="col-sm-12">
                        <div class="form-group">
                            {!! Form::label("client[address]", trans("validation.attributes.address") . ':') !!}
                            {!! Form::text("client[address]", null, ['class' => 'form-control', 'disabled' => $disabled]) !!}
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <br>
                    <h4>{{ trans('validation.attributes.company_id') }}</h4>
                </div>

                <div class="form-group">
                    <div class="input-group">
                        <div class="checkbox input-group-btn">
                            {!! Form::checkbox(null, 1, true, ['id' => 'edit_assigned_company']) !!}
                            {!! Form::label(null, null) !!}
                        </div>
                        <div @if(!$disabled) data-disablable="#edit_assigned_company;disable" @endif>
                            {!! Form::select('company_id', $companies, $item->company_id ?? null, ['class' => 'form-control', 'disabled' => $disabled]) !!}
                        </div>
                    </div>
                </div>

                <div class="row" id="company_create" @if(!$disabled) data-disablable="#edit_assigned_company;show-enable" @endif>
                    <div class="col-sm-12">
                        <div class="form-group">
                            {!! Form::label("company[name]", trans("validation.attributes.name") . ':') !!}
                            {!! Form::text("company[name]", null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label("company[registration_code]", trans("validation.attributes.registration_code") . ':') !!}
                            {!! Form::text("company[registration_code]", null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label("company[vat_number]", trans("validation.attributes.vat_number") . ':') !!}
                            {!! Form::text("company[vat_number]", null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-12">
                        <div class="form-group">
                            {!! Form::label("company[address]", trans("validation.attributes.address") . ':') !!}
                            {!! Form::text("company[address]", null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-12">
                        <div class="form-group">
                            {!! Form::label('company[comment]', trans('validation.attributes.comment') . ':') !!}
                            {!! Form::textarea('company[comment]', null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div id="client-add-form-listview" class="tab-pane">
            @include('Frontend.ObjectsList.form')
        </div>

        <div id="client-add-form-login-methods" class="tab-pane"></div>

        @if ($item->hasCustomFields())
            <div id="user-custom-fields" class="tab-pane">
                @include('Frontend.CustomFields.panel')
            </div>
        @endif

        <div id="client-add-form-login-periods" class="tab-pane"></div>
        <div id="client-add-form-report-types" class="tab-pane"></div>
    </div>

    {!! Form::close() !!}
</div>

    <script>
        $(function () {
            let form = $('#clients_create');

            form.find('input[name="enable_devices_limit"]').trigger('change');
            form.find('input[name="enable_expiration_date"]').trigger('change');
            form.find('select[name="billing_plan_id"]').trigger('change');

            checkPerms();

            $('#region_id').on('change', function() {
                var regionId = $(this).val();
                var subRegionSelect = $('#sub_region_id');
                subRegionSelect.html('<option value="">-- Select --</option>').selectpicker('refresh');
                if (regionId) {
                    $.ajax({
                        url: '{{ route("admin.clients.get_sub_regions") }}',
                        type: 'GET',
                        data: { region_id: regionId },
                        success: function(data) {
                            $.each(data, function(id, title) {
                                subRegionSelect.append('<option value="' + id + '">' + title + '</option>');
                            });
                            subRegionSelect.selectpicker('refresh');
                        }
                    });
                }
            });
        });
    </script>
    @include('Frontend.Layouts.mt_wizard')
@stop

@section('buttons')
    <span class="mt-step-counter"></span>
    <button type="button" class="btn btn-default mt-btn-prev" style="display:none"><i class="fa fa-angle-left"></i>&nbsp; Back</button>
    <button type="button" class="btn btn-default mt-btn-next">Next &nbsp;<i class="fa fa-angle-right"></i></button>
    <button type="button" class="btn btn-action" data-submit="modal">{!!trans('global.save')!!}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!!trans('global.cancel')!!}</button>
@stop
