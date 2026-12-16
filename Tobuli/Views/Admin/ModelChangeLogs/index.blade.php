@extends('admin::Layouts.default')

@section('content')
    <div class="panel panel-default" id="table_model_changes">

        <input type="hidden" name="sorting[sort_by]" value="{{ $items->sorting['sort_by'] }}" data-filter>
        <input type="hidden" name="sorting[sort]" value="{{ $items->sorting['sort'] }}" data-filter>

        <div class="panel-heading">
            <ul class="nav nav-tabs nav-icons pull-right">
                <li role="presentation" class="">
                    <a href="javascript:" type="button" id="csv_export">
                        <i class="fa fa-download" title="{{ trans('front.export_csv') }}"></i>
                    </a>
                </li>
                <li role="presentation" class="">
                    <a href="javascript:" type="button" id="logs_delete_open" title="Delete logs by date" aria-label="Delete logs by date">
                        <i class="fa fa-trash" style="color:#e11d2e"></i>
                    </a>
                </li>
            </ul>

            <div class="panel-title">{{ trans('admin.model_change_logs') }}</div>

            <div class="panel-form">
                <div class="form-group">
                    {!! Form::text('search_phrase', null, [
                            'class' => 'form-control',
                            'placeholder' => trans('admin.search_it'),
                            'data-filter' => 'true']) !!}
                </div>
                <div class="form-group" style="width: 160px">
                    {!! Form::select('search_causer', [], $items->sorting['causer'] ?? null, [
                            'class' => 'form-control',
                            'title' => trans('global.user'),
                            'data-live-search' => 'true',
                            'data-actions-box' => 'true',
                            'data-ajax' => route('devices.users.index'),
                            'data-filter' => 'true']) !!}
                </div>
                <div class="form-group">
                    {!! Form::select('search_subject_type', $subjectTypes, $input['search_subject_type'] ?? null, [
                            'class' => 'form-control',
                            'title' => trans('front.type'),
                            'data-filter' => 'true']) !!}
                </div>
                <div class="form-group" style="width: 160px">
                    {!! Form::select('search_zone', $regions, $input['search_zone'] ?? null, [
                            'class' => 'form-control',
                            'title' => 'Zone',
                            'data-live-search' => 'true',
                            'data-filter' => 'true']) !!}
                </div>
                <div class="form-group">
                    {!! Form::select('search_descriptions[]', $descriptions, $items->sorting['descriptions'] ?? null, [
                            'class' => 'form-control',
                            'multiple' => 'multiple',
                            'title' => trans('front.action'),
                            'data-filter' => 'true']) !!}
                </div>
                <div class="form-group">
                    {!! Form::text('search_date_from', null, [
                            'class' => 'form-control datetimepicker',
                            'data-filter' => 'true',
                            'placeholder' => trans('validation.attributes.date_from'),
                            'data-date-clear-btn' => 'true']) !!}
                </div>
                <div class="form-group">
                    {!! Form::text('search_date_to', null, [
                            'class' => 'form-control datetimepicker',
                            'data-filter' => 'true',
                            'placeholder' => trans('validation.attributes.date_to'),
                            'data-date-clear-btn' => 'true']) !!}
                </div>
                @if(!empty($items->sorting['subjects']))
                    <div class="form-group">
                        <div class="btn-group">
                            {!! Form::search('search_subjects', $items->sorting['subjects'], [
                                    'id' => 'search_subjects',
                                    'class' => 'form-control',
                                    'readonly' => 'readonly',
                                ]) !!}
                            <span id="search_subjects_clear" class="fa fa-times"></span>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="panel-body" data-table>
            @include('admin::ModelChangeLogs.table')
        </div>
    </div>

    <div class="modal fade" id="logs_delete_modal" tabindex="-1" role="dialog" aria-labelledby="logs_delete_title">
        <div class="modal-dialog" role="document" style="max-width:440px">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="logs_delete_title">Delete activity logs</h4>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="logs_delete_from">From date</label>
                        <input type="date" class="form-control" id="logs_delete_from">
                    </div>
                    <div class="form-group">
                        <label for="logs_delete_to">To date</label>
                        <input type="date" class="form-control" id="logs_delete_to">
                    </div>
                    <p class="text-muted" style="font-size:12px">Both days are included. All logs in these dates are deleted, whatever user, type or zone is selected in the filters.</p>
                    <div class="alert" id="logs_delete_msg" role="alert" style="display:none;margin:12px 0 0"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="logs_delete_btn">Continue</button>
                </div>
            </div>
        </div>
    </div>
@stop

@section('styles')
    <style>
        #search_subjects {
            width: 200px;
        }

        #search_subjects_clear {
            position: absolute;
            right: 5px;
            top: 0;
            bottom: 0;
            height: 14px;
            margin: auto;
            font-size: 14px;
            cursor: pointer;
            color: #ccc;
        }
    </style>
@stop

@section('javascript')
    <script>
        tables.set_config('table_model_changes', {
            url: '{{ request()->fullUrl() }}'
        });

        $("#search_subjects_clear").click(function() {
            let subjects = $("#search_subjects");

            if (!subjects.val()) {
                return;
            }

            subjects.val('');

            window.location.href = '{!! route('admin.model_change_logs.index') !!}';
        });

        (function () {
            var $modal = $('#logs_delete_modal'), $btn = $('#logs_delete_btn'), $msg = $('#logs_delete_msg');
            var $from = $('#logs_delete_from'), $to = $('#logs_delete_to');
            var confirmed = false, request = null;

            function reset() {
                if (request) request.abort();
                confirmed = false;
                $btn.text('Continue').prop('disabled', false);
                $msg.hide();
            }
            function say(type, text) {
                $msg.attr('class', 'alert alert-' + type).text(text).show();
            }

            $('#logs_delete_open').on('click', function () {
                $from.val(($('[name=search_date_from]').val() || '').substr(0, 10));
                $to.val(($('[name=search_date_to]').val() || '').substr(0, 10));
                reset();
                $modal.appendTo('body').modal('show');
            });

            // any change of dates asks for the confirmation again
            $from.add($to).on('input change', reset);

            $btn.on('click', function () {
                if (!$from.val() || !$to.val()) return say('warning', 'Please select both dates.');
                if ($from.val() > $to.val()) return say('warning', '"From date" must be before "To date".');

                $btn.prop('disabled', true);
                request = $.ajax({
                    url: {!! json_encode(route('admin.model_change_logs.destroy')) !!},
                    type: 'POST',
                    dataType: 'json',
                    headers: {'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content')},
                    data: {date_from: $from.val(), date_to: $to.val(), confirm: confirmed ? 1 : 0}
                }).done(function (res) {
                    if (confirmed) {
                        say('success', res.deleted + ' logs deleted.');
                        return setTimeout(function () { window.location.reload(); }, 900);
                    }
                    if (!res.count) {
                        $btn.prop('disabled', false);
                        return say('info', 'There are no logs in these dates.');
                    }
                    confirmed = true;
                    $btn.prop('disabled', false).text('Yes, delete ' + res.count + ' logs');
                    say('danger', 'Are you sure? ' + res.count + ' activity logs from ' + $from.val() + ' to ' + $to.val() + ' will be permanently deleted. This cannot be undone.');
                }).fail(function (xhr, status) {
                    if (status === 'abort') return;
                    $btn.prop('disabled', false);
                    say('danger', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not complete the request. Refresh the page and try again.');
                });
            });
        })();

        $('#csv_export').click(function (e) {
            e.preventDefault();

            let queryParams = '';

            $('input[data-filter], select[data-filter]').each(function () {
                let value = $(this).val();
                let name = $(this).attr("name");

                if (name.startsWith('sorting')) {
                    return;
                }

                if (Array.isArray(value)) {
                    value.forEach(item => queryParams += '&' + name + '=' + item);
                } else {
                    queryParams += '&' + name + '=' + value;
                }
            });

            @if ($searchSubjects = request('search_subjects'))
                queryParams += '&search_subjects[]={!! implode('&search_subjects[]=', $searchSubjects) !!}';
            @endif

            window.location.href = "{!! route('admin.model_change_logs.export') !!}?" + queryParams;
        })
    </script>
@stop