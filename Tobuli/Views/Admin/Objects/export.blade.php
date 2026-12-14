@extends('Admin.Layouts.modal')

@section('title')
    <i class="fa fa-download"></i> {{ trans('front.export') }}
@stop

@section('body')
    {!! Form::open(['route' => 'admin.objects.export', 'method' => 'POST', 'id' => 'objects_export']) !!}

    <div class="form-group">
        {!! Form::label('format', trans('validation.attributes.format')) !!}
        {!! Form::select('format', $formats, null, ['class' => 'form-control']) !!}
    </div>

    <div class="form-group">
        {!! Form::label('fields', trans('validation.attributes.fields').'*:') !!}
        {!! Form::select('fields[]', $fields, null, ['class' => 'form-control multiexpand half', 'multiple' => 'multiple', 'data-live-search' => 'true', 'data-actions-box' => 'true']) !!}
    </div>

    {!! Form::close() !!}

    <script>
        // MotoTrack: send the Devices list's current search and filters with the export, so only the
        // vehicles shown in the list are exported (filter_active comes from the page address, e.g. dashboard cards)
        function mtObjectsExportSubmit() {
            var $form = $('#objects_export');
            $form.find('input.mt-export-filter').remove();

            function add(name, value) {
                if (!name || value === null || value === undefined || value === '') return;
                if ($form.find('input.mt-export-filter[name="' + name + '"]').length) return;
                $form.append($('<input type="hidden" class="mt-export-filter">').attr('name', name).val(value));
            }

            $('.panel-form [data-filter="true"]').each(function () {
                add(this.name, $(this).val());
            });

            var params = new URLSearchParams(window.location.search);
            ['search_phrase', 'filter_active', 'filter_plate', 'filter_status',
             'filter_expiry_from', 'filter_expiry_to', 'filter_user'].forEach(function (name) {
                if (!$('.panel-form [name="' + name + '"]').length) add(name, params.get(name));
            });

            $form.submit();
        }
    </script>
@stop

@section('footer')
    <button type="button" class="btn btn-action" onclick="mtObjectsExportSubmit();"
            data-dismiss="modal">{{ trans('front.export') }}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{{ trans('global.cancel') }}</button>
@stop