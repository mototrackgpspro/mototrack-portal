@extends('admin::Layouts.default')

@section('styles')
    <style>
        #trip_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #trip_report_table .table-list th,
        #trip_report_table .table-list td{
            padding-left:10px;
            padding-right:10px;
            text-align:center;
        }
        #trip_report_table .table-list th.first-col,
        #trip_report_table .table-list td.first-col{
            text-align:left;
        }
        #trip_report_table .panel-heading{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:10px;
        }
        #trip_report_table .panel-form{
            float:none;
            margin-left:auto;
        }

        #trip_report_table_data.table-list td.word-break{ word-break:break-word; white-space:normal; }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="trip_report_table">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="fa fa-road"></i> Trip Report
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#trip_report_table_data',
                'filename'      => 'trip_report_' . date('Y-m-d_H-i-s'),
                'title'         => 'Trip Report',
            ])

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_trip') }}">
                <div class="form-group search">
                    {!! Form::text('search_phrase', request('search_phrase'), ['class' => 'form-control', 'placeholder' => 'Search vehicles']) !!}
                </div>
                <div class="form-group search">
                    <input type="text" id="device_search" list="device_list" class="form-control" autocomplete="off"
                           placeholder="Vehicle..."
                           value="{{ $selectedDevice ? $selectedDevice->name . ($selectedDevice->plate_number ? ' (' . $selectedDevice->plate_number . ')' : '') : '' }}">
                    <input type="hidden" name="device_id" id="device_id" value="{{ request('device_id') }}">
                    <datalist id="device_list">
                        @foreach ($devicesList as $deviceOption)
                            <option value="{{ $deviceOption->name }}{{ $deviceOption->plate_number ? ' (' . $deviceOption->plate_number . ')' : '' }}" data-device-id="{{ $deviceOption->id }}">ID: {{ $deviceOption->id }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="form-group search">
                    <input type="text" name="date" id="dt_date" class="form-control datepicker" autocomplete="off"
                           placeholder="Date..."
                           value="{{ $date }}">
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">Apply</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="trip_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">Sl.</th>
                        <th>Start Time</th>
                        <th>Stop Time</th>
                        <th>Duration</th>
                        <th>Distance (Km)</th>
                        <th>Speed (Km/H)</th>
                        <th>From</th>
                        <th>To</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $row)
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td>{{ $row['start_time'] }}</td>
                            <td>{{ $row['end_time'] }}</td>
                            <td>{{ $row['duration'] }}</td>
                            <td>{{ $row['distance'] }} Km</td>
                            <td>{{ $row['speed'] }} Km/H</td>
                            <td class="word-break">{{ $row['from'] }}</td>
                            <td class="word-break">{{ $row['to'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="8">{!! trans('admin.no_data') !!}</td>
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
