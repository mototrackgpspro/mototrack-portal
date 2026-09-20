@extends('admin::Layouts.default')

@section('styles')
    <style>
        #objects_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #objects_report_table .table-list th,
        #objects_report_table .table-list td{
            padding-left:10px;
            padding-right:10px;
            text-align:center;
        }
        #objects_report_table .table-list th.first-col,
        #objects_report_table .table-list td.first-col{
            text-align:left;
        }
        #objects_report_table .panel-heading{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:10px;
        }
        #objects_report_table .panel-form{
            float:none;
            margin-left:auto;
        }
        #objects_report_table .report-actions{
            white-space:nowrap;
        }
        #objects_report_table .object-summary{
            padding:20px 15px;
            background:#fff;
            border-top:1px solid #eee;
            margin-top:0;
        }
        #objects_report_table .object-summary h4{
            margin:0 0 15px;
            font-size:15px;
            color:#333;
            font-weight:600;
        }
        #objects_report_table .stats-cards{
            display:flex;
            gap:15px;
            flex-wrap:wrap;
        }
        #objects_report_table .stat-card{
            flex:1;
            min-width:160px;
            padding:18px 20px;
            border-radius:8px;
            color:#fff;
            text-align:center;
            box-shadow:0 2px 8px rgba(0,0,0,0.12);
        }
        #objects_report_table .stat-card .stat-label{
            font-size:12px;
            text-transform:uppercase;
            letter-spacing:1px;
            opacity:0.9;
            margin-bottom:6px;
        }
        #objects_report_table .stat-card .stat-value{
            font-size:22px;
            font-weight:700;
            letter-spacing:0.5px;
        }
        #objects_report_table .stat-card.card-off{
            background:linear-gradient(135deg,#e74c3c,#c0392b);
        }
        #objects_report_table .stat-card.card-on{
            background:linear-gradient(135deg,#2ecc71,#27ae60);
        }
        #objects_report_table .stat-card.card-idle{
            background:linear-gradient(135deg,#f1c40f,#e67e22);
        }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="objects_report_table">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="fa fa-list-alt"></i> {{ trans('front.objects_status') ?: 'Objects Status' }}
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#objects_report_table_data',
                'filename'      => 'objects_status_' . date('Y-m-d_H-i-s'),
                'title'         => trans('front.objects_status') ?: 'Objects Status',
            ])

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_objects') }}">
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
                    <input type="text" name="date" id="dt_date" class="form-control datepicker" autocomplete="off"
                           placeholder="{{ trans('front.date') ?: 'Date' }}..."
                           value="{{ $date }}">
                </div>
                <div class="form-group search">
                    <select name="status" class="form-control">
                        <option value="">All Status</option>
                        <option value="on" {{ request('status') === 'on' ? 'selected' : '' }}>On</option>
                        <option value="off" {{ request('status') === 'off' ? 'selected' : '' }}>Off</option>
                        <option value="idle" {{ request('status') === 'idle' ? 'selected' : '' }}>Idle</option>
                    </select>
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">{{ trans('front.apply') ?: 'Apply' }}</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            @if($selectedDevice)
            <div class="object-summary">
                <h4>{{ $selectedDevice->name }}{{ $selectedDevice->plate_number ? ' (' . $selectedDevice->plate_number . ')' : '' }}</h4>
                <div class="stats-cards">
                    <div class="stat-card card-off">
                        <div class="stat-label">{{ trans('front.off') ?: 'Off' }}</div>
                        <div class="stat-value">{{ $totals['off'] }}</div>
                    </div>
                    <div class="stat-card card-on">
                        <div class="stat-label">{{ trans('front.on') ?: 'On' }}</div>
                        <div class="stat-value">{{ $totals['on'] }}</div>
                    </div>
                    <div class="stat-card card-idle">
                        <div class="stat-label">{{ trans('front.idle') ?: 'Idle' }}</div>
                        <div class="stat-value">{{ $totals['idle'] }}</div>
                    </div>
                </div>
            </div>
            @endif

            <div class="table-responsive" style="margin-top:15px;">
                <table class="table table-list" id="objects_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">SI.</th>
                        <th>{{ trans('front.status') ?: 'Status' }}</th>
                        <th class="first-col">{{ trans('front.vehicle') ?: 'Vehicle' }}</th>
                        <th>{{ trans('front.from') ?: 'From' }}</th>
                        <th>{{ trans('front.to') ?: 'To' }}</th>
                        <th>{{ trans('front.duration') ?: 'Duration' }}</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $seg)
                        @php
                            $h = (int) floor($seg['duration'] / 3600);
                            $m = (int) floor(($seg['duration'] % 3600) / 60);
                            $s = (int) ($seg['duration'] % 60);
                            $dur = sprintf('%02d:%02d:%02d', $h, $m, $s);
                        @endphp
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td>{{ $seg['status'] }}</td>
                            <td class="first-col">{{ $selectedDevice->name }}{{ $selectedDevice->plate_number ? ' (' . $selectedDevice->plate_number . ')' : '' }}</td>
                            <td>{{ $seg['from']->format('d M Y') }}<br>{{ $seg['from']->format('h:i:s a') }}</td>
                            <td>{{ $seg['to']->format('d M Y') }}<br>{{ $seg['to']->format('h:i:s a') }}</td>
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
