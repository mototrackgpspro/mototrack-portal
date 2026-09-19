@extends('admin::Layouts.default')

@section('styles')
    <style>
        #hourly_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #hourly_report_table .table-list th,
        #hourly_report_table .table-list td{
            padding-left:10px;
            padding-right:10px;
            text-align:center;
        }
        #hourly_report_table .table-list th.first-col,
        #hourly_report_table .table-list td.first-col{
            text-align:left;
        }
        #hourly_report_table .panel-heading{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:10px;
        }
        #hourly_report_table .panel-form{
            float:none;
            margin-left:auto;
        }
        #hourly_report_table .report-actions{
            white-space:nowrap;
        }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="hourly_report_table">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="icon fa fa-clock-o"></i> {{ trans('front.hourly_report') ?: 'Hourly Report' }}
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#hourly_report_table',
                'filename'      => 'hourly_report_' . date('Y-m-d_H-i-s'),
                'title'         => 'Hourly Report',
            ])

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_hourly') }}">
                <div class="form-group search">
                    {!! Form::text('search_phrase', request('search_phrase'), ['class' => 'form-control', 'placeholder' => trans('front.search_devices') ?: 'Search vehicles']) !!}
                </div>
                <div class="form-group search">
                    <input type="text" id="device_search" list="device_list" class="form-control" autocomplete="off"
                           placeholder="{{ trans('front.vehicle') ?: 'Vehicle' }}..."
                           value="{{ $selectedDevice ? $selectedDevice->name . ($selectedDevice->plate_number ? ' (' . $selectedDevice->plate_number . ')' : '') : '' }}">
                    <input type="hidden" name="device_id" id="device_id" value="{{ request('device_id') }}">
                    <datalist id="device_list">
                        @foreach ($devicesList as $deviceOption)
                            <option value="{{ $deviceOption->name }}{{ $deviceOption->plate_number ? ' (' . $deviceOption->plate_number . ')' : '' }}" data-device-id="{{ $deviceOption->id }}">ID: {{ $deviceOption->id }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="form-group search">
                    <input type="text" name="from" id="dt_from" class="form-control datetimepicker" autocomplete="off"
                           placeholder="{{ trans('front.from') ?: 'From' }}..."
                           value="{{ request('from', $from) }}">
                </div>
                <div class="form-group search">
                    <input type="text" name="to" id="dt_to" class="form-control datetimepicker" autocomplete="off"
                           placeholder="{{ trans('front.to') ?: 'To' }}..."
                           value="{{ request('to', $to) }}">
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">{{ trans('front.apply') ?: 'Apply' }}</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="hourly_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">SI.</th>
                        <th class="first-col">{{ trans('front.date') ?: 'Date' }}</th>
                        <th>{{ trans('front.distance') ?: 'Distance (km)' }}</th>
                        <th>{{ trans('front.hour_start') ?: 'Hour Start' }}</th>
                        <th>{{ trans('front.hour_end') ?: 'Hour End' }}</th>
                        <th>{{ trans('front.max_speed') ?: 'Max Speed' }}</th>
                        <th>{{ trans('front.min_speed') ?: 'Min Speed' }}</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $hourKey)
                        @php
                            $hourData = isset($hours[$hourKey]) ? $hours[$hourKey] : ['km' => 0, 'max' => 0, 'min' => 0];
                            $start    = \Carbon\Carbon::parse($hourKey);
                            $end      = $start->copy()->addHour();
                        @endphp
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td class="first-col">{{ $start->format('Y-m-d') }}</td>
                            <td>{{ number_format($hourData['km'], 2) }}</td>
                            <td>{{ $start->format('H:i') }}</td>
                            <td>{{ $end->format('H:i') }}</td>
                            <td>{{ number_format($hourData['max'], 2) }}</td>
                            <td>{{ number_format($hourData['min'], 2) }}</td>
                        </tr>
                    @empty
                        <tr class="">
                            <td class="no-data" colspan="7">{!! trans('admin.no_data') !!}</td>
                        </tr>
                    @endforelse
                    </tbody>

                    <tfoot>
                    <tr>
                        <td class="first-col" colspan="2"><strong>{{ trans('front.total') ?: 'Total' }}</strong></td>
                        <td><strong>{{ number_format($sumKm, 2) }}</strong></td>
                        <td colspan="4"></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="nav-pagination">
            {!! $items->render() !!}
        </div>
    </div>
@stop

@section('javascript')
    <script>
        $(function () {
            var $input    = $('#device_search');
            var $hidden   = $('#device_id');
            var list      = document.getElementById('device_list');
            var previous  = $hidden.val();

            $input.data('label', $input.val());

            $input.on('change', function () {
                var value = $input.val().trim();
                var id    = '';

                if (value) {
                    var matched = false;

                    if (list) {
                        for (var i = 0; i < list.options.length; i++) {
                            if (list.options[i].value === value) {
                                id      = list.options[i].getAttribute('data-device-id') || '';
                                matched = true;
                                break;
                            }
                        }
                    }

                    if (!matched) {
                        $input.val($input.data('label'));
                        return;
                    }
                }

                if (id !== previous) {
                    previous = id;
                    $hidden.val(id).closest('form').submit();
                }
            });

            $input.closest('form').on('submit', function () {
                if (!$input.val().trim()) {
                    $hidden.val('');
                }
            });
        });
    </script>
@stop
