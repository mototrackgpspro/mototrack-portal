<div id="device-config-fields">
    <div class="alert alert-success hidden">
        {{ trans('global.success') }}
    </div>

    <div class="alert alert-danger hidden">
        Error
    </div>
    <div class="row no-padding">
        <div class="col-xs-12">
            @if($showDeviceSelect ?? true)
            <div class="form-group">
                {!! Form::label('device_id', trans('global.device'), ['class' => 'required']) !!}
                {!! Form::select('device_id', $devices, $device_id ?? null, ['class' => 'form-control', 'data-live-search' => 'true']) !!}
            </div>
            @endif
            <div class="form-group">
                {!! Form::label('config_id', trans('validation.attributes.brand'), ['class' => 'required']) !!}
                {!! Form::select('config_id', $device_configs, $default_config_id ?? null, ['class' => 'form-control', 'data-live-search' => 'true']) !!}
                <small>{{ trans('front.device_config_disclaimer') }}</small>
            </div>
            @if($apnOptional ?? false)
            {{-- MotoTrack: the APN SMS is optional when a device is added (most SIMs already have internet);
                 only sent when this box is ticked --}}
            <div class="form-group" style="margin-bottom:8px">
                <input type="hidden" name="send_apn" value="0">
                <div class="checkbox-inline">
                    {!! Form::checkbox('send_apn', 1, false, ['id' => 'mt-send-apn']) !!}
                    {!! Form::label('mt-send-apn', 'Also send APN SMS (internet settings for the SIM)') !!}
                </div>
            </div>
            <div id="mt-apn-fields" style="display:none">
            @endif
            <div class="form-group">
                {!! Form::label('apn_config', trans('front.apn_configuration'), ['class' => 'required']) !!}
                {!! Form::select('apn_config', $apn_configs, $default_apn_id ?? null, ['class' => 'form-control', 'data-live-search' => 'true']) !!}
            </div>
            <div class="form-group">
                {!!Form::label('apn_name', trans('validation.attributes.apn_name'), ['class' => 'required'])!!}
                {!!Form::text('apn_name', null, ['class' => 'form-control'])!!}
            </div>
            <div class="row">
                <div class="form-group col-xs-12 col-md-6">
                    {!!Form::label('apn_username', trans('validation.attributes.apn_username'))!!}
                    {!!Form::text('apn_username', null, ['class' => 'form-control'])!!}
                </div>
                <div class="form-group col-xs-12 col-md-6">
                    {!!Form::label('apn_password', trans('validation.attributes.apn_password'))!!}
                    {!!Form::text('apn_password', null, ['class' => 'form-control'])!!}
                </div>
            </div>
            @if($apnOptional ?? false)
            </div>
            @endif
        </div>
    </div>
</div>

<script>
    function device_config_modal_callback(res) {
        var wrapper = $('#device_config');
        var alert = null;

        if (typeof res.error != 'undefined') {
            alert = wrapper.find('.alert-danger');
        } else {
            alert = wrapper.find('.alert-success');
        }

        if ($(alert).hasClass('hidden')) {
            $(alert).removeClass('hidden');
        }

        $(alert).slideDown(600);

        setTimeout(function() {
            wrapper.find('.alert').slideUp(800);
        }, 3000);
    }

    $('#device-config-fields #apn_config').on('change', function() {
        var id = $(this).find('option:selected').val();
        var container = $('#device-config-fields');

        $.ajax({
            type: 'GET',
            dataType: 'json',
            url: ((window.app && app.urls && app.urls.deviceConfigApnData) || '{{ route('device_config.get_apn_data') }}/') + id,
            beforeSend: function () {
                loader.add(container.closest('.modal-content'));
            },
            success: function(res) {
                if (res.success !== undefined) {
                    fillApnData(res.success, container);
                }
            },
            complete: function () {
                loader.remove(container.closest('.modal-content'));
            }
        });
    }).change();

    $('#device-config-fields #mt-send-apn').on('change', function () {
        $('#device-config-fields #mt-apn-fields').toggle(this.checked);
    });

    function fillApnData(data, container) {
        container.find('#apn_name').val(data.apn_name);
        container.find('#apn_username').val(data.apn_username);
        container.find('#apn_password').val(data.apn_password);
    }
</script>
