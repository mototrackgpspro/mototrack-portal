@extends('admin::Layouts.default')

@section('styles')
    <style>
        #lastlocation_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #lastlocation_report_table .table-list th,
        #lastlocation_report_table .table-list td{
            padding-left:8px;
            padding-right:8px;
            text-align:center;
            font-size:12px;
        }
        #lastlocation_report_table .table-list th.first-col,
        #lastlocation_report_table .table-list td.first-col{
            text-align:left;
        }
        #lastlocation_report_table .panel-heading{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:10px;
        }
        #lastlocation_report_table .panel-form{
            float:none;
            margin-left:auto;
        }
        .status-badge{
            display:inline-block;
            padding:3px 8px;
            border-radius:3px;
            font-size:11px;
            font-weight:bold;
            color:#fff;
            text-transform:uppercase;
        }
        .status-online{ background:#27ae60; }
        .status-offline{ background:#95a5a6; }
        .status-ack{ background:#f39c12; }
        .status-engine{ background:#3498db; }
        .status-blocked{ background:#e74c3c; }
        #lastlocation_report_table_data.table-list td.word-break{ word-break:break-word; white-space:normal; }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="lastlocation_report_table">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="fa fa-map-marker"></i> Vehicle Last Location Report
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#lastlocation_report_table_data',
                'filename'      => 'vehicle_last_location_' . date('Y-m-d_H-i-s'),
                'title'         => 'Vehicle Last Location Report',
            ])

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_lastlocation') }}">
                <div class="form-group search">
                    {!! Form::text('search_phrase', request('search_phrase'), ['class' => 'form-control', 'placeholder' => 'Search vehicles']) !!}
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">Apply</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="lastlocation_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">Sl.</th>
                        <th class="first-col">Vehicle</th>
                        <th>Customer (Subadmin)</th>
                        <th>Model</th>
                        <th>Chassis No.</th>
                        <th>Installation</th>
                        <th>Last Status</th>
                        <th>Last Location Time</th>
                        <th>Nearby Landmark</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $row)
                        @php
                            $statusClass = 'status-offline';
                            $statusCode = $row['status'];
                            if ($statusCode == 'online') $statusClass = 'status-online';
                            elseif ($statusCode == 'ack') $statusClass = 'status-ack';
                            elseif ($statusCode == 'engine') $statusClass = 'status-engine';
                            elseif ($statusCode == 'blocked') $statusClass = 'status-blocked';
                        @endphp
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td class="first-col">{{ $row['vehicle'] }}</td>
                            <td>{{ $row['customer'] }}</td>
                            <td>{{ $row['model'] }}</td>
                            <td>{{ $row['chassis_no'] }}</td>
                            <td>{{ $row['installation_date'] }}</td>
                            <td><span class="status-badge {{ $statusClass }}">{{ $statusCode }}</span></td>
                            <td>{{ $row['last_loc_time'] }}</td>
                            <td class="word-break">{{ $row['nearby'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="9">{!! trans('admin.no_data') !!}</td>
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