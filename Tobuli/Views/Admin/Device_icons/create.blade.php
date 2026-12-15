@extends('Admin.Layouts.modal')

@section('title')
    {{ trans('global.add') }}
@stop

@section('body')
    {!! Form::open(['route' => 'admin.device_icons.store', 'method' => 'POST', 'id' => 'create_icon_form']) !!}

    <div class="form-group">
        <div class="checkbox">
            {!! Form::checkbox('by_status', 1) !!}
            {!! Form::label('by_status', trans('validation.attributes.by_status')) !!}
        </div>
    </div>

    <div class="form-group">
        {!! Form::label('type', trans('validation.attributes.type').'*:') !!}
        {!! Form::select('type', $types, null, ['class' => 'form-control']) !!}
    </div>

    <div class="form-group" id="icon">
        {!! Form::label('file', trans('validation.attributes.file').'*:') !!}
        {{-- MotoTrack: pick several images at once; each one is saved as its own icon --}}
        <input type="file" name="file[]" class="form-control" multiple accept="image/png,image/jpeg,image/gif">
        <small class="help-block" style="margin-bottom:0">You can select multiple images (PNG, JPG, GIF). Each image becomes a separate icon.</small>
        <div id="icon_preview" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px"></div>
    </div>

    <div class="form-group by-status-file" hidden>
        {!! Form::label('online', trans('validation.attributes.icon_status_online').'*:') !!}
        {!! Form::file('online', ['class' => 'form-control']) !!}
    </div>

    <div class="form-group by-status-file" hidden>
        {!! Form::label('ack', trans('validation.attributes.icon_status_ack').'*:') !!}
        {!! Form::file('ack', ['class' => 'form-control']) !!}
    </div>

    <div class="form-group by-status-file" hidden>
        {!! Form::label('engine', trans('validation.attributes.icon_status_engine').'*:') !!}
        {!! Form::file('engine', ['class' => 'form-control']) !!}
    </div>

    <div class="form-group by-status-file" hidden>
        {!! Form::label('offline', trans('validation.attributes.icon_status_offline').'*:') !!}
        {!! Form::file('offline', ['class' => 'form-control']) !!}
    </div>

    {!! Form::close() !!}

    <script>
        $(document).ready(function () {
            // MotoTrack: show thumbnails of the selected images
            $('input[name="file[]"]').on('change', function () {
                var $p = $('#icon_preview').empty();
                $.each(this.files || [], function (i, f) {
                    var url = window.URL ? URL.createObjectURL(f) : '';
                    $p.append(
                        $('<div style="text-align:center;width:72px;font-size:11px;word-break:break-all">')
                            .append($('<img style="max-width:64px;max-height:64px;display:block;margin:0 auto 2px">').attr('src', url))
                            .append($('<span>').text(f.name))
                    );
                });
            });

            $('input[name="by_status"]').change(function (e) {
                if (e.target.checked) {
                    $('#icon').hide();
                    $('input[name="file[]"]').val('');
                    $('#icon_preview').empty();

                    $('.by-status-file').each(function () {
                        $(this).show();
                    });
                } else {
                    $('.by-status-file').each(function () {
                        $(this).hide();
                        $(this).find('input').val('');
                    });

                    $('#icon').show();
                }
            });
        });
    </script>
@stop

@section('footer')
    <button type="button" class="btn btn-action update_with_files">{{ trans('global.save') }}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{{ trans('global.cancel') }}</button>
@stop