@extends('Admin.Layouts.default')

@section('content')
<div class="panel panel-default" id="table_{{ $section }}">

    <div class="panel-heading">
        <ul class="nav nav-tabs nav-icons pull-right">
            <li role="presentation" class="">
                <a href="javascript:" type="button" class="" data-modal="logs_config" data-url="{{ route("admin.logs.config.get") }}">
                    <i class="icon settings" title="{{ trans('front.settings') }}"></i>
                </a>
            </li>
        </ul>

        <div class="panel-title"><i class="icon logs"></i> {{ trans('admin.tracker_logs') }}</div>
    </div>

    <div style="padding: 10px 15px 0; text-align: right;">
        <button type="button" class="btn btn-default js-logs-delete" data-all="0">{{ trans('admin.delete_selected') }}</button>
        <button type="button" class="btn btn-danger js-logs-delete" data-all="1">Delete all logs</button>
    </div>

    <div class="panel-body" data-table>
        @include('Admin.'.ucfirst($section).'.table')
    </div>
</div>
@stop

@section('javascript')
<script>
    tables.set_config('table_{{ $section }}', {
        url:'{{ route("admin.{$section}.index") }}',
        delete_url:'{{ route("admin.{$section}.delete") }}'
    });

    $(document).on('click', '.js-logs-delete', function () {
        var all = $(this).data('all') == 1;
        var ids = $('#table_{{ $section }} tbody input[type="checkbox"]:checked').map(function () {
            return this.value;
        }).get();

        if (!all && !ids.length)
            return alert('Select at least one log file.');

        var question = all
            ? 'Delete ALL tracker log files on every page? This cannot be undone.'
            : 'Delete ' + ids.length + ' selected log file(s)? This cannot be undone.';

        if (!confirm(question))
            return;

        var $buttons = $('.js-logs-delete').prop('disabled', true);

        $.ajax({
            type: 'POST',
            dataType: 'json',
            url: '{{ route("admin.{$section}.delete") }}',
            data: all ? {_method: 'DELETE', all: 1} : {_method: 'DELETE', id: ids},
            success: function (res) {
                tables.items_arr['table_{{ $section }}'] = [];
                tables.get('table_{{ $section }}');
                alert(res.message);
            },
            error: handlerFailNotice,
            complete: function () {
                $buttons.prop('disabled', false);
            }
        });
    });
</script>
@stop