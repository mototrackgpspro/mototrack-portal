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
    if ($fromDate == $today && $toDate == $today)              $activeRange = 'today';
    elseif ($fromDate == $yesterday && $toDate == $yesterday)  $activeRange = 'yesterday';
    elseif ($fromDate == $last7From && $toDate == $today)      $activeRange = 'last7';
    else                                                       $activeRange = 'custom';

    $fromTs   = strtotime($fromDate) ?: time();
    $selMonth = date('m', $fromTs);
    $selYear  = (int) date('Y', $fromTs);
    if (!in_array($selYear, $years)) $years[] = $selYear;
    sort($years);

    $moveClass = ['Moving' => 'mv-moving', 'Idle' => 'mv-idle', 'Stopped' => 'mv-stopped', 'No Data' => 'mv-nodata'];
@endphp

@section('styles')
<style>
    #mvrep{
        --mr-red:var(--mt-red, #e11d2e); --mr-red-dark:var(--mt-red-dark, #b8141f);
        --mr-red-soft:var(--mt-red-soft, #fdecee); --mr-red-soft2:var(--mt-red-soft2, #fff5f6);
        --mr-ink:var(--mt-ink, #1f2937); --mr-muted:var(--mt-muted, #6b7280); --mr-line:#e8ebf0;
        --mr-green:#16a34a;
        color:var(--mr-ink); padding-bottom:20px;
    }
    #mvrep .mr-card{ background:#fff; border:1px solid var(--mr-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    #mvrep .mr-label{ display:block; font-size:12.5px; font-weight:700; color:var(--mr-ink); margin:0 0 6px; }
    #mvrep .mr-quick-row{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    #mvrep .mr-quick-row .mr-label{ margin:0 8px 0 0; font-size:14px; }
    #mvrep .mr-qbtn{ height:40px; min-width:120px; padding:0 18px; border:1px solid var(--mr-line); border-radius:9px; background:#fff; color:var(--mr-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #mvrep .mr-qbtn i{ color:var(--mr-red); }
    #mvrep .mr-qbtn:hover{ border-color:var(--mr-red); color:var(--mr-red); }
    #mvrep .mr-qbtn.active{ background:var(--mr-red); border-color:var(--mr-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #mvrep .mr-qbtn.active i{ color:#fff; }

    #mvrep .mr-sep{ height:1px; background:var(--mr-line); margin:16px 0; }

    #mvrep .mr-grid{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)) auto auto; gap:14px; align-items:end; }
    #mvrep .mr-input{ display:flex; align-items:stretch; border:1px solid var(--mr-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #mvrep .mr-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--mr-red); border-right:1px solid var(--mr-line); background:var(--mr-red-soft2); flex-shrink:0; }
    #mvrep .mr-input select,
    #mvrep .mr-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--mr-ink); height:100%; }
    #mvrep .mr-input:focus-within{ border-color:var(--mr-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #mvrep .mr-generate{ height:44px; padding:0 24px; border:none; border-radius:9px; background:var(--mr-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #mvrep .mr-generate:hover{ background:var(--mr-red-dark); }
    #mvrep .mr-reset{ height:44px; padding:0 18px; border:1px solid var(--mr-line); border-radius:9px; background:#fff; color:var(--mr-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #mvrep .mr-reset:hover{ border-color:var(--mr-red); color:var(--mr-red); text-decoration:none; }

    #mvrep .mr-bottom{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; }
    #mvrep .mr-bottom .mr-field{ min-width:220px; }
    #mvrep .mr-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #mvrep .mr-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #mvrep .mr-abtn.print{ background:#fff; border-color:var(--mr-red); color:var(--mr-red); }
    #mvrep .mr-abtn.print:hover{ background:var(--mr-red-soft2); }
    #mvrep .mr-abtn.download{ background:var(--mr-red); color:#fff; }
    #mvrep .mr-abtn.download:hover{ background:var(--mr-red-dark); }
    #mvrep .mr-abtn.export{ background:var(--mr-green); color:#fff; }
    #mvrep .mr-abtn.export:hover{ background:#12823b; }
    #mvrep .mr-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--mr-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #mvrep .mr-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #mvrep .mr-dd .dropdown-menu > li > a:hover{ background:var(--mr-red-soft2); color:var(--mr-red); }
    #mvrep .mr-dd .dropdown-menu > li > a i{ width:18px; color:var(--mr-muted); }

    /* summary cards */
    #mvrep .mr-sums{ display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:16px; margin-top:18px; }
    #mvrep .mr-sum{ display:flex; align-items:center; gap:18px; padding:16px 20px; border-radius:12px; border:1px solid; }
    #mvrep .mr-sum-icon{ font-size:38px; width:54px; text-align:center; flex-shrink:0; }
    #mvrep .mr-sum-label{ font-size:13.5px; font-weight:600; }
    #mvrep .mr-sum-value{ font-size:24px; font-weight:800; color:var(--mr-ink); line-height:1.25; }
    #mvrep .mr-sum-note{ font-size:12px; }
    #mvrep .mr-sum.s1{ background:var(--mr-red-soft2); border-color:#fecdd3; }
    #mvrep .mr-sum.s1 .mr-sum-icon, #mvrep .mr-sum.s1 .mr-sum-label, #mvrep .mr-sum.s1 .mr-sum-note{ color:var(--mr-red); }
    #mvrep .mr-sum.s2{ background:#ecfdf3; border-color:#bbf7d0; }
    #mvrep .mr-sum.s2 .mr-sum-icon, #mvrep .mr-sum.s2 .mr-sum-label, #mvrep .mr-sum.s2 .mr-sum-note{ color:var(--mr-green); }
    #mvrep .mr-sum.s3{ background:#f5f3ff; border-color:#ddd6fe; }
    #mvrep .mr-sum.s3 .mr-sum-icon, #mvrep .mr-sum.s3 .mr-sum-label, #mvrep .mr-sum.s3 .mr-sum-note{ color:#7c3aed; }
    #mvrep .mr-sum.s4{ background:#fff7ed; border-color:#fed7aa; }
    #mvrep .mr-sum.s4 .mr-sum-icon, #mvrep .mr-sum.s4 .mr-sum-label, #mvrep .mr-sum.s4 .mr-sum-note{ color:#ea580c; }

    /* table card */
    #mvrep .mr-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
    #mvrep .mr-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #mvrep .mr-table-title span.ico{ width:36px; height:36px; border-radius:9px; background:var(--mr-red); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:16px; }
    #mvrep .mr-generated{ font-size:12.5px; color:var(--mr-red); }
    #mvrep .mr-generated i{ margin-right:5px; }

    #mvrep table.mr-table{ width:100%; border-collapse:collapse; font-size:12.5px; }
    #mvrep table.mr-table thead th{ background:var(--mr-red-soft2); color:var(--mr-ink); font-weight:700; padding:11px 10px; border-bottom:2px solid var(--mr-red-soft); text-align:left; white-space:nowrap; }
    #mvrep table.mr-table tbody td{ padding:10px; border-bottom:1px solid var(--mr-line); text-align:left; vertical-align:middle; white-space:nowrap; }
    #mvrep table.mr-table tbody tr:hover td{ background:#fcfcfd; }
    #mvrep table.mr-table td.mr-wrap{ white-space:normal; word-break:break-word; min-width:190px; max-width:260px; line-height:1.4; }
    #mvrep table.mr-table td.mr-vehicle{ color:var(--mr-red); font-weight:700; }
    #mvrep .mv-badge{ display:inline-block; min-width:62px; text-align:center; padding:3px 10px; border-radius:6px; font-size:11px; font-weight:800; color:#fff; }
    #mvrep .mv-moving{ background:var(--mr-green); }
    #mvrep .mv-idle{ background:#f59e0b; color:#1f2937; }
    #mvrep .mv-stopped{ background:var(--mr-red); }
    #mvrep .mv-nodata{ background:#d1d5db; color:#374151; }
    #mvrep table.mr-table td.no-data{ text-align:center; padding:28px; color:var(--mr-muted); }

    #mvrep .mr-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #mvrep .mr-showing{ font-size:13px; color:var(--mr-muted); }
    #mvrep .mr-foot .pagination{ margin:0; }
    #mvrep .mr-foot .pagination > li > a,
    #mvrep .mr-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--mr-ink); border-color:var(--mr-line); }
    #mvrep .mr-foot .pagination > .active > span,
    #mvrep .mr-foot .pagination > .active > a{ background:var(--mr-red); border-color:var(--mr-red); color:#fff; }

    @media (max-width:1399px){ #mvrep .mr-grid{ grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:1199px){ #mvrep .mr-sums{ grid-template-columns:1fr 1fr; } }
    @media (max-width:767px){
        #mvrep .mr-grid{ grid-template-columns:1fr 1fr; }
        #mvrep .mr-sums{ grid-template-columns:1fr; }
        #mvrep .mr-btns{ margin-left:0; }
        #mvrep .mr-bottom .mr-field{ min-width:0; width:100%; }
    }
</style>
@stop

@section('content')
<div id="mvrep">
    <form class="mr-card" method="get" action="{{ route('reports.distance_report_movement_summary') }}" id="mrForm">
        <div class="mr-quick-row">
            <span class="mr-label">Quick Date Selection</span>
            <button type="button" class="mr-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="mr-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="mr-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="mr-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="mr-sep"></div>

        <div class="mr-grid">
            <div>
                <label class="mr-label">From Date</label>
                <div class="mr-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="from_date" value="{{ $fromDate }}" class="mr-date">
                </div>
            </div>
            <div>
                <label class="mr-label">To Date</label>
                <div class="mr-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="to_date" value="{{ $toDate }}" class="mr-date">
                </div>
            </div>
            <div>
                <label class="mr-label">Month</label>
                <div class="mr-input"><i class="fa fa-calendar"></i>
                    <select id="mrMonth">
                        @foreach ($monthNames as $mv => $mn)
                            <option value="{{ $mv }}" {{ $selMonth == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="mr-label">Year</label>
                <div class="mr-input"><i class="fa fa-calendar"></i>
                    <select id="mrYear">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" {{ $selYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="mr-label">Vehicle</label>
                <div class="mr-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        @if ($allowAll)
                            <option value="">All Vehicles</option>
                        @endif
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ (int) $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <button type="submit" class="mr-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
            <div>
                <a href="{{ route('reports.distance_report_movement_summary') }}" class="mr-reset"><i class="fa fa-refresh"></i> Reset</a>
            </div>
        </div>

        <div class="mr-bottom">
            <div class="mr-field">
                <label class="mr-label">Vehicle Search</label>
                <div class="mr-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Name / Plate">
                </div>
            </div>

            <div class="mr-btns">
                <button type="button" class="mr-abtn print" id="mrPrint"><i class="fa fa-print"></i> Print</button>
                <div class="mr-dd dropdown">
                    <button type="button" class="mr-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-mr-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-mr-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="mr-dd dropdown">
                    <button type="button" class="mr-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-mr-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-mr-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="mr-sums">
            <div class="mr-sum s1">
                <div class="mr-sum-icon"><i class="fa fa-car"></i></div>
                <div>
                    <div class="mr-sum-label">Total Vehicles</div>
                    <div class="mr-sum-value">{{ number_format($summary['vehicles']) }}</div>
                    <div class="mr-sum-note">(Selected: {{ $selectedDevice ? $selectedDevice->name : 'All Vehicles' }})</div>
                </div>
            </div>
            <div class="mr-sum s2">
                <div class="mr-sum-icon"><i class="fa fa-map-marker"></i></div>
                <div>
                    <div class="mr-sum-label">Total Trips</div>
                    <div class="mr-sum-value">{{ number_format($summary['trips']) }}</div>
                    <div class="mr-sum-note">({{ $selectedDevice ? 'Selected vehicle' : 'Across all vehicles' }})</div>
                </div>
            </div>
            <div class="mr-sum s3">
                <div class="mr-sum-icon"><i class="fa fa-tachometer"></i></div>
                <div>
                    <div class="mr-sum-label">Total KM</div>
                    <div class="mr-sum-value">{{ number_format($summary['distance'], 2) }} km</div>
                    <div class="mr-sum-note">({{ $selectedDevice ? 'Selected vehicle' : 'Across all vehicles' }})</div>
                </div>
            </div>
            <div class="mr-sum s4">
                <div class="mr-sum-icon"><i class="fa fa-clock-o"></i></div>
                <div>
                    <div class="mr-sum-label">Total Operating Time</div>
                    <div class="mr-sum-value">{{ $summary['operating_time'] }}</div>
                    <div class="mr-sum-note">({{ $selectedDevice ? 'Selected vehicle' : 'Across all vehicles' }})</div>
                </div>
            </div>
        </div>
    </form>

    <div class="mr-card" id="movement_summary_table">
        <div class="mr-table-head">
            <div class="mr-table-title"><span class="ico"><i class="fa fa-exchange"></i></span> Movement Summary Details</div>
            <div class="mr-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="table-responsive">
            <table class="mr-table" id="movement_summary_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Vehicle</th>
                    <th>VRN</th>
                    <th>Date</th>
                    <th>Month</th>
                    <th>Year</th>
                    <th>Start Time</th>
                    <th>End Time</th>
                    <th>Duration</th>
                    <th>Distance (km)</th>
                    <th>System Distance (km)</th>
                    <th>Max Speed (km/h)</th>
                    <th>Avg Speed (km/h)</th>
                    <th>Trips</th>
                    <th>Move Type</th>
                    <th>Start Landmark</th>
                    <th>End Landmark</th>
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $row)
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td class="mr-vehicle">{{ $row['vehicle'] }}</td>
                        <td>{{ $row['vrn'] }}</td>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['month'] }}</td>
                        <td>{{ $row['year'] }}</td>
                        <td>{{ $row['start_time'] }}</td>
                        <td>{{ $row['end_time'] }}</td>
                        <td>{{ $row['duration'] }}</td>
                        <td>{{ number_format($row['distance'], 2) }}</td>
                        <td>{{ number_format($row['system_distance'], 2) }}</td>
                        <td>{{ number_format($row['max_speed'], 2) }}</td>
                        <td>{{ number_format($row['avg_speed'], 2) }}</td>
                        <td>{{ $row['trips'] }}</td>
                        <td><span class="mv-badge {{ $moveClass[$row['move_type']] ?? 'mv-nodata' }}">{{ $row['move_type'] }}</span></td>
                        <td class="mr-wrap">{{ $row['start_landmark'] }}</td>
                        <td class="mr-wrap">{{ $row['end_landmark'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="17">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="mr-foot">
            <div class="mr-showing">Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} entries</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#mrForm');
    var TITLE = 'Movement Summary Report';
    var FILE  = 'movement_summary_{{ date('Y-m-d_H-i-s') }}';
    var TODAY = '{{ $today }}';   // server date, so the buttons match the report

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    function setCustom() {
        $('.mr-qbtn').removeClass('active');
        $('.mr-qbtn[data-range=custom]').addClass('active');
    }

    $('.mr-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.mr-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick dates, then "Generate Report"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        $form.find('[name=from_date]').val(ymd(from));
        $form.find('[name=to_date]').val(ymd(to));
        $form.trigger('submit');
    });

    $form.on('change', '.mr-date', setCustom);

    // Month / Year: whole month
    $('#mrMonth, #mrYear').on('change', function () {
        var y = parseInt($('#mrYear').val(), 10), m = parseInt($('#mrMonth').val(), 10);
        $form.find('[name=from_date]').val(ymd(new Date(y, m - 1, 1)));
        $form.find('[name=to_date]').val(ymd(new Date(y, m, 0)));
        setCustom();
    });

    // ---- print / download / export ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#movement_summary_table_data tr').each(function () {
            var row = [];
            $(this).find('th,td').each(function () { row.push(cellText($(this))); });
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
        var win = window.open('', '_blank', 'width=1200,height=780');
        if (!win) return;
        var sums = $('.mr-sums').clone();
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:11px;margin:20px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:18px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:12px;}' +
            '.mr-sums{display:flex;gap:12px;margin-bottom:12px;} .mr-sum{flex:1;border:1px solid #ddd;border-radius:8px;padding:8px 12px;}' +
            '.mr-sum-icon{display:none;} .mr-sum-label{font-weight:bold;color:#6b7280;} .mr-sum-value{font-size:15px;font-weight:bold;} .mr-sum-note{color:#6b7280;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:4px 6px;text-align:left;font-size:10px;}' +
            'th{background:#fdecee;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.mr-generated').text() + ' &middot; ' +
            $form.find('[name=from_date]').val() + ' to ' + $form.find('[name=to_date]').val() + '</div>' +
            $('<div>').append(sums).html() +
            $('<div>').append($('#movement_summary_table_data').clone()).html() +
            '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#mrPrint').on('click', printReport);
    $(document).on('click', '[data-mr-download]', function () {
        $(this).data('mrDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-mr-export]', function () {
        $(this).data('mrExport') === 'csv' ? exportCSV() : exportXLS();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
