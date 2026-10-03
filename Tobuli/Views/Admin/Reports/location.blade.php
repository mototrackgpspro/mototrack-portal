@extends('admin::Layouts.default')

@section('styles')
    <style>
        #location_report_table .panel-heading .top-row{
            display:flex;
            align-items:center;
            justify-content:space-between;
            margin-bottom:8px;
        }
        #location_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
        #location_report_table .table-list th,
        #location_report_table .table-list td{
            padding-left:10px;
            padding-right:10px;
            text-align:center;
        }
        #location_report_table .table-list th.first-col,
        #location_report_table .table-list td.first-col{
            text-align:left;
        }
        #location_report_table_data.table-list td.word-break{ word-break:break-word; white-space:normal; }
        #location_report_table .panel-form{
            width:100%;
        }
        #location_report_table .filter-form{
            display:flex;
            flex-wrap:wrap;
            align-items:center;
            gap:6px;
        }
        #location_report_table .filter-form .form-group{
            margin-bottom:0;
        }
    </style>
@stop

@section('content')
    <div class="panel panel-default" id="location_report_table">

        <div class="panel-heading">
            <div class="top-row">
                <div class="panel-title">
                    <i class="fa fa-map-marker"></i> {{ trans('front.location_report') ?: 'Location Report' }}
                </div>

                @include('admin::Layouts.partials.table_print_export', [
                    'tableSelector' => '#location_report_table',
                    'filename'      => 'location_report_' . date('Y-m-d_H-i-s'),
                    'title'         => 'Location Report',
                ])
            </div>

            <form class="panel-form" method="get" action="{{ route('reports.distance_report_location') }}">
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
                    <input type="text" name="from_time" class="form-control timepicker" autocomplete="off"
                           placeholder="{{ trans('front.from') ?: 'From time' }}..."
                           value="{{ $fromTime }}">
                </div>
                <div class="form-group search">
                    <input type="text" name="to_time" class="form-control timepicker" autocomplete="off"
                           placeholder="{{ trans('front.to') ?: 'To time' }}..."
                           value="{{ $toTime }}">
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">{{ trans('front.apply') ?: 'Apply' }}</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="location_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">SI.</th>
                        <th class="first-col">{{ trans('front.vehicle') ?: 'Vehicle' }}</th>
                        <th>{{ trans('front.date') ?: 'Date' }}</th>
                        <th>{{ trans('front.clock_time') ?: 'Clock Time' }}</th>
                        <th>{{ trans('front.device_time') ?: 'Device Time' }}</th>
                        <th>{{ trans('front.latitude') ?: 'Latitude' }}</th>
                        <th>{{ trans('front.longitude') ?: 'Longitude' }}</th>
                        <th>{{ trans('front.nearby') ?: 'Near By' }}</th>
                        <th>{{ trans('front.speed') ?: 'Speed' }}</th>
                        <th>{{ trans('front.map') ?: 'Map' }}</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php
                        $si = $items->firstItem();
                        $addressCache = null;
                        $addressCacheContext = sha1(json_encode([
                            \Language::iso(),
                            settings('main_settings.geocoders.primary'),
                        ]));
                        try {
                            $addressCache = \Illuminate\Support\Facades\Cache::store('redis');
                        } catch (\Exception $e) {
                            // Keep the report available when Redis is unavailable.
                        }
                    @endphp
                    @forelse ($items as $item)
                        @php
                            $nearBy = '-';
                            $cachedAddress = null;
                            $addressCacheKey = 'distance-report:location:address:v1:' . $addressCacheContext . ':'
                                . round($item->latitude, 6) . ':' . round($item->longitude, 6);
                            if ($addressCache) {
                                try {
                                    $cachedAddress = $addressCache->get($addressCacheKey);
                                } catch (\Exception $e) {
                                    $addressCache = null;
                                }
                            }
                            try {
                                if ($cachedAddress !== null) {
                                    $nearBy = $cachedAddress;
                                } else {
                                    $geo = \CustomFacades\GeoLocation::byCoordinates($item->latitude, $item->longitude);
                                    if ($geo) {
                                        $arr    = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                                        $nearBy = (isset($arr['address']) && $arr['address']) ? $arr['address'] : '-';
                                    }
                                }
                            } catch (\Exception $e) {
                                $nearBy = '-';
                            }
                            if ($addressCache && $cachedAddress === null && $nearBy !== '-') {
                                try {
                                    $addressCache->put($addressCacheKey, $nearBy, \Carbon\Carbon::now()->addDays(30));
                                } catch (\Exception $e) {
                                    $addressCache = null;
                                }
                            }
                        @endphp
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td class="first-col">{{ $selectedDevice ? $selectedDevice->name . ($selectedDevice->plate_number ? ' (' . $selectedDevice->plate_number . ')' : '') : '' }}</td>
                            <td>{{ \Carbon\Carbon::parse($item->time)->format('Y-m-d') }}</td>
                            <td>{{ \Carbon\Carbon::parse($item->server_time ?: $item->time)->format('H:i:s') }}</td>
                            <td>{{ \Carbon\Carbon::parse($item->device_time ?: $item->time)->format('H:i:s') }}</td>
                            <td>{{ number_format((float) $item->latitude, 6) }}</td>
                            <td>{{ number_format((float) $item->longitude, 6) }}</td>
                            <td class="word-break">{{ $nearBy }}</td>
                            <td>{{ number_format((float) $item->speed, 2) }} Km/h</td>
                            <td>
                                <a href="https://maps.google.com/?q={{ $item->latitude }},{{ $item->longitude }}" target="_blank">
                                    {{ trans('front.view_in_google_map') ?: 'view in google map' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="10">{!! trans('admin.no_data') !!}</td>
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
