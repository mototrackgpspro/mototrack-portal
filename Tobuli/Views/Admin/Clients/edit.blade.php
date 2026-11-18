@extends('Frontend.Layouts.modal')

@section('modal_class', 'modal-lg mt-wizard-modal')

@section('title')
    <span class="mt-title-icon"><i class="icon user"></i></span>
    <span class="mt-title-text">
        {{ trans('global.edit') }}
        <small>{{ $item->phone_number ?: $item->email }}</small>
    </span>
@stop

@section('body')
<div class="mt-wizard">
    <ul class="nav nav-tabs nav-default mt-stepper" role="tablist">
        <li class="active"><a href="#client-edit-form-main" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.main') }}</span></a></li>
        <li><a href="#client-edit-form-permissions" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('validation.attributes.permissions') }}</span></a></li>
        <li><a href="#client-edit-form-objects" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">Devices</span></a></li>
        @if (Auth::user()->can('view', $item, 'client_id'))
            <li><a href="#client-edit-form-client" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('validation.attributes.client') }}</span></a></li>
        @endif
        @if (settings('plugins.user_api_tab.status'))
            <li><a href="#client-edit-form-api" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.api') }}</span></a></li>
        @endif
        @if ($item->hasCustomFields())
            <li><a href="#user-custom-fields" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{!!trans('admin.custom_fields')!!}</span></a></li>
        @endif
        @if (settings('plugins.object_listview.status'))
            <li><a href="#client-edit-form-listview" role="tab" data-toggle="tab"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.object_listview') }}</span></a></li>
        @endif

        @if (Auth::user()->can('edit', $item, 'forwards'))
            <li><a href="#client-edit-form-forwards" role="tab" data-toggle="tab" data-url="{{ route('admin.clients.forwards', $item->id) }}"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('admin.forwards') }}</span></a></li>
        @endif
        @if (Auth::user()->can('edit', $item, 'login_periods'))
            <li><a href="#client-edit-form-login-periods" role="tab" data-toggle="tab" data-url="{{ route('admin.clients.login_periods', $item->id) }}"><span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.login_periods') }}</span></a></li>
        @endif
        @if (settings('user_login_methods.general.user_individual_config'))
            <li>
                <a href="#client-edit-form-login-methods" role="tab" data-toggle="tab" data-url="{{ route('admin.clients.login_methods', ['id' => $item->id]) }}">
                    <span class="mt-step-num"></span><span class="mt-step-label">{{ trans('front.login_methods') }}</span>
                </a>
            </li>
        @endif
    </ul>

    {!! Form::open(array('route' => 'admin.clients.update', 'method' => 'PUT')) !!}
    {!! Form::hidden('id', $item->id) !!}

    <div class="tab-content">
        <div id="client-edit-form-main" class="tab-pane active">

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
                                {!! Form::checkbox('active', 1, $item->active) !!}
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
                                {!! Form::text("client[first_name]", $item->client->first_name ?? null, ['class' => 'form-control', 'disabled' => $nameDisabled]) !!}
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                {!! Form::label("client[last_name]", trans("validation.attributes.last_name") . ' <span class="text-danger">*</span>:', [], false) !!}
                                {!! Form::text("client[last_name]", $item->client->last_name ?? null, ['class' => 'form-control', 'disabled' => $nameDisabled]) !!}
                            </div>
                        </div>
                    </div>
                @endif

                <div class="form-group">
                    {!! Form::label('username', 'Username*:') !!}
                    <div class="mt-input-icon">
                        <i class="fa fa-user"></i>
                        {!! Form::text('username', $item->username, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('phone_number', trans('validation.attributes.phone_number').'*:') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-phone"></i>
                                {!! Form::text('phone_number', $item->phone_number, ['class' => 'form-control']) !!}
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('email', trans('validation.attributes.email').':') !!}
                            <div class="mt-input-icon">
                                <i class="fa fa-envelope"></i>
                                {!! Form::text('email', $item->email, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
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
                                {!! Form::text('alt_phone_number', $item->alt_phone_number, ['class' => 'form-control', 'placeholder' => '01XXXXXXXXX (optional)', 'inputmode' => 'numeric', 'autocomplete' => 'off']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    {!! Form::label('user_type', 'User type*:') !!}
                    {!! Form::select('user_type', ['' => '-- Select --', 'individual' => 'Individual', 'corporate' => 'Corporate'], $item->user_type, ['class' => 'form-control']) !!}
                </div>

                {{-- MotoTrack: the user does not want push notifications on his phone (email / SMS alerts are not affected) --}}
                <div class="form-group">
                    <div class="checkbox">
                        {!! Form::hidden('push_disabled', 0) !!}
                        {!! Form::checkbox('push_disabled', 1, (bool) ($item->push_disabled ?? false), ['id' => 'push_disabled']) !!}
                        {!! Form::label('push_disabled', 'Disable push notifications') !!}
                    </div>
                    <small class="text-muted">When ticked, this user gets no push notifications in the mobile app. Email and SMS alerts still work.</small>
                </div>

                <div class="form-group">
                    {!! Form::label('device_plan_ids', 'Device plans*:') !!}
                    {!! Form::hidden('device_plan_ids[]', '') !!}
                    {!! Form::select('device_plan_ids[]', $device_plans, $user_device_plans, ['class' => 'form-control', 'id' => 'device_plan_ids', 'multiple' => 'multiple', 'data-live-search' => 'true', 'required' => true, 'title' => '-- Select plans --']) !!}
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
                                {!! Form::select('group_id', config('lists.users_groups'), $item->group_id, ['class' => 'form-control', 'data-url' => route('admin.clients.get_permissions_table')]) !!}
                            </div>
                        @endif
                    </div>

                    <div class="col-sm-6">
                        @if (Auth::User()->isAdmin() || Auth::User()->isSupervisor())
                            <div class="form-group field_manager_id">
                                {!! Form::label('manager_id', trans('validation.attributes.manager_id').'*:') !!}
                                {!! Form::select('manager_id', $managers, $item->manager_id, ['class' => 'form-control']) !!}
                            </div>
                        @endif
                    </div>
                </div>

                <div class="row" style="position:relative;z-index:10;">
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('region_id', 'Region*:') !!}
                            {!! Form::select('region_id', $regions ?? [], $item->region_id, ['class' => 'form-control', 'id' => 'region_id']) !!}
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label('sub_region_id', 'Sub Region:') !!}
                            {!! Form::select('sub_region_id', $sub_regions ?? [], $item->sub_region_id, ['class' => 'form-control', 'id' => 'sub_region_id']) !!}
                        </div>
                    </div>
                </div>
            </div>

            @if ( ! Auth::User()->isManager() || Auth::User()->id != $item->id || Auth::user()->can('view', $item, 'only_one_session'))
            {{-- Limits & validity --}}
            <div class="mt-section">
                <div class="mt-section-head">
                    <span class="mt-section-icon"><i class="fa fa-sliders"></i></span>
                    <div>
                        <div class="mt-section-title">Limits &amp; validity</div>
                        <div class="mt-section-sub">Tick the box to enable a limit</div>
                    </div>
                </div>

                @if ( ! Auth::User()->isManager() || Auth::User()->id != $item->id)
                    <div class="row">
                        <div class="col-sm-6 no_billing_plan">
                            <div class="form-group">
                                {!! Form::label('devices_limit', trans('validation.attributes.devices_limit').':') !!}

                                <div class="input-group">
                                    <div class="checkbox input-group-btn">
                                        {!! Form::checkbox('enable_devices_limit', 1, (!is_null($objects_limit) || !is_null($item->devices_limit)), !is_null($objects_limit) ? ['disabled' => 'disabled'] : []) !!}
                                        {!! Form::label(null, null) !!}
                                    </div>
                                    {{-- MotoTrack: the device limit is set only when adding; view-only here (still submitted, so the saved limit is kept) --}}
                                    {!! Form::text('devices_limit', $item->devices_limit, ['class' => 'form-control', 'readonly' => 'readonly']) !!}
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
                                        {!! Form::checkbox('enable_expiration_date', 1, ($item->subscription_expiration != '0000-00-00 00:00:00')) !!}
                                        {!! Form::label(null, null) !!}
                                    </div>
                                    {!! Form::text('expiration_date', $item->subscription_expiration == '0000-00-00 00:00:00' ? NULL : Formatter::time()->convert($item->subscription_expiration), ['class' => 'form-control datetimepicker']) !!}
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                @if (Auth::user()->can('view', $item, 'only_one_session'))
                    <div class="form-group">
                        <div class="checkbox">
                            @php $disabled = !Auth::user()->can('edit', $item, 'only_one_session') @endphp

                            {!! Form::hidden('only_one_session', 0) !!}
                            {!! Form::checkbox('only_one_session', 1, $item->only_one_session, $disabled ? ['disabled' => 'disabled'] : []) !!}
                            {!! Form::label(null, trans('validation.attributes.only_one_session')) !!}
                        </div>
                    </div>
                @endif
            </div>
            @endif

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
                                {!! Form::checkbox('available_maps[]', $id, in_array($id, $item->available_maps)) !!}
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
                        <div class="mt-section-sub">Leave both unticked to keep the current password</div>
                    </div>
                </div>

                <div class="form-group mt-options">
                    <div class="checkbox-inline">
                        {!! Form::checkbox('password_generate', 1, false) !!}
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

                <div class="form-group">
                    <div class="checkbox-inline">
                        {!! Form::checkbox('send_account_password_changed_email', 1, false) !!}
                        {!! Form::label(null, trans('front.send_account_password_changed_email')) !!}
                    </div>
                </div>
            </div>

            @if (config('addon.login_token') && Auth::user()->can('view', $item, 'login_token'))
                {{-- Login token --}}
                <div class="mt-section">
                    <div class="mt-section-head">
                        <span class="mt-section-icon"><i class="fa fa-key"></i></span>
                        <div>
                            <div class="mt-section-title">{{ trans('validation.attributes.login_token') }}</div>
                        </div>
                    </div>
                    <div class="form-group" id="token-container">
                        <div class="input-group">
                            {!! Form::text('login_token', $item->login_token, ['class' => 'form-control', 'readonly' => true]) !!}

                            @if (Auth::user()->can('edit', $item, 'login_token'))
                                <span class="input-group-btn">
                                    <a href="javascript:" class="btn btn-primary" onclick="generateToken($('#token-container'));">
                                        <i class="icon restart" title="{{ trans('front.generate') }}"></i>
                                    </a>
                                    <a href="javascript:" class="btn btn-danger" onclick="resetToken($('#token-container'));">
                                        <i class="icon delete" title="{{ trans('front.reset') }}"></i>
                                    </a>
                                </span>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div id="client-edit-form-permissions" class="tab-pane">
            @if ( ! Auth::User()->isManager() || Auth::User()->id != $item->id)
                @if (!empty($plans))
                    <div class="form-group">
                        {!! Form::label('billing_plan_id', trans('front.plan').':') !!}
                        {!! Form::select('billing_plan_id', $plans, $item->billing_plan_id, ['class' => 'form-control', 'data-url' => route('admin.clients.get_permissions_table')]) !!}
                    </div>
                @endif
            @endif
            <div class="user_permissions_ajax">
                @include('Admin.Clients._perms')
            </div>
        </div>

        <div id="client-edit-form-objects" class="tab-pane">
            {!! Form::hidden('objects', null) !!}
            <div class="form-group">
                <i class="icon devices"></i> {!! Form::label('objects', 'Devices*:') !!}
                {!! Form::select('objects[]', [], null, [
                    'class' => 'form-control multiexpand',
                    'multiple' => 'multiple',
                    'data-live-search' => 'true',
                    'data-actions-box' => 'true',
                    'data-ajax' => route('admin.client.devices.get', $item)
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
                            {!! Form::text("client[address]", $item->client->address ?? null, ['class' => 'form-control', 'disabled' => $disabled]) !!}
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
                            {!! Form::text("company[name]", $item->company->name ?? null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label("company[registration_code]", trans("validation.attributes.registration_code") . ':') !!}
                            {!! Form::text("company[registration_code]", $item->company->registration_code ?? null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            {!! Form::label("company[vat_number]", trans("validation.attributes.vat_number") . ':') !!}
                            {!! Form::text("company[vat_number]", $item->company->vat_number ?? null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-12">
                        <div class="form-group">
                            {!! Form::label("company[address]", trans("validation.attributes.address") . ':') !!}
                            {!! Form::text("company[address]", $item->company->address ?? null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-sm-12">
                        <div class="form-group">
                            {!! Form::label('company[comment]', trans('validation.attributes.comment') . ':') !!}
                            {!! Form::textarea('company[comment]', $item->company->comment ?? null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @if (settings('plugins.user_api_tab.status'))
            <div id="client-edit-form-api" class="tab-pane">
                <div class="form-group">
                    {!! Form::label(null, trans('front.api_hash') . ':') !!}
                    {!! Form::text(null, $item->api_hash, ['class' => 'form-control', 'readonly' => true]) !!}
                </div>
            </div>
        @endif

        <div id="client-edit-form-listview" class="tab-pane">
            @include('Frontend.ObjectsList.form')
        </div>

        <div id="client-edit-form-login-methods" class="tab-pane"></div>

        @if ($item->hasCustomFields())
            <div id="user-custom-fields" class="tab-pane">
                @include('Frontend.CustomFields.panel')
            </div>
        @endif
        <div id="client-edit-form-forwards" class="tab-pane"></div>
        <div id="client-edit-form-login-periods" class="tab-pane"></div>
        <div id="client-edit-form-report-types" class="tab-pane"></div>
    </div>

    {!! Form::close() !!}
</div>
    <script>
        function generateToken($container) {
            $.ajax({
                type: 'POST',
                dataType: 'json',
                data: {},
                url: '{{ route('admin.clients.set_login_token', ['id' => $item->id]) }}',
                success: function (res) {
                    if (res.login_token) {
                        $('input', $container).val(res.login_token);
                    }
                },
                beforeSend: function() {
                    loader.add($container);
                },
                complete: function() {
                    loader.remove($container);
                }
            });
        }

        function resetToken($container) {
            $.ajax({
                type: 'DELETE',
                dataType: 'json',
                url: '{{ route('admin.clients.unset_login_token', ['id' => $item->id]) }}',
                success: function (res) {
                    if (res.hasOwnProperty('login_token')) {
                        $('input', $container).val(res.login_token);
                    }
                },
                beforeSend: function() {
                    loader.add($container);
                },
                complete: function() {
                    loader.remove($container);
                }
            });
        }

        $(document).ready(function() {
            let form = $('#clients_edit');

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
    @include('Frontend.Layouts.mt_wizard_buttons')
    <button type="button" class="btn btn-action" data-submit="modal">{!!trans('global.save')!!}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!!trans('global.cancel')!!}</button>
@stop
