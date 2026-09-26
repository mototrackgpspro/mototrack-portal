@extends('admin::Layouts.default')

@section('styles')
    <style>
        #speed_report_table .panel-heading .top-row{
            display:flex;
            align-items:center;
            justify-content:space-between;
            margin-bottom:8px;
        }
        #speed_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #speed_report_table .table-list th,
        #speed_report_table .table-list td{
            padding-left:10px;
            padding-right:10px;
            text-align:center;
        }
        #speed_report_table .table-list th.first-col,
        #speed_report_table .table-list td.first-col{
            text-align:left;
        }
        #speed_report_table .panel-form{
            width:100%;
        }
        #speed_chart_container{
            position:relative;
            width:100%;
            max-height:400px;
            margin-bottom:20px;
            padding:15px;
            background:#fff;
            border:1px solid #e8e8e8;
            border-radius:4px;
        }
        #speed_chart{
            width:100%;
            max-height:370px;
        }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="speed_report_table">

        <div class="panel-heading">
            <div class="top-row">
                <div class="panel-title">
                    <i class="fa fa-tachometer"></i> Speed Report
                </div>

                @include('admin::Layouts.partials.table_print_export', [
                    'tableSelector' => '#speed_report_table_data',
                    'filename'      => 'speed_report_' . date('Y-m-d_H-i-s'),
                    'title'         => 'Speed Report',
                ])
            </div>

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_speed') }}">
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
                    <input type="text" name="from_time" class="form-control" autocomplete="off"
                           placeholder="From..."
                           value="{{ $fromTime }}">
                </div>
                <div class="form-group search">
                    <input type="text" name="to_time" class="form-control" autocomplete="off"
                           placeholder="To..."
                           value="{{ $toTime }}">
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">Apply</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div id="speed_chart_container">
                <canvas id="speed_chart"></canvas>
            </div>

            <div class="table-responsive">
                <table class="table table-list" id="speed_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">Sl.</th>
                        <th class="first-col">Time</th>
                        <th>Max Speed (km/h)</th>
                        <th>Avg Speed (km/h)</th>
                        <th>Min Speed (km/h)</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $row)
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td class="first-col">{{ $row['time'] }}</td>
                            <td>{{ number_format($row['max'], 2) }}</td>
                            <td>{{ number_format($row['avg'], 2) }}</td>
                            <td>{{ number_format($row['min'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="5">{!! trans('admin.no_data') !!}</td>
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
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

            var chartLabels = {!! json_encode($chartData['labels']) !!};
            var chartMax    = {!! json_encode($chartData['max']) !!};
            var chartAvg    = {!! json_encode($chartData['avg']) !!};
            var chartMin    = {!! json_encode($chartData['min']) !!};

            if (chartLabels.length > 0) {
                var ctx = document.getElementById('speed_chart').getContext('2d');
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: chartLabels,
                        datasets: [
                            {
                                label: 'Maximum',
                                data: chartMax,
                                borderColor: '#e74c3c',
                                backgroundColor: 'rgba(231,76,60,0.1)',
                                borderWidth: 2,
                                pointRadius: 2,
                                fill: false,
                                tension: 0.3
                            },
                            {
                                label: 'Average',
                                data: chartAvg,
                                borderColor: '#3498db',
                                backgroundColor: 'rgba(52,152,219,0.1)',
                                borderWidth: 2,
                                pointRadius: 2,
                                fill: false,
                                tension: 0.3
                            },
                            {
                                label: 'Minimum',
                                data: chartMin,
                                borderColor: '#2ecc71',
                                backgroundColor: 'rgba(46,204,113,0.1)',
                                borderWidth: 2,
                                pointRadius: 2,
                                fill: false,
                                tension: 0.3
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: {
                                    usePointStyle: true,
                                    padding: 20,
                                    font: { size: 13 }
                                }
                            }
                        },
                        scales: {
                            x: {
                                title: { display: true, text: 'Time', font: { size: 13 } },
                                ticks: { maxTicksLimit: 20, font: { size: 11 } }
                            },
                            y: {
                                title: { display: true, text: 'Speed (km/h)', font: { size: 13 } },
                                beginAtZero: true,
                                ticks: { font: { size: 11 } }
                            }
                        },
                        interaction: {
                            intersect: false,
                            mode: 'index'
                        }
                    }
                });
            }
        });
    </script>
@stop
