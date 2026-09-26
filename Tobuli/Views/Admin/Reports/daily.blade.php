@extends('admin::Layouts.default')

@section('styles')
    <style>
        #daily_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #daily_report_table .table-list th,
        #daily_report_table .table-list td{
            padding-left:10px;
            padding-right:10px;
            text-align:center;
        }
        #daily_report_table .table-list th.first-col,
        #daily_report_table .table-list td.first-col{
            text-align:left;
        }
        #daily_report_table .panel-heading{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:10px;
        }
        #daily_report_table .panel-form{
            float:none;
            margin-left:auto;
        }
        #daily_report_table .report-actions{
            white-space:nowrap;
        }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="daily_report_table">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="fa fa-calendar"></i> {{ trans('front.daily_report') ?: 'Daily Report' }}
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#daily_report_table_data',
                'filename'      => 'daily_report_' . date('Y-m-d_H-i-s'),
                'title'         => trans('front.daily_report') ?: 'Daily Report',
            ])

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_daily') }}">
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
                    <select name="month" class="form-control">
                        @foreach ($months as $m)
                            <option value="{{ $m['value'] }}" {{ $month === $m['value'] ? 'selected' : '' }}>{{ $m['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">{{ trans('front.apply') ?: 'Apply' }}</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="daily_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">Sl.</th>
                        <th>{{ trans('front.date') ?: 'Date' }}</th>
                        <th>{{ trans('front.distance_km') ?: 'Distance (km)' }}</th>
                        <th>{{ trans('front.start_time') ?: 'Start Time' }}</th>
                        <th>{{ trans('front.end_time') ?: 'End Time' }}</th>
                        <th>{{ trans('front.duration') ?: 'Duration' }}</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $row)
                        @php
                            $h = (int) floor($row['duration'] / 3600);
                            $m = (int) floor(($row['duration'] % 3600) / 60);
                            $s = (int) ($row['duration'] % 60);
                            $dur = sprintf('%02d:%02d:%02d', $h, $m, $s);
                        @endphp
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td>{{ $row['date']->format('d M, Y') }}</td>
                            <td>{{ number_format($row['km'], 2) }}</td>
                            <td>{{ $row['start_time']->format('h:i:s A') }}</td>
                            <td>{{ $row['end_time']->format('h:i:s A') }}</td>
                            <td>{{ $dur }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="6">{!! trans('admin.no_data') !!}</td>
                        </tr>
                    @endforelse
                    </tbody>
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
