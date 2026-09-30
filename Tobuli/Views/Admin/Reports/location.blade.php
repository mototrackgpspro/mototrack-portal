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
    #lcrep{
        --lc-red:var(--mt-red, #e11d2e); --lc-red-dark:var(--mt-red-dark, #b8141f);
        --lc-red-soft:var(--mt-red-soft, #fdecee); --lc-red-soft2:var(--mt-red-soft2, #fff5f6);
        --lc-ink:var(--mt-ink, #1f2937); --lc-muted:var(--mt-muted, #6b7280); --lc-line:#e8ebf0;
        --lc-green:#16a34a;
        color:var(--lc-ink); padding-bottom:20px;
    }
    #lcrep .lc-card{ background:#fff; border:1px solid var(--lc-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    #lcrep .lc-label{ display:block; font-size:12.5px; font-weight:700; color:var(--lc-ink); margin:0 0 6px; }
    #lcrep .lc-quick-row{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    #lcrep .lc-quick-row .lc-label{ margin:0 8px 0 0; font-size:14px; }
    #lcrep .lc-qbtn{ height:40px; min-width:120px; padding:0 18px; border:1px solid var(--lc-line); border-radius:9px; background:#fff; color:var(--lc-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #lcrep .lc-qbtn i{ color:var(--lc-red); }
    #lcrep .lc-qbtn:hover{ border-color:var(--lc-red); color:var(--lc-red); }
    #lcrep .lc-qbtn.active{ background:var(--lc-red); border-color:var(--lc-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #lcrep .lc-qbtn.active i{ color:#fff; }

    #lcrep .lc-sep{ height:1px; background:var(--lc-line); margin:16px 0; }

    #lcrep .lc-grid{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)) auto auto; gap:14px; align-items:end; }
    #lcrep .lc-input{ display:flex; align-items:stretch; border:1px solid var(--lc-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #lcrep .lc-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--lc-red); border-right:1px solid var(--lc-line); background:var(--lc-red-soft2); flex-shrink:0; }
    #lcrep .lc-input select,
    #lcrep .lc-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--lc-ink); height:100%; }
    #lcrep .lc-input:focus-within{ border-color:var(--lc-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #lcrep .lc-generate{ height:44px; padding:0 24px; border:none; border-radius:9px; background:var(--lc-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #lcrep .lc-generate:hover{ background:var(--lc-red-dark); }
    #lcrep .lc-reset{ height:44px; padding:0 18px; border:1px solid var(--lc-line); border-radius:9px; background:#fff; color:var(--lc-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #lcrep .lc-reset:hover{ border-color:var(--lc-red); color:var(--lc-red); text-decoration:none; }

    #lcrep .lc-bottom{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; }
    #lcrep .lc-bottom .lc-field{ min-width:220px; }
    #lcrep .lc-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #lcrep .lc-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #lcrep .lc-abtn.print{ background:#fff; border-color:var(--lc-red); color:var(--lc-red); }
    #lcrep .lc-abtn.print:hover{ background:var(--lc-red-soft2); }
    #lcrep .lc-abtn.download{ background:var(--lc-red); color:#fff; }
    #lcrep .lc-abtn.download:hover{ background:var(--lc-red-dark); }
    #lcrep .lc-abtn.export{ background:var(--lc-green); color:#fff; }
    #lcrep .lc-abtn.export:hover{ background:#12823b; }
    #lcrep .lc-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--lc-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #lcrep .lc-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #lcrep .lc-dd .dropdown-menu > li > a:hover{ background:var(--lc-red-soft2); color:var(--lc-red); }
    #lcrep .lc-dd .dropdown-menu > li > a i{ width:18px; color:var(--lc-muted); }

    /* summary cards */
    #lcrep .lc-sums{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)); gap:14px; margin-top:18px; }
    #lcrep .lc-sum{ display:flex; align-items:center; gap:18px; padding:16px 20px; border-radius:12px; border:1px solid; }
    #lcrep .lc-sum-icon{ font-size:38px; width:54px; text-align:center; flex-shrink:0; }
    #lcrep .lc-sum-label{ font-size:13.5px; font-weight:600; }
    #lcrep .lc-sum-value{ font-size:24px; font-weight:800; color:var(--lc-ink); line-height:1.25; }
    #lcrep .lc-sum-note{ font-size:12px; }
    #lcrep .lc-sum.s1{ background:var(--lc-red-soft2); border-color:#fecdd3; }
    #lcrep .lc-sum.s1 .lc-sum-icon, #lcrep .lc-sum.s1 .lc-sum-label, #lcrep .lc-sum.s1 .lc-sum-note{ color:var(--lc-red); }
    #lcrep .lc-sum.s2{ background:#ecfdf3; border-color:#bbf7d0; }
    #lcrep .lc-sum.s2 .lc-sum-icon, #lcrep .lc-sum.s2 .lc-sum-label, #lcrep .lc-sum.s2 .lc-sum-note{ color:var(--lc-green); }
    #lcrep .lc-sum.s3{ background:#f5f3ff; border-color:#ddd6fe; }
    #lcrep .lc-sum.s3 .lc-sum-icon, #lcrep .lc-sum.s3 .lc-sum-label, #lcrep .lc-sum.s3 .lc-sum-note{ color:#7c3aed; }
    #lcrep .lc-sum.s4{ background:#fff7ed; border-color:#fed7aa; }
    #lcrep .lc-sum.s4 .lc-sum-icon, #lcrep .lc-sum.s4 .lc-sum-label, #lcrep .lc-sum.s4 .lc-sum-note{ color:#ea580c; }
    #lcrep .lc-sum.s5{ background:#f0f9ff; border-color:#bae6fd; }
    #lcrep .lc-sum.s5 .lc-sum-icon, #lcrep .lc-sum.s5 .lc-sum-label{ color:#0284c7; }
    #lcrep .lc-sum-value{ font-size:22px; }
    #lcrep td.lc-nearby{ white-space:normal; min-width:240px; max-width:380px; line-height:1.4; }

    /* table card */
    #lcrep .lc-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
    #lcrep .lc-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #lcrep .lc-table-title span.ico{ width:36px; height:36px; border-radius:9px; background:var(--lc-red); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:16px; }
    #lcrep .lc-generated{ font-size:12.5px; color:var(--lc-red); }
    #lcrep .lc-generated i{ margin-right:5px; }

    #lcrep table.lc-table{ width:100%; border-collapse:collapse; font-size:12.5px; }
    #lcrep table.lc-table thead th{ background:var(--lc-red-soft2); color:var(--lc-ink); font-weight:700; padding:11px 10px; border-bottom:2px solid var(--lc-red-soft); text-align:left; white-space:nowrap; }
    #lcrep table.lc-table tbody td{ padding:10px; border-bottom:1px solid var(--lc-line); text-align:left; vertical-align:middle; white-space:nowrap; }
    #lcrep table.lc-table tbody tr:hover td{ background:#fcfcfd; }
    #lcrep table.lc-table td.lc-wrap{ white-space:normal; word-break:break-word; min-width:190px; max-width:260px; line-height:1.4; }
    #lcrep table.lc-table td.lc-vehicle{ color:var(--lc-red); font-weight:700; }
    #lcrep .eg-badge{ display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:12px; font-weight:800; }
    #lcrep .eg-on{ background:#ecfdf3; color:var(--lc-green); }
    #lcrep .eg-idle{ background:#fff7ed; color:#ea580c; }
    #lcrep .eg-off{ background:var(--lc-red-soft); color:var(--lc-red); }
    #lcrep .lc-chart-card .lc-table-head{ margin-bottom:6px; }
    #lcrep .lc-chart-wrap{ position:relative; height:320px; }
    #lcrep .lc-chart-empty{ height:120px; display:flex; align-items:center; justify-content:center; color:var(--lc-muted); }
    #lcrep .lc-chart-note{ font-size:12px; color:var(--lc-muted); }
    #lcrep .lc-map-link{ color:var(--lc-red); font-weight:600; white-space:nowrap; cursor:pointer; background:none; border:none; padding:0; }
    #lcrep .lc-map-link:hover{ color:var(--lc-red-dark); text-decoration:underline; }
    #lcMapModal .modal-content{ border-radius:14px; overflow:hidden; border:none; }
    #lcMapModal .modal-title{ font-weight:800; }
    #lcMapModal .modal-title i{ color:var(--mt-red, #e11d2e); margin-right:6px; }
    #lcMap{ height:420px; background:#eef2f7; }
    #lcMapModal .lc-map-info{ padding:12px 16px; font-size:13px; display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; }
    #lcMapModal .lc-map-info a{ color:var(--mt-red, #e11d2e); font-weight:700; }
    .lc-pin{ width:18px; height:18px; border-radius:50%; background:#e11d2e; border:3px solid #fff; box-shadow:0 2px 6px rgba(0,0,0,.45); }
    #lcrep .lc-range-note{ font-size:11.5px; color:var(--lc-muted); margin-top:4px; }
    #lcrep table.lc-table td.no-data{ text-align:center; padding:28px; color:var(--lc-muted); }

    #lcrep .lc-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #lcrep .lc-showing{ font-size:13px; color:var(--lc-muted); }
    #lcrep .lc-foot .pagination{ margin:0; }
    #lcrep .lc-foot .pagination > li > a,
    #lcrep .lc-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--lc-ink); border-color:var(--lc-line); }
    #lcrep .lc-foot .pagination > .active > span,
    #lcrep .lc-foot .pagination > .active > a{ background:var(--lc-red); border-color:var(--lc-red); color:#fff; }

    @media (max-width:1399px){ #lcrep .lc-grid{ grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:1199px){ #lcrep .lc-sums{ grid-template-columns:1fr 1fr; } }
    @media (max-width:767px){
        #lcrep .lc-grid{ grid-template-columns:1fr 1fr; }
        #lcrep .lc-sums{ grid-template-columns:1fr; }
        #lcrep .lc-btns{ margin-left:0; }
        #lcrep .lc-bottom .lc-field{ min-width:0; width:100%; }
    }
</style>
@stop

@section('content')
<div id="lcrep">
    <form class="lc-card" method="get" action="{{ route('reports.distance_report_location') }}" id="lcForm">
        <input type="hidden" name="to_date" id="lcToDate" value="{{ $toDate }}">

        <div class="lc-quick-row">
            <span class="lc-label">Quick Date Selection</span>
            <button type="button" class="lc-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="lc-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="lc-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="lc-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="lc-sep"></div>

        <div class="lc-grid">
            <div>
                <label class="lc-label">Date</label>
                <div class="lc-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="date" value="{{ $date }}" id="lcDate">
                </div>
                @if ($toDate != $date)
                    <div class="lc-range-note">to {{ date('d M Y', strtotime($toDate)) }}</div>
                @endif
            </div>
            <div>
                <label class="lc-label">Month</label>
                <div class="lc-input"><i class="fa fa-calendar"></i>
                    <select id="lcMonth">
                        @foreach ($monthNames as $mv => $mn)
                            <option value="{{ $mv }}" {{ $selMonth == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="lc-label">Year</label>
                <div class="lc-input"><i class="fa fa-calendar"></i>
                    <select id="lcYear">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" {{ $selYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="lc-label">Time</label>
                <div class="lc-input"><i class="fa fa-clock-o"></i>
                    <select name="time_range">
                        @foreach ($timeRanges as $tv => $tl)
                            <option value="{{ $tv }}" {{ $timeRange == $tv ? 'selected' : '' }}>{{ $tl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="lc-label">Vehicle</label>
                <div class="lc-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="">All Vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ (int) $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <button type="submit" class="lc-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
            <div>
                <a href="{{ route('reports.distance_report_location') }}" class="lc-reset"><i class="fa fa-refresh"></i> Reset</a>
            </div>
        </div>

        <div class="lc-bottom">
            <div class="lc-field">
                <label class="lc-label">Vehicle Search</label>
                <div class="lc-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Name / Plate">
                </div>
            </div>
            <div class="lc-btns">
                <button type="button" class="lc-abtn print" id="lcPrint"><i class="fa fa-print"></i> Print</button>
                <div class="lc-dd dropdown">
                    <button type="button" class="lc-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-lc-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-lc-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="lc-dd dropdown">
                    <button type="button" class="lc-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-lc-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-lc-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>


        <div class="lc-sums">
            <div class="lc-sum s1">
                <div class="lc-sum-icon"><i class="fa fa-car"></i></div>
                <div><div class="lc-sum-label">Total Vehicles</div><div class="lc-sum-value">{{ number_format($summary['vehicles']) }}</div></div>
            </div>
            <div class="lc-sum s2">
                <div class="lc-sum-icon"><i class="fa fa-map-marker"></i></div>
                <div><div class="lc-sum-label">Total KM</div><div class="lc-sum-value">{{ number_format($summary['distance'], 2) }} km</div></div>
            </div>
            <div class="lc-sum s3">
                <div class="lc-sum-icon"><i class="fa fa-tachometer"></i></div>
                <div><div class="lc-sum-label">Avg. Speed</div><div class="lc-sum-value">{{ number_format($summary['avg_speed'], 2) }} km/h</div></div>
            </div>
            <div class="lc-sum s4">
                <div class="lc-sum-icon"><i class="fa fa-clock-o"></i></div>
                <div><div class="lc-sum-label">Operating Hours</div><div class="lc-sum-value">{{ $summary['operating'] }}</div></div>
            </div>
            <div class="lc-sum s5">
                <div class="lc-sum-icon"><i class="fa fa-dashboard"></i></div>
                <div><div class="lc-sum-label">Max Speed</div><div class="lc-sum-value">{{ number_format($summary['max_speed'], 2) }} km/h</div></div>
            </div>
        </div>
    </form>

    <div class="lc-card" id="location_report_table">
        <div class="lc-table-head">
            <div class="lc-table-title"><span class="ico"><i class="fa fa-map-marker"></i></span> Location Report Details</div>
            <div class="lc-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="table-responsive">
            <table class="lc-table" id="location_report_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Vehicle</th>
                    <th>Date</th>
                    <th>Time (Start)</th>
                    <th>Time (End)</th>
                    <th>Latitude</th>
                    <th>Longitude</th>
                    <th>Near By</th>
                    <th>Speed</th>
                    <th class="lc-action">Map</th>
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $row)
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td class="lc-vehicle">{{ $row['vehicle'] }}</td>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['start'] }}</td>
                        <td>{{ $row['end'] }}</td>
                        <td>{{ !is_null($row['lat']) ? number_format($row['lat'], 6) : '-' }}</td>
                        <td>{{ !is_null($row['lng']) ? number_format($row['lng'], 6) : '-' }}</td>
                        {{-- address is loaded after the page opens (keeps the report fast) --}}
                        <td class="lc-nearby" data-lat="{{ $row['lat'] }}" data-lng="{{ $row['lng'] }}"><span style="color:#9ca3af;">Loading…</span></td>
                        <td>{{ number_format($row['speed'], 2) }} km/h</td>
                        <td class="lc-action">
                            @if (!is_null($row['lat']) && !is_null($row['lng']) && ($row['lat'] != 0 || $row['lng'] != 0))
                                <button type="button" class="lc-map-link" data-lat="{{ $row['lat'] }}" data-lng="{{ $row['lng'] }}"
                                        data-name="{{ $row['vehicle'] }}" data-time="{{ $row['date'] }} {{ $row['start'] }}" data-speed="{{ $row['speed'] }}">
                                    <i class="fa fa-map-marker"></i> View on Map
                                </button>
                            @else
                                -
                            @endif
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

        <div class="lc-foot">
            <div class="lc-showing"><i class="fa fa-info-circle"></i> Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} entries</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>

<div class="modal fade" id="lcMapModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-map-marker"></i> <span id="lcMapTitle"></span></h4>
            </div>
            <div id="lcMap"></div>
            <div class="lc-map-info">
                <span id="lcMapInfo"></span>
                <a href="#" target="_blank" rel="noopener" id="lcMapGoogle"><i class="fa fa-external-link"></i> Open in Google Maps</a>
            </div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#lcForm');
    var TITLE = 'Location Report';
    var FILE  = 'location_report_{{ date('Y-m-d_H-i-s') }}';
    var TODAY = '{{ $today }}';

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    function setCustom() {
        $('.lc-qbtn').removeClass('active');
        $('.lc-qbtn[data-range=custom]').addClass('active');
    }

    $('.lc-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.lc-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick a date, then "Generate Report"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        $('#lcDate').val(ymd(from));
        $('#lcToDate').val(ymd(to));
        $form.trigger('submit');
    });

    // picking a single date = that day only
    $('#lcDate').on('change', function () {
        $('#lcToDate').val($(this).val());
        setCustom();
    });

    // Month / Year = whole month
    $('#lcMonth, #lcYear').on('change', function () {
        var y = parseInt($('#lcYear').val(), 10), m = parseInt($('#lcMonth').val(), 10);
        $('#lcDate').val(ymd(new Date(y, m - 1, 1)));
        $('#lcToDate').val(ymd(new Date(y, m, 0)));
        setCustom();
    });

    // ---- print / download / export ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#location_report_table_data tr').each(function () {
            var row = [];
            $(this).find('th,td').not('.lc-action').each(function () { row.push(cellText($(this))); });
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
            '.lc-sums{display:flex;gap:12px;margin-bottom:12px;} .lc-sum{flex:1;border:1px solid #ddd;border-radius:8px;padding:8px 12px;}' +
            '.lc-sum-icon{display:none;} .lc-sum-label{font-weight:bold;color:#6b7280;} .lc-sum-value{font-size:15px;font-weight:bold;} .lc-sum-note{color:#6b7280;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:5px 8px;text-align:left;font-size:11px;}' +
            'th{background:#fdecee;} .fa{display:none;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.lc-generated').text() + ' &middot; ' +
            $('#lcDate').val() + ' to ' + $('#lcToDate').val() + '</div>' +
            $('<div>').append(sums).html() +
            $('<div>').append($('#location_report_table_data').clone().find('.lc-action').remove().end()).html() +
            '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#lcPrint').on('click', printReport);
    $(document).on('click', '[data-lc-download]', function () {
        $(this).data('lcDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-lc-export]', function () {
        $(this).data('lcExport') === 'csv' ? exportCSV() : exportXLS();
    });

    // ---- Near By addresses: one request at a time, after the table is shown ----
    (function () {
        var cells = $('.lc-nearby').toArray(), cache = {};
        (function next() {
            var el = cells.shift();
            if (!el) return;
            var $c = $(el), lat = $c.data('lat'), lng = $c.data('lng');
            if (lat === '' || lng === '' || lat === undefined) { $c.text('-'); return next(); }
            var key = (+lat).toFixed(5) + ',' + (+lng).toFixed(5);
            if (cache[key] !== undefined) { $c.text(cache[key]); return next(); }
            $.ajax({ url: '{{ route('address.get') }}', data: { lat: lat, lon: lng }, dataType: 'text' })
                .done(function (txt) {
                    var a = String(txt || '').trim().replace(/^"|"$/g, '');
                    if (!a || a.charAt(0) === '{' || a.charAt(0) === '<') a = '-';
                    cache[key] = a; $c.text(a);
                })
                .fail(function () { $c.text('-'); })
                .always(next);
        })();
    })();

    // ---- View on Map (modal) ----
    var lcMap = null, lcMarker = null, lcTarget = null;

    $(document).on('click', '.lc-map-link', function () {
        var $b = $(this);
        lcTarget = { lat: parseFloat($b.data('lat')), lng: parseFloat($b.data('lng')), name: $b.data('name'), time: $b.data('time'), speed: $b.data('speed') };
        $('#lcMapTitle').text(lcTarget.name);
        $('#lcMapInfo').text(lcTarget.time + ' · ' + lcTarget.speed + ' km/h');
        $('#lcMapGoogle').attr('href', 'https://www.google.com/maps?q=' + lcTarget.lat + ',' + lcTarget.lng);
        $('#lcMapModal').modal('show');
    });

    $('#lcMapModal').on('shown.bs.modal', function () {
        if (!lcTarget || typeof L === 'undefined') return;
        var pos = [lcTarget.lat, lcTarget.lng];
        if (!lcMap) {
            lcMap = L.map('lcMap').setView(pos, 16);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(lcMap);
        }
        lcMap.invalidateSize();
        lcMap.setView(pos, 16);
        if (lcMarker) lcMap.removeLayer(lcMarker);
        lcMarker = L.marker(pos, { icon: L.divIcon({ className: '', iconSize: [18, 18], iconAnchor: [9, 9], html: '<div class="lc-pin"></div>' }) })
            .addTo(lcMap)
            .bindPopup('<b>' + $('<div>').text(lcTarget.name).html() + '</b><br>' + $('<div>').text(lcTarget.time).html())
            .openPopup();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
