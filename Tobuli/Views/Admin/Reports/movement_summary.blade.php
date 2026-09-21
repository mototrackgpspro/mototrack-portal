@extends('admin::Layouts.default')

@section('styles')
    <style>
        #movement_summary_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #movement_summary_table .table-list th,
        #movement_summary_table .table-list td{
            padding-left:10px;
            padding-right:10px;
            text-align:center;
            font-size:12px;
        }
        #movement_summary_table .table-list th.first-col,
        #movement_summary_table .table-list td.first-col{
            text-align:left;
        }
        #movement_summary_table .panel-heading{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:10px;
        }
        #movement_summary_table .panel-form{
            float:none;
            margin-left:auto;
        }
        #movement_summary_table .table-list td.word-break{ word-break:break-word; white-space:normal; }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="movement_summary_table">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="fa fa-exchange"></i> Movement Summary Report
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#movement_summary_table_data',
                'filename'      => 'movement_summary_' . date('Y-m-d_H-i-s'),
                'title'         => 'Movement Summary Report',
            ])

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_movement_summary') }}">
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
                <table class="table table-list" id="movement_summary_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">Sl.</th>
                        <th>BST ID</th>
                        <th>VRN</th>
                        <th>Vehicle Name</th>
                        <th>Date</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Max Speed</th>
                        <th>Distance</th>
                        <th>Start Landmark</th>
                        <th>End Landmark</th>
                        <th>System Distance</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $row)
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td>{{ $row['bst_id'] }}</td>
                            <td>{{ $row['vrn'] }}</td>
                            <td>{{ $row['vehicle_name'] }}</td>
                            <td>{{ $row['date'] instanceof \Carbon\Carbon ? $row['date']->format('d M Y') : $row['date'] }}</td>
                            <td>{{ $row['start_time'] ? ($row['start_time'] instanceof \Carbon\Carbon ? $row['start_time']->format('d M Y H:i') : '-') : '-' }}</td>
                            <td>{{ $row['end_time'] ? ($row['end_time'] instanceof \Carbon\Carbon ? $row['end_time']->format('d M Y H:i') : '-') : '-' }}</td>
                            <td>{{ $row['max_speed'] }}</td>
                            <td>{{ $row['distance'] }}</td>
                            <td class="word-break">{{ $row['start_landmark'] }}</td>
                            <td class="word-break">{{ $row['end_landmark'] }}</td>
                            <td>{{ $row['system_distance'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="12">{!! trans('admin.no_data') !!}</td>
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
