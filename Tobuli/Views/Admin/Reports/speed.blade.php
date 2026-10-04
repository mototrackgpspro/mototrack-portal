@extends('admin::Layouts.default')

@php
    $monthNames = ['01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'];
    $thisYear   = (int) date('Y');
    $years      = range($thisYear - 4, $thisYear + 1);
    $pageFirst  = $items->firstItem() ?: 0;
    $pageLast   = $items->lastItem() ?: 0;

    // which quick button is active
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $last7From = date('Y-m-d', strtotime($today . ' -6 days'));
    if ($date == $today && $toDate == $today)                 $activeRange = 'today';
    elseif ($date == $yesterday && $toDate == $yesterday)     $activeRange = 'yesterday';
    elseif ($date == $last7From && $toDate == $today)         $activeRange = 'last7';
    else                                                      $activeRange = 'custom';

    $fromTs   = strtotime($date) ?: time();
    $selMonth = date('m', $fromTs);
    $selYear  = (int) date('Y', $fromTs);
    if (!in_array($selYear, $years)) $years[] = $selYear;
    sort($years);
@endphp

@section('styles')
<style>
    #sprep{
        --sp-red:var(--mt-red, #e11d2e); --sp-red-dark:var(--mt-red-dark, #b8141f);
        --sp-red-soft:var(--mt-red-soft, #fdecee); --sp-red-soft2:var(--mt-red-soft2, #fff5f6);
        --sp-ink:var(--mt-ink, #1f2937); --sp-muted:var(--mt-muted, #6b7280); --sp-line:#e8ebf0;
        --sp-green:#16a34a;
        color:var(--sp-ink); padding-bottom:20px;
    }
    #sprep .sp-card{ background:#fff; border:1px solid var(--sp-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    #sprep .sp-label{ display:block; font-size:12.5px; font-weight:700; color:var(--sp-ink); margin:0 0 6px; }
    #sprep .sp-quick-row{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    #sprep .sp-quick-row .sp-label{ margin:0 8px 0 0; font-size:14px; }
    #sprep .sp-qbtn{ height:40px; min-width:120px; padding:0 18px; border:1px solid var(--sp-line); border-radius:9px; background:#fff; color:var(--sp-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #sprep .sp-qbtn i{ color:var(--sp-red); }
    #sprep .sp-qbtn:hover{ border-color:var(--sp-red); color:var(--sp-red); }
    #sprep .sp-qbtn.active{ background:var(--sp-red); border-color:var(--sp-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #sprep .sp-qbtn.active i{ color:#fff; }

    #sprep .sp-sep{ height:1px; background:var(--sp-line); margin:16px 0; }

    #sprep .sp-grid{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)) auto auto; gap:14px; align-items:end; }
    #sprep .sp-input{ display:flex; align-items:stretch; border:1px solid var(--sp-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #sprep .sp-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--sp-red); border-right:1px solid var(--sp-line); background:var(--sp-red-soft2); flex-shrink:0; }
    #sprep .sp-input select,
    #sprep .sp-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--sp-ink); height:100%; }
    #sprep .sp-input:focus-within{ border-color:var(--sp-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #sprep .sp-generate{ height:44px; padding:0 24px; border:none; border-radius:9px; background:var(--sp-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #sprep .sp-generate:hover{ background:var(--sp-red-dark); }
    #sprep .sp-reset{ height:44px; padding:0 18px; border:1px solid var(--sp-line); border-radius:9px; background:#fff; color:var(--sp-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #sprep .sp-reset:hover{ border-color:var(--sp-red); color:var(--sp-red); text-decoration:none; }

    #sprep .sp-bottom{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; }
    #sprep .sp-bottom .sp-field{ min-width:220px; }
    #sprep .sp-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #sprep .sp-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #sprep .sp-abtn.print{ background:#fff; border-color:var(--sp-red); color:var(--sp-red); }
    #sprep .sp-abtn.print:hover{ background:var(--sp-red-soft2); }
    #sprep .sp-abtn.download{ background:var(--sp-red); color:#fff; }
    #sprep .sp-abtn.download:hover{ background:var(--sp-red-dark); }
    #sprep .sp-abtn.export{ background:var(--sp-green); color:#fff; }
    #sprep .sp-abtn.export:hover{ background:#12823b; }
    #sprep .sp-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--sp-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #sprep .sp-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #sprep .sp-dd .dropdown-menu > li > a:hover{ background:var(--sp-red-soft2); color:var(--sp-red); }
    #sprep .sp-dd .dropdown-menu > li > a i{ width:18px; color:var(--sp-muted); }

    /* summary cards */
    #sprep .sp-sums{ display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:16px; margin-top:18px; }
    #sprep .sp-sums.three{ grid-template-columns:repeat(3, minmax(0, 1fr)); margin-bottom:18px; }
    @media (max-width: 760px){ #sprep .sp-sums.three{ grid-template-columns:1fr; } }
    #sprep .sp-sum{ display:flex; align-items:center; gap:18px; padding:16px 20px; border-radius:12px; border:1px solid; }
    #sprep .sp-sum-icon{ font-size:38px; width:54px; text-align:center; flex-shrink:0; }
    #sprep .sp-sum-label{ font-size:13.5px; font-weight:600; }
    #sprep .sp-sum-value{ font-size:24px; font-weight:800; color:var(--sp-ink); line-height:1.25; }
    #sprep .sp-sum-note{ font-size:12px; }
    #sprep .sp-sum.s1{ background:var(--sp-red-soft2); border-color:#fecdd3; }
    #sprep .sp-sum.s1 .sp-sum-icon, #sprep .sp-sum.s1 .sp-sum-label, #sprep .sp-sum.s1 .sp-sum-note{ color:var(--sp-red); }
    #sprep .sp-sum.s2{ background:#ecfdf3; border-color:#bbf7d0; }
    #sprep .sp-sum.s2 .sp-sum-icon, #sprep .sp-sum.s2 .sp-sum-label, #sprep .sp-sum.s2 .sp-sum-note{ color:var(--sp-green); }
    #sprep .sp-sum.s3{ background:#f5f3ff; border-color:#ddd6fe; }
    #sprep .sp-sum.s3 .sp-sum-icon, #sprep .sp-sum.s3 .sp-sum-label, #sprep .sp-sum.s3 .sp-sum-note{ color:#7c3aed; }
    #sprep .sp-sum.s4{ background:#fff7ed; border-color:#fed7aa; }
    #sprep .sp-sum.s4 .sp-sum-icon, #sprep .sp-sum.s4 .sp-sum-label, #sprep .sp-sum.s4 .sp-sum-note{ color:#ea580c; }

    /* table card */
    #sprep .sp-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
    #sprep .sp-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #sprep .sp-table-title span.ico{ width:36px; height:36px; border-radius:9px; background:var(--sp-red); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:16px; }
    #sprep .sp-generated{ font-size:12.5px; color:var(--sp-red); }
    #sprep .sp-generated i{ margin-right:5px; }

    #sprep table.sp-table{ width:100%; border-collapse:collapse; font-size:12.5px; }
    #sprep table.sp-table thead th{ background:var(--sp-red-soft2); color:var(--sp-ink); font-weight:700; padding:11px 10px; border-bottom:2px solid var(--sp-red-soft); text-align:left; white-space:nowrap; }
    #sprep table.sp-table tbody td{ padding:10px; border-bottom:1px solid var(--sp-line); text-align:left; vertical-align:middle; white-space:nowrap; }
    #sprep table.sp-table tbody tr:hover td{ background:#fcfcfd; }
    #sprep table.sp-table td.sp-wrap{ white-space:normal; word-break:break-word; min-width:190px; max-width:260px; line-height:1.4; }
    #sprep table.sp-table td.sp-vehicle{ color:var(--sp-red); font-weight:700; }
    #sprep .eg-badge{ display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:12px; font-weight:800; }
    #sprep .eg-on{ background:#ecfdf3; color:var(--sp-green); }
    #sprep .eg-idle{ background:#fff7ed; color:#ea580c; }
    #sprep .eg-off{ background:var(--sp-red-soft); color:var(--sp-red); }
    #sprep .sp-chart-card .sp-table-head{ margin-bottom:6px; }
    #sprep .sp-chart-wrap{ position:relative; height:320px; }
    #sprep .sp-chart-empty{ height:120px; display:flex; align-items:center; justify-content:center; color:var(--sp-muted); }
    #sprep .sp-chart-note{ font-size:12px; color:var(--sp-muted); }
    #sprep .sp-map-link{ color:var(--sp-red); font-weight:600; white-space:nowrap; cursor:pointer; background:none; border:none; padding:0; }
    #sprep .sp-map-link:hover{ color:var(--sp-red-dark); text-decoration:underline; }
    #spMapModal .modal-content{ border-radius:14px; overflow:hidden; border:none; }
    #spMapModal .modal-title{ font-weight:800; }
    #spMapModal .modal-title i{ color:var(--mt-red, #e11d2e); margin-right:6px; }
    #spMap{ height:420px; background:#eef2f7; }
    #spMapModal .sp-map-info{ padding:12px 16px; font-size:13px; display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; }
    #spMapModal .sp-map-info a{ color:var(--mt-red, #e11d2e); font-weight:700; }
    .sp-pin{ width:18px; height:18px; border-radius:50%; background:#e11d2e; border:3px solid #fff; box-shadow:0 2px 6px rgba(0,0,0,.45); }
    #sprep .sp-range-note{ font-size:11.5px; color:var(--sp-muted); margin-top:4px; }
    #sprep table.sp-table td.no-data{ text-align:center; padding:28px; color:var(--sp-muted); }

    #sprep .sp-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #sprep .sp-showing{ font-size:13px; color:var(--sp-muted); }
    #sprep .sp-foot .pagination{ margin:0; }
    #sprep .sp-foot .pagination > li > a,
    #sprep .sp-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--sp-ink); border-color:var(--sp-line); }
    #sprep .sp-foot .pagination > .active > span,
    #sprep .sp-foot .pagination > .active > a{ background:var(--sp-red); border-color:var(--sp-red); color:#fff; }

    @media (max-width:1399px){ #sprep .sp-grid{ grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:1199px){ #sprep .sp-sums{ grid-template-columns:1fr 1fr; } }
    @media (max-width:767px){
        #sprep .sp-grid{ grid-template-columns:1fr 1fr; }
        #sprep .sp-sums{ grid-template-columns:1fr; }
        #sprep .sp-btns{ margin-left:0; }
        #sprep .sp-bottom .sp-field{ min-width:0; width:100%; }
    }
</style>
@stop

@section('content')
<div id="sprep">
    <form class="sp-card" method="get" action="{{ route('reports.distance_report_speed') }}" id="spForm">
        <input type="hidden" name="to_date" id="spToDate" value="{{ $toDate }}">

        <div class="sp-quick-row">
            <span class="sp-label">Quick Date Selection</span>
            <button type="button" class="sp-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="sp-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="sp-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="sp-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="sp-sep"></div>

        <div class="sp-grid">
            <div>
                <label class="sp-label">Date</label>
                <div class="sp-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="date" value="{{ $date }}" id="spDate">
                </div>
                @if ($toDate != $date)
                    <div class="sp-range-note">to {{ date('d M Y', strtotime($toDate)) }}</div>
                @endif
            </div>
            <div>
                <label class="sp-label">Month</label>
                <div class="sp-input"><i class="fa fa-calendar"></i>
                    <select id="spMonth">
                        @foreach ($monthNames as $mv => $mn)
                            <option value="{{ $mv }}" {{ $selMonth == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="sp-label">Year</label>
                <div class="sp-input"><i class="fa fa-calendar"></i>
                    <select id="spYear">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" {{ $selYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="sp-label">Time</label>
                <div class="sp-input"><i class="fa fa-clock-o"></i>
                    <select name="time_range">
                        @foreach ($timeRanges as $tv => $tl)
                            <option value="{{ $tv }}" {{ $timeRange == $tv ? 'selected' : '' }}>{{ $tl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="sp-label">Vehicle</label>
                <div class="sp-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="">All Vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ (int) $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <button type="submit" class="sp-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
            <div>
                <a href="{{ route('reports.distance_report_speed') }}" class="sp-reset"><i class="fa fa-refresh"></i> Reset</a>
            </div>
        </div>

        <div class="sp-bottom">
            <div class="sp-field">
                <label class="sp-label">Vehicle Search</label>
                <div class="sp-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Name / Plate">
                </div>
            </div>
            <div class="sp-btns">
                <button type="button" class="sp-abtn print" id="spPrint"><i class="fa fa-print"></i> Print</button>
                <div class="sp-dd dropdown">
                    <button type="button" class="sp-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-sp-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-sp-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="sp-dd dropdown">
                    <button type="button" class="sp-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-sp-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-sp-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>

    </form>

    @php $spScope = ($selectedDevice ? $selectedDevice->name : 'All vehicles') . ' · ' . $date . ($toDate !== $date ? ' to ' . $toDate : ''); @endphp
    <div class="sp-sums three">
        <div class="sp-sum s1">
            <i class="fa fa-arrow-up sp-sum-icon"></i>
            <div>
                <div class="sp-sum-label">Max Speed</div>
                <div class="sp-sum-value">{{ $speedStats ? number_format($speedStats['max'], 2) . ' km/h' : '-' }}</div>
                <div class="sp-sum-note">{{ $spScope }}</div>
            </div>
        </div>
        <div class="sp-sum s2">
            <i class="fa fa-arrow-down sp-sum-icon"></i>
            <div>
                <div class="sp-sum-label">Min Speed</div>
                <div class="sp-sum-value">{{ $speedStats ? number_format($speedStats['min'], 2) . ' km/h' : '-' }}</div>
                <div class="sp-sum-note">{{ $spScope }}</div>
            </div>
        </div>
        <div class="sp-sum s3">
            <i class="fa fa-tachometer sp-sum-icon"></i>
            <div>
                <div class="sp-sum-label">Average Speed</div>
                <div class="sp-sum-value">{{ $speedStats ? number_format($speedStats['avg'], 2) . ' km/h' : '-' }}</div>
                <div class="sp-sum-note">{{ $spScope }}</div>
            </div>
        </div>
    </div>

    <div class="sp-card sp-chart-card">
        <div class="sp-table-head">
            <div class="sp-table-title"><span class="ico"><i class="fa fa-line-chart"></i></span> Speed Trend</div>
            <div class="sp-chart-note">Max speed per {{ $bucketLabel }}{{ $selectedDevice ? ' — ' . $selectedDevice->name : '' }}</div>
        </div>
        @if (count($chartData['labels']))
            <div class="sp-chart-wrap"><canvas id="speed_chart"></canvas></div>
        @else
            <div class="sp-chart-empty">No speed data for the selected period.</div>
        @endif
    </div>

    <div class="sp-card" id="speed_report_table">
        <div class="sp-table-head">
            <div class="sp-table-title"><span class="ico"><i class="fa fa-tachometer"></i></span> Speed Report Details</div>
            <div class="sp-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="table-responsive">
            <table class="sp-table" id="speed_report_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Vehicle</th>
                    <th>Date</th>
                    <th>Time (Start)</th>
                    <th>Time (End)</th>
                    <th>Latitude</th>
                    <th>Longitude</th>
                    <th>Max Speed (km/h)</th>
                    <th>Avg Speed (km/h)</th>
                    <th>Min Speed (km/h)</th>
                    <th class="sp-action">Map</th>
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $row)
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td class="sp-vehicle">{{ $row['vehicle'] }}</td>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['start'] }}</td>
                        <td>{{ $row['end'] }}</td>
                        <td>{{ !is_null($row['lat']) ? number_format($row['lat'], 6) : '-' }}</td>
                        <td>{{ !is_null($row['lng']) ? number_format($row['lng'], 6) : '-' }}</td>
                        <td>{{ number_format($row['max'], 2) }}</td>
                        <td>{{ number_format($row['avg'], 2) }}</td>
                        <td>{{ number_format($row['min'], 2) }}</td>
                        <td class="sp-action">
                            @if (!is_null($row['lat']) && !is_null($row['lng']) && ($row['lat'] != 0 || $row['lng'] != 0))
                                <button type="button" class="sp-map-link" data-lat="{{ $row['lat'] }}" data-lng="{{ $row['lng'] }}"
                                        data-name="{{ $row['vehicle'] }}" data-time="{{ $row['date'] }} {{ $row['end'] }}" data-speed="{{ $row['max'] }}">
                                    <i class="fa fa-map-marker"></i> View on Map
                                </button>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="11">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="sp-foot">
            <div class="sp-showing"><i class="fa fa-info-circle"></i> Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} entries</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>

<div class="modal fade" id="spMapModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-map-marker"></i> <span id="spMapTitle"></span></h4>
            </div>
            <div id="spMap"></div>
            <div class="sp-map-info">
                <span id="spMapInfo"></span>
                <a href="#" target="_blank" rel="noopener" id="spMapGoogle"><i class="fa fa-external-link"></i> Open in Google Maps</a>
            </div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#spForm');
    var TITLE = 'Speed Report';
    var FILE  = 'speed_report_{{ date('Y-m-d_H-i-s') }}';
    var TODAY = '{{ $today }}';

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    function setCustom() {
        $('.sp-qbtn').removeClass('active');
        $('.sp-qbtn[data-range=custom]').addClass('active');
    }

    $('.sp-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.sp-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick a date, then "Generate Report"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        $('#spDate').val(ymd(from));
        $('#spToDate').val(ymd(to));
        $form.trigger('submit');
    });

    // picking a single date = that day only
    $('#spDate').on('change', function () {
        $('#spToDate').val($(this).val());
        setCustom();
    });

    // Month / Year = whole month
    $('#spMonth, #spYear').on('change', function () {
        var y = parseInt($('#spYear').val(), 10), m = parseInt($('#spMonth').val(), 10);
        $('#spDate').val(ymd(new Date(y, m - 1, 1)));
        $('#spToDate').val(ymd(new Date(y, m, 0)));
        setCustom();
    });

    // ---- print / download / export ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#speed_report_table_data tr').each(function () {
            var row = [];
            $(this).find('th,td').not('.sp-action').each(function () { row.push(cellText($(this))); });
            if (row.length) rows.push(row);
        });
        return rows;
    }

    function download(content, type, name) {
        var blob = new Blob([content], { type: type });
        var url = URL.createObjectURL(blob), a = document.createElement('a');
        a.href = url; a.download = name;
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    function exportCSV() {
        var csv = tableRows().map(function (r) {
            return r.map(function (v) { return '"' + v.replace(/"/g, '""') + '"'; }).join(',');
        }).join('\r\n');
        download('﻿' + csv, 'text/csv;charset=utf-8;', FILE + '.csv');
    }

    function exportXLS() {
        var html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">' +
            '<head><meta charset="utf-8"></head><body><table border="1">' +
            tableRows().map(function (r, i) {
                var tag = i === 0 ? 'th' : 'td';
                return '<tr>' + r.map(function (v) { return '<' + tag + '>' + $('<div>').text(v).html() + '</' + tag + '>'; }).join('') + '</tr>';
            }).join('') + '</table></body></html>';
        download('﻿' + html, 'application/vnd.ms-excel;charset=utf-8;', FILE + '.xls');
    }

    function printReport() {
        var win = window.open('', '_blank', 'width=1100,height=780');
        if (!win) return;
        var sums = $('<div>');
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:20px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:18px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:12px;}' +
            '.sp-sums{display:flex;gap:12px;margin-bottom:12px;} .sp-sum{flex:1;border:1px solid #ddd;border-radius:8px;padding:8px 12px;}' +
            '.sp-sum-icon{display:none;} .sp-sum-label{font-weight:bold;color:#6b7280;} .sp-sum-value{font-size:15px;font-weight:bold;} .sp-sum-note{color:#6b7280;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:5px 8px;text-align:left;font-size:11px;}' +
            'th{background:#fdecee;} .fa{display:none;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.sp-generated').text() + ' &middot; ' +
            $('#spDate').val() + ' to ' + $('#spToDate').val() + '</div>' +
            $('<div>').append(sums).html() +
            $('<div>').append($('#speed_report_table_data').clone().find('.sp-action').remove().end()).html() +
            '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#spPrint').on('click', printReport);
    $(document).on('click', '[data-sp-download]', function () {
        $(this).data('spDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-sp-export]', function () {
        $(this).data('spExport') === 'csv' ? exportCSV() : exportXLS();
    });

    // ---- Speed Trend chart ----
    var chartData = {!! json_encode($chartData) !!};
    var palette = ['#e11d2e', '#2f7bd1', '#16a34a', '#f59e0b', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#475569', '#ea580c'];

    function drawChart() {
        var el = document.getElementById('speed_chart');
        if (!el || typeof Chart === 'undefined' || !chartData.labels.length) return;

        new Chart(el.getContext('2d'), {
            type: 'line',
            data: {
                labels: chartData.labels,
                datasets: chartData.datasets.map(function (ds, i) {
                    var c = palette[i % palette.length];
                    return { label: ds.label, data: ds.data, borderColor: c, backgroundColor: c, borderWidth: 2,
                             pointRadius: 1.5, pointHoverRadius: 4, fill: false, tension: 0.35, spanGaps: true };
                })
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { intersect: false, mode: 'index' },
                plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 8, padding: 16 } } },
                scales: {
                    x: { title: { display: true, text: 'Time' }, ticks: { maxTicksLimit: 24, font: { size: 11 } }, grid: { color: '#f1f3f6' } },
                    y: { title: { display: true, text: 'Speed (km/h)' }, beginAtZero: true, ticks: { font: { size: 11 } }, grid: { color: '#f1f3f6' } }
                }
            }
        });
    }

    if (typeof Chart === 'undefined') {
        var sc = document.createElement('script');
        sc.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js';
        sc.onload = drawChart;
        document.head.appendChild(sc);
    } else {
        drawChart();
    }

    // ---- View on Map (modal) ----
    var spMap = null, spMarker = null, spTarget = null;

    $(document).on('click', '.sp-map-link', function () {
        var $b = $(this);
        spTarget = { lat: parseFloat($b.data('lat')), lng: parseFloat($b.data('lng')), name: $b.data('name'), time: $b.data('time'), speed: $b.data('speed') };
        $('#spMapTitle').text(spTarget.name);
        $('#spMapInfo').text(spTarget.time + ' · Max ' + spTarget.speed + ' km/h');
        $('#spMapGoogle').attr('href', 'https://www.google.com/maps?q=' + spTarget.lat + ',' + spTarget.lng);
        $('#spMapModal').modal('show');
    });

    $('#spMapModal').on('shown.bs.modal', function () {
        if (!spTarget || typeof L === 'undefined') return;
        var pos = [spTarget.lat, spTarget.lng];
        if (!spMap) {
            spMap = L.map('spMap').setView(pos, 16);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(spMap);
        }
        spMap.invalidateSize();
        spMap.setView(pos, 16);
        if (spMarker) spMap.removeLayer(spMarker);
        spMarker = L.marker(pos, { icon: L.divIcon({ className: '', iconSize: [18, 18], iconAnchor: [9, 9], html: '<div class="sp-pin"></div>' }) })
            .addTo(spMap)
            .bindPopup('<b>' + $('<div>').text(spTarget.name).html() + '</b><br>' + $('<div>').text(spTarget.time).html())
            .openPopup();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
