@extends('admin::Layouts.default')

@section('styles')
<style>
    #table_distance_report .panel-form .form-group.search{ width:auto; min-width:140px; }
    #table_distance_report .table-list th,
    #table_distance_report .table-list td{
        padding-left:10px;
        padding-right:10px;
        text-align:center;
    }
    #table_distance_report .table-list th.first-col,
    #table_distance_report .table-list td.first-col{
        text-align:left;
    }
    #table_distance_report .panel-heading{
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        gap:10px;
    }
    #table_distance_report .panel-form{
        float:none;
        margin-left:auto;
    }
    #table_distance_report .report-actions{
        white-space:nowrap;
    }
</style>
@stop

@section('content')
    <div class="panel panel-default" id="table_distance_report">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="icon fa fa-calendar"></i> Monthly Report &mdash; {{ $monthStart->format('F Y') }}
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#monthly_report_table',
                'filename'      => 'monthly_report_' . $month,
                'title'         => 'Monthly Report - ' . $monthStart->format('F Y'),
            ])

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_monthly') }}">
                <div class="form-group search">
                    {!! Form::text('search_phrase', null, ['class' => 'form-control', 'placeholder' => trans('admin.search_it')]) !!}
                </div>
                <div class="form-group search">
                    <select name="month" class="form-control" onchange="this.form.submit()">
                        @foreach ($months as $m)
                            <option value="{{ $m['value'] }}" @if($month == $m['value']) selected @endif>{{ $m['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group search">
                    <input type="text" id="device_search" list="device_list" class="form-control" autocomplete="off"
                           placeholder="{{ trans('admin.search_it') }} {{ trans('global.device') }}..."
                           value="{{ $selectedDevice ? $selectedDevice->name . ($selectedDevice->plate_number ? ' (' . $selectedDevice->plate_number . ')' : '') : '' }}">
                    <input type="hidden" name="device_id" id="device_id" value="{{ request('device_id') }}">
                    <datalist id="device_list">
                        @foreach ($devicesList as $deviceOption)
                            <option value="{{ $deviceOption->name }}{{ $deviceOption->plate_number ? ' (' . $deviceOption->plate_number . ')' : '' }}" data-device-id="{{ $deviceOption->id }}">ID: {{ $deviceOption->id }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">{{ trans('Filter') }}</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="monthly_report_table">
                    <thead>
                    <tr>
                        <th class="first-col">SI.</th>
                        <th class="first-col">{{ trans('Name') }}</th>
                        <th class="first-col">{{ trans('Plate_number') }}</th>
                        <th>{{ trans('front.total') }}</th>
                        @foreach ($days as $day)
                            <th>{{ str_pad($day, 2, '0', STR_PAD_LEFT) }} {{ $monthStart->format('M y') }}</th>
                        @endforeach
                        
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $device)
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td class="first-col">{{ $device->name }}</td>
                            <td class="first-col">{{ $device->plate_number }}</td>
                            <td><strong>{{ number_format($totals[$device->id], 2) }}</strong></td>
                            @foreach ($days as $day)
                                <td>{{ isset($devices[$device->id][$day]) ? number_format($devices[$device->id][$day], 2) : '0.00' }}</td>
                            @endforeach
                            
                        </tr>
                    @empty
                        <tr class="">
                            <td class="no-data" colspan="{{ $daysCount + 4 }}">
                                {!! trans('admin.no_data') !!}
                            </td>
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
        var $input = $('#device_search');
        var $hidden = $('#device_id');
        var list = document.getElementById('device_list');
        var previous = $hidden.val();

        $input.data('label', $input.val());

        $input.on('change', function () {
            var value = $input.val().trim();
            var id = '';

            if (value) {
                var matched = false;

                if (list) {
                    for (var i = 0; i < list.options.length; i++) {
                        if (list.options[i].value === value) {
                            id = list.options[i].getAttribute('data-device-id') || '';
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