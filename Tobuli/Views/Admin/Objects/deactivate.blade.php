@extends('Frontend.Layouts.modal')

@section('title')
    {{ trans('admin.inactivate_selected') }}
@stop

@section('body')
    {!! Form::open(['route' => ['admin.objects.set_active', 0], 'method' => 'POST']) !!}
    {!! Form::hidden('id[]', $id) !!}
    <div class="form-group">
        Are you sure you want to deactivate this device? It will stop receiving data.
    </div>
    {!! Form::close() !!}

    <script>
        function device_deactivate_modal_callback(res) {
            if (res && res.status) {
                setTimeout(function () {
                    window.location.reload();
                }, 600);
            }
        }
    </script>
@stop

@section('buttons')
    <button type="button" class="btn btn-danger" data-submit="modal">{{ trans('admin.confirm') }}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{{ trans('admin.cancel') }}</button>
@stop
