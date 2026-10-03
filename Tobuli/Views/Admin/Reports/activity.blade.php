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

    $fromTs = strtotime($fromDate) ?: time();
    $selMonth = date('m', $fromTs);
    $selYear  = (int) date('Y', $fromTs);
    if (!in_array($selYear, $years)) $years[] = $selYear;
    sort($years);
@endphp

@section('styles')
<style>
    #actrep{
        --ar-red:var(--mt-red, #e11d2e); --ar-red-dark:var(--mt-red-dark, #b8141f);
        --ar-red-soft:var(--mt-red-soft, #fdecee); --ar-red-soft2:var(--mt-red-soft2, #fff5f6);
        --ar-ink:var(--mt-ink, #1f2937); --ar-muted:var(--mt-muted, #6b7280); --ar-line:#e8ebf0;
        --ar-green:#16a34a;
        color:var(--ar-ink); padding-bottom:20px;
    }
    #actrep .ar-card{ background:#fff; border:1px solid var(--ar-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    #actrep .ar-label{ display:block; font-size:12.5px; font-weight:700; color:var(--ar-ink); margin:0 0 6px; }
    #actrep .ar-quick-row{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    #actrep .ar-quick-row .ar-label{ margin:0 8px 0 0; font-size:14px; }
    #actrep .ar-qbtn{ height:40px; min-width:120px; padding:0 18px; border:1px solid var(--ar-line); border-radius:9px; background:#fff; color:var(--ar-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #actrep .ar-qbtn i{ color:var(--ar-red); }
    #actrep .ar-qbtn:hover{ border-color:var(--ar-red); color:var(--ar-red); }
    #actrep .ar-qbtn.active{ background:var(--ar-red); border-color:var(--ar-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #actrep .ar-qbtn.active i{ color:#fff; }

    #actrep .ar-sep{ height:1px; background:var(--ar-line); margin:16px 0; }

    #actrep .ar-grid{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)) auto auto; gap:14px; align-items:end; }
    #actrep .ar-input{ display:flex; align-items:stretch; border:1px solid var(--ar-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #actrep .ar-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--ar-red); border-right:1px solid var(--ar-line); background:var(--ar-red-soft2); flex-shrink:0; }
    #actrep .ar-input select,
    #actrep .ar-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--ar-ink); height:100%; }
    #actrep .ar-input:focus-within{ border-color:var(--ar-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #actrep .ar-generate{ height:44px; padding:0 24px; border:none; border-radius:9px; background:var(--ar-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #actrep .ar-generate:hover{ background:var(--ar-red-dark); }
    #actrep .ar-reset{ height:44px; padding:0 18px; border:1px solid var(--ar-line); border-radius:9px; background:#fff; color:var(--ar-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #actrep .ar-reset:hover{ border-color:var(--ar-red); color:var(--ar-red); text-decoration:none; }

    #actrep .ar-bottom{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; }
    #actrep .ar-bottom .ar-field{ min-width:220px; }
    #actrep .ar-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #actrep .ar-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #actrep .ar-abtn.print{ background:#fff; border-color:var(--ar-red); color:var(--ar-red); }
    #actrep .ar-abtn.print:hover{ background:var(--ar-red-soft2); }
    #actrep .ar-abtn.download{ background:var(--ar-red); color:#fff; }
    #actrep .ar-abtn.download:hover{ background:var(--ar-red-dark); }
    #actrep .ar-abtn.export{ background:var(--ar-green); color:#fff; }
    #actrep .ar-abtn.export:hover{ background:#12823b; }
    #actrep .ar-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--ar-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #actrep .ar-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #actrep .ar-dd .dropdown-menu > li > a:hover{ background:var(--ar-red-soft2); color:var(--ar-red); }
    #actrep .ar-dd .dropdown-menu > li > a i{ width:18px; color:var(--ar-muted); }

    /* summary cards */
    #actrep .ar-sums{ display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:16px; margin-top:18px; }
    #actrep .ar-sum{ display:flex; align-items:center; gap:18px; padding:16px 20px; border-radius:12px; border:1px solid; }
    #actrep .ar-sum-icon{ font-size:38px; width:54px; text-align:center; flex-shrink:0; }
    #actrep .ar-sum-label{ font-size:13.5px; font-weight:600; }
    #actrep .ar-sum-value{ font-size:24px; font-weight:800; color:var(--ar-ink); line-height:1.25; }
    #actrep .ar-sum-note{ font-size:12px; }
    #actrep .ar-sum.s1{ background:var(--ar-red-soft2); border-color:#fecdd3; }
    #actrep .ar-sum.s1 .ar-sum-icon, #actrep .ar-sum.s1 .ar-sum-label, #actrep .ar-sum.s1 .ar-sum-note{ color:var(--ar-red); }
    #actrep .ar-sum.s2{ background:#ecfdf3; border-color:#bbf7d0; }
    #actrep .ar-sum.s2 .ar-sum-icon, #actrep .ar-sum.s2 .ar-sum-label, #actrep .ar-sum.s2 .ar-sum-note{ color:var(--ar-green); }
    #actrep .ar-sum.s3{ background:#f5f3ff; border-color:#ddd6fe; }
    #actrep .ar-sum.s3 .ar-sum-icon, #actrep .ar-sum.s3 .ar-sum-label, #actrep .ar-sum.s3 .ar-sum-note{ color:#7c3aed; }
    #actrep .ar-sum.s4{ background:#fff7ed; border-color:#fed7aa; }
    #actrep .ar-sum.s4 .ar-sum-icon, #actrep .ar-sum.s4 .ar-sum-label, #actrep .ar-sum.s4 .ar-sum-note{ color:#ea580c; }

    /* table card */
    #actrep .ar-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
    #actrep .ar-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #actrep .ar-table-title span.ico{ width:36px; height:36px; border-radius:9px; background:var(--ar-red); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:16px; }
    #actrep .ar-generated{ font-size:12.5px; color:var(--ar-red); }
    #actrep .ar-generated i{ margin-right:5px; }

    #actrep table.ar-table{ width:100%; border-collapse:collapse; font-size:12.5px; }
    #actrep table.ar-table thead th{ background:var(--ar-red-soft2); color:var(--ar-ink); font-weight:700; padding:11px 10px; border-bottom:2px solid var(--ar-red-soft); text-align:left; white-space:nowrap; }
    #actrep table.ar-table tbody td{ padding:10px; border-bottom:1px solid var(--ar-line); text-align:left; vertical-align:middle; white-space:nowrap; }
    #actrep table.ar-table tbody tr:hover td{ background:#fcfcfd; }
    #actrep table.ar-table td.ar-wrap{ white-space:normal; word-break:break-word; min-width:190px; max-width:260px; line-height:1.4; }
    #actrep table.ar-table td.ar-vehicle{ color:var(--ar-red); font-weight:700; }
    #actrep table.ar-table td.no-data{ text-align:center; padding:28px; color:var(--ar-muted); }

    #actrep .ar-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #actrep .ar-showing{ font-size:13px; color:var(--ar-muted); }
    #actrep .ar-foot .pagination{ margin:0; }
    #actrep .ar-foot .pagination > li > a,
    #actrep .ar-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--ar-ink); border-color:var(--ar-line); }
    #actrep .ar-foot .pagination > .active > span,
    #actrep .ar-foot .pagination > .active > a{ background:var(--ar-red); border-color:var(--ar-red); color:#fff; }

    @media (max-width:1399px){ #actrep .ar-grid{ grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:1199px){ #actrep .ar-sums{ grid-template-columns:1fr 1fr; } }
    @media (max-width:767px){
        #actrep .ar-grid{ grid-template-columns:1fr 1fr; }
        #actrep .ar-sums{ grid-template-columns:1fr; }
        #actrep .ar-btns{ margin-left:0; }
        #actrep .ar-bottom .ar-field{ min-width:0; width:100%; }
    }
</style>
@stop

@section('content')
<div id="actrep">
    <form class="ar-card" method="get" action="{{ route('reports.distance_report_activity') }}" id="arForm">
        <div class="ar-quick-row">
            <span class="ar-label">Quick Date Selection</span>
            <button type="button" class="ar-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="ar-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="ar-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="ar-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="ar-sep"></div>

        <div class="ar-grid">
            <div>
                <label class="ar-label">From Date</label>
                <div class="ar-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="from_date" value="{{ $fromDate }}" class="ar-date">
                </div>
            </div>
            <div>
                <label class="ar-label">To Date</label>
                <div class="ar-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="to_date" value="{{ $toDate }}" class="ar-date">
                </div>
            </div>
            <div>
                <label class="ar-label">Month</label>
                <div class="ar-input"><i class="fa fa-calendar"></i>
                    <select id="arMonth">
                        @foreach ($monthNames as $mv => $mn)
                            <option value="{{ $mv }}" {{ $selMonth == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="ar-label">Year</label>
                <div class="ar-input"><i class="fa fa-calendar"></i>
                    <select id="arYear">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" {{ $selYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="ar-label">Vehicle</label>
                <div class="ar-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="">All Vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ (int) $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <button type="submit" class="ar-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
            <div>
                <a href="{{ route('reports.distance_report_activity') }}" class="ar-reset"><i class="fa fa-refresh"></i> Reset</a>
            </div>
        </div>

        <div class="ar-bottom">
            <div class="ar-field">
                <label class="ar-label">Vehicle Search</label>
                <div class="ar-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Name / Plate">
                </div>
            </div>
            <div class="ar-field">
                <label class="ar-label">Min Distance (KM)</label>
                <div class="ar-input"><i class="fa fa-road"></i>
                    <input type="number" name="min_distance" value="{{ $minDist ?: '' }}" placeholder="0" step="0.1" min="0">
                </div>
            </div>

            <div class="ar-btns">
                <button type="button" class="ar-abtn print" id="arPrint"><i class="fa fa-print"></i> Print</button>
                <div class="ar-dd dropdown">
                    <button type="button" class="ar-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-ar-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-ar-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="ar-dd dropdown">
                    <button type="button" class="ar-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-ar-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-ar-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="ar-sums">
            <div class="ar-sum s1">
                <div class="ar-sum-icon"><i class="fa fa-car"></i></div>
                <div>
                    <div class="ar-sum-label">Total Vehicles</div>
                    <div class="ar-sum-value">{{ number_format($summary['vehicles']) }}</div>
                    <div class="ar-sum-note">(Selected: {{ $selectedDevice ? $selectedDevice->name : 'All Vehicles' }})</div>
                </div>
            </div>
            <div class="ar-sum s2">
                <div class="ar-sum-icon"><i class="fa fa-map-marker"></i></div>
                <div>
                    <div class="ar-sum-label">Total Trips</div>
                    <div class="ar-sum-value">{{ number_format($summary['trips']) }}</div>
                    <div class="ar-sum-note">(Across all vehicles)</div>
                </div>
            </div>
            <div class="ar-sum s3">
                <div class="ar-sum-icon"><i class="fa fa-road"></i></div>
                <div>
                    <div class="ar-sum-label">Total KM</div>
                    <div class="ar-sum-value">{{ number_format($summary['distance'], 2) }} km</div>
                    <div class="ar-sum-note">(Across all vehicles)</div>
                </div>
            </div>
            <div class="ar-sum s4">
                <div class="ar-sum-icon"><i class="fa fa-clock-o"></i></div>
                <div>
                    <div class="ar-sum-label">Total Stop Time</div>
                    <div class="ar-sum-value">{{ $summary['stop_time'] }}</div>
                    <div class="ar-sum-note">(Across all vehicles)</div>
                </div>
            </div>
        </div>
    </form>

    <div class="ar-card" id="activity_report_table">
        <div class="ar-table-head">
            <div class="ar-table-title"><span class="ico"><i class="fa fa-list-alt"></i></span> Vehicle Activity Details</div>
            <div class="ar-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="table-responsive">
            <table class="ar-table" id="activity_report_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Vehicle</th>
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
                        <td>{{ $si++ }}</td>
                        <td class="ar-vehicle">{{ $row['vehicle'] }}</td>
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
                        <td class="ar-wrap">{{ $row['earliest_landmark'] }}</td>
                        <td class="ar-wrap">{{ $row['latest_landmark'] }}</td>
                        <td>{{ $row['last_seen'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="15">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="ar-foot">
            <div class="ar-showing">Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} entries</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#arForm');
    var TITLE = 'Vehicle Activity Report';
    var FILE  = 'vehicle_activity_{{ date('Y-m-d_H-i-s') }}';
    var TODAY = '{{ $today }}';   // server date, so the buttons match the report

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    function setCustom() {
        $('.ar-qbtn').removeClass('active');
        $('.ar-qbtn[data-range=custom]').addClass('active');
    }

    $('.ar-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.ar-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick dates, then "Generate Report"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        $form.find('[name=from_date]').val(ymd(from));
        $form.find('[name=to_date]').val(ymd(to));
        $form.trigger('submit');
    });

    $form.on('change', '.ar-date', setCustom);

    // Month / Year: whole month
    $('#arMonth, #arYear').on('change', function () {
        var y = parseInt($('#arYear').val(), 10), m = parseInt($('#arMonth').val(), 10);
        $form.find('[name=from_date]').val(ymd(new Date(y, m - 1, 1)));
        $form.find('[name=to_date]').val(ymd(new Date(y, m, 0)));
        setCustom();
    });

    // ---- print / download / export ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#activity_report_table_data tr').each(function () {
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
        var sums = $('.ar-sums').clone();
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:11px;margin:20px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:18px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:12px;}' +
            '.ar-sums{display:flex;gap:12px;margin-bottom:12px;} .ar-sum{flex:1;border:1px solid #ddd;border-radius:8px;padding:8px 12px;}' +
            '.ar-sum-icon{display:none;} .ar-sum-label{font-weight:bold;color:#6b7280;} .ar-sum-value{font-size:15px;font-weight:bold;} .ar-sum-note{color:#6b7280;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:4px 6px;text-align:left;font-size:10px;}' +
            'th{background:#fdecee;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.ar-generated').text() + ' &middot; ' +
            $form.find('[name=from_date]').val() + ' to ' + $form.find('[name=to_date]').val() + '</div>' +
            $('<div>').append(sums).html() +
            $('<div>').append($('#activity_report_table_data').clone()).html() +
            '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#arPrint').on('click', printReport);
    $(document).on('click', '[data-ar-download]', function () {
        $(this).data('arDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-ar-export]', function () {
        $(this).data('arExport') === 'csv' ? exportCSV() : exportXLS();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
