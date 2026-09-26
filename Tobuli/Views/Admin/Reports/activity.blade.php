@extends('admin::Layouts.default')

@section('styles')
    <style>
        #activity_report_table .panel-heading .top-row{
            display:flex;
            align-items:center;
            justify-content:space-between;
            margin-bottom:8px;
        }
        #activity_report_table .panel-form{
            width:100%;
        }
        #activity_report_table .filter-form{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:6px;
        }
        #activity_report_table .filter-form .form-group{
            margin-bottom:0;
        }
        #activity_report_table .filter-form .form-group label{
            font-size:11px;
            margin-bottom:1px;
            display:block;
        }
        #activity_report_table .filter-form .form-control{
            height:30px;
            padding:4px 8px;
            font-size:12px;
        }
        #activity_report_table .filter-form .btn{
            margin-top:18px;
        }
        #activity_report_table .table-list th,
        #activity_report_table .table-list td{
            padding:6px 8px;
            text-align:center;
            font-size:12px;
            white-space:nowrap;
        }
        #activity_report_table_data.table-list td.word-break{ word-break:break-word; white-space:normal; }
        #activity_report_table .table-list th.first-col,
        #activity_report_table .table-list td.first-col{
            text-align:left;
        }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="activity_report_table">

        <div class="panel-heading">
            <div class="top-row">
                <div class="panel-title">
                    <i class="fa fa-bar-chart"></i> Vehicle Activity Report
                </div>

                @include('admin::Layouts.partials.table_print_export', [
                    'tableSelector' => '#activity_report_table_data',
                    'filename'      => 'vehicle_activity_' . date('Y-m-d_H-i-s'),
                    'title'         => 'Vehicle Activity Report',
                ])
            </div>

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_activity') }}">
                <div class="filter-form">
                    <div class="form-group">
                        <label>Vehicle Search</label>
                        <input type="text" name="search_phrase" value="{{ $search }}" class="form-control" placeholder="Name / Plate">
                    </div>
                    <div class="form-group">
                        <label>Min Distance (KM)</label>
                        <input type="number" name="min_distance" value="{{ $minDist }}" class="form-control" placeholder="0" step="0.1" min="0">
                    </div>
                    <div class="form-group">
                        <label>From Date</label>
                        <input type="date" name="from_date" value="{{ $fromDate }}" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>To Date</label>
                        <input type="date" name="to_date" value="{{ $toDate }}" class="form-control">
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-sm btn-main">Apply</button>
                    </div>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="activity_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">Sl.</th>
                        <th>Customer</th>
                        <th>BSTID</th>
                        <th>VRN</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Duration</th>
                        <th>Distance</th>
                        <th>Overspeed</th>
                        <th>Trips</th>
                        <th>Trip Duration</th>
                        <th>Earliest Landmark</th>
                        <th>Latest Landmark</th>
                        <th>Last Seen</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $row)
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td>{{ $row['customer'] }}</td>
                            <td>{{ $row['bstid'] }}</td>
                            <td>{{ $row['vrn'] }}</td>
                            <td>{{ $row['start_time'] }}</td>
                            <td>{{ $row['end_time'] }}</td>
                            <td>{{ $row['duration'] }}</td>
                            <td>{{ $row['distance'] }}</td>
                            <td>{{ $row['overspeed'] }}</td>
                            <td>{{ $row['trips'] }}</td>
                            <td>{{ $row['trip_duration'] }}</td>
                            <td class="word-break">{{ $row['earliest_landmark'] }}</td>
                            <td class="word-break">{{ $row['latest_landmark'] }}</td>
                            <td>{{ $row['last_seen'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="14">{!! trans('admin.no_data') !!}</td>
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
            var previous  = $hidden ? $hidden.val() : '';

            if ($input.length) {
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
            }
        });
    </script>
@stop