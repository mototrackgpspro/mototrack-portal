@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon devices"></i> {{ trans('front.device_configuration') }}
@stop

@section('body')
{!!Form::open(['id' => 'device_config_form','route' => 'device_config.configure', 'method' => 'POST'])!!}
    <div class="mt-section">
        <div class="mt-section-head">
            <span class="mt-section-icon"><i class="fa fa-commenting-o"></i></span>
            <div>
                <div class="mt-section-title">Activation command</div>
                <div class="mt-section-sub">Sends the setup commands by SMS to the device's SIM number</div>
            </div>
        </div>
        @include('Frontend.DeviceConfig.form')
    </div>
{!!Form::close()!!}
@stop

@section('buttons')
    <button type="button" class="btn btn-action update">{!!trans('front.configure')!!}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!!trans('global.cancel')!!}</button>
@stop
