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
    #egrep{
        --er-red:var(--mt-red, #e11d2e); --er-red-dark:var(--mt-red-dark, #b8141f);
        --er-red-soft:var(--mt-red-soft, #fdecee); --er-red-soft2:var(--mt-red-soft2, #fff5f6);
        --er-ink:var(--mt-ink, #1f2937); --er-muted:var(--mt-muted, #6b7280); --er-line:#e8ebf0;
        --er-green:#16a34a;
        color:var(--er-ink); padding-bottom:20px;
    }
    #egrep .er-card{ background:#fff; border:1px solid var(--er-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    #egrep .er-label{ display:block; font-size:12.5px; font-weight:700; color:var(--er-ink); margin:0 0 6px; }
    #egrep .er-quick-row{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    #egrep .er-quick-row .er-label{ margin:0 8px 0 0; font-size:14px; }
    #egrep .er-qbtn{ height:40px; min-width:120px; padding:0 18px; border:1px solid var(--er-line); border-radius:9px; background:#fff; color:var(--er-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #egrep .er-qbtn i{ color:var(--er-red); }
    #egrep .er-qbtn:hover{ border-color:var(--er-red); color:var(--er-red); }
    #egrep .er-qbtn.active{ background:var(--er-red); border-color:var(--er-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #egrep .er-qbtn.active i{ color:#fff; }

    #egrep .er-sep{ height:1px; background:var(--er-line); margin:16px 0; }

    #egrep .er-grid{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)) auto auto; gap:14px; align-items:end; }
    #egrep .er-input{ display:flex; align-items:stretch; border:1px solid var(--er-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #egrep .er-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--er-red); border-right:1px solid var(--er-line); background:var(--er-red-soft2); flex-shrink:0; }
    #egrep .er-input select,
    #egrep .er-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--er-ink); height:100%; }
    #egrep .er-input:focus-within{ border-color:var(--er-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #egrep .er-generate{ height:44px; padding:0 24px; border:none; border-radius:9px; background:var(--er-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #egrep .er-generate:hover{ background:var(--er-red-dark); }
    #egrep .er-reset{ height:44px; padding:0 18px; border:1px solid var(--er-line); border-radius:9px; background:#fff; color:var(--er-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #egrep .er-reset:hover{ border-color:var(--er-red); color:var(--er-red); text-decoration:none; }

    #egrep .er-bottom{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; }
    #egrep .er-bottom .er-field{ min-width:220px; }
    #egrep .er-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #egrep .er-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #egrep .er-abtn.print{ background:#fff; border-color:var(--er-red); color:var(--er-red); }
    #egrep .er-abtn.print:hover{ background:var(--er-red-soft2); }
    #egrep .er-abtn.download{ background:var(--er-red); color:#fff; }
    #egrep .er-abtn.download:hover{ background:var(--er-red-dark); }
    #egrep .er-abtn.export{ background:var(--er-green); color:#fff; }
    #egrep .er-abtn.export:hover{ background:#12823b; }
    #egrep .er-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--er-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #egrep .er-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #egrep .er-dd .dropdown-menu > li > a:hover{ background:var(--er-red-soft2); color:var(--er-red); }
    #egrep .er-dd .dropdown-menu > li > a i{ width:18px; color:var(--er-muted); }

    /* summary cards */
    #egrep .er-sums{ display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:16px; margin-top:18px; }
    #egrep .er-sum{ display:flex; align-items:center; gap:18px; padding:16px 20px; border-radius:12px; border:1px solid; }
    #egrep .er-sum-icon{ font-size:38px; width:54px; text-align:center; flex-shrink:0; }
    #egrep .er-sum-label{ font-size:13.5px; font-weight:600; }
    #egrep .er-sum-value{ font-size:24px; font-weight:800; color:var(--er-ink); line-height:1.25; }
    #egrep .er-sum-note{ font-size:12px; }
    #egrep .er-sum.s1{ background:var(--er-red-soft2); border-color:#fecdd3; }
    #egrep .er-sum.s1 .er-sum-icon, #egrep .er-sum.s1 .er-sum-label, #egrep .er-sum.s1 .er-sum-note{ color:var(--er-red); }
    #egrep .er-sum.s2{ background:#ecfdf3; border-color:#bbf7d0; }
    #egrep .er-sum.s2 .er-sum-icon, #egrep .er-sum.s2 .er-sum-label, #egrep .er-sum.s2 .er-sum-note{ color:var(--er-green); }
    #egrep .er-sum.s3{ background:#f5f3ff; border-color:#ddd6fe; }
    #egrep .er-sum.s3 .er-sum-icon, #egrep .er-sum.s3 .er-sum-label, #egrep .er-sum.s3 .er-sum-note{ color:#7c3aed; }
    #egrep .er-sum.s4{ background:#fff7ed; border-color:#fed7aa; }
    #egrep .er-sum.s4 .er-sum-icon, #egrep .er-sum.s4 .er-sum-label, #egrep .er-sum.s4 .er-sum-note{ color:#ea580c; }

    /* table card */
    #egrep .er-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
    #egrep .er-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #egrep .er-table-title span.ico{ width:36px; height:36px; border-radius:9px; background:var(--er-red); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:16px; }
    #egrep .er-generated{ font-size:12.5px; color:var(--er-red); }
    #egrep .er-generated i{ margin-right:5px; }

    #egrep table.er-table{ width:100%; border-collapse:collapse; font-size:12.5px; }
    #egrep table.er-table thead th{ background:var(--er-red-soft2); color:var(--er-ink); font-weight:700; padding:11px 10px; border-bottom:2px solid var(--er-red-soft); text-align:left; white-space:nowrap; }
    #egrep table.er-table tbody td{ padding:10px; border-bottom:1px solid var(--er-line); text-align:left; vertical-align:middle; white-space:nowrap; }
    #egrep table.er-table tbody tr:hover td{ background:#fcfcfd; }
    #egrep table.er-table td.er-wrap{ white-space:normal; word-break:break-word; min-width:190px; max-width:260px; line-height:1.4; }
    #egrep table.er-table td.er-vehicle{ color:var(--er-red); font-weight:700; }
    #egrep .eg-badge{ display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:12px; font-weight:800; }
    #egrep .eg-on{ background:#ecfdf3; color:var(--er-green); }
    #egrep .eg-idle{ background:#fff7ed; color:#ea580c; }
    #egrep .eg-off{ background:var(--er-red-soft); color:var(--er-red); }
    #egrep .er-range-note{ font-size:11.5px; color:var(--er-muted); margin-top:4px; }
    #egrep table.er-table td.no-data{ text-align:center; padding:28px; color:var(--er-muted); }

    #egrep .er-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #egrep .er-showing{ font-size:13px; color:var(--er-muted); }
    #egrep .er-foot .pagination{ margin:0; }
    #egrep .er-foot .pagination > li > a,
    #egrep .er-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--er-ink); border-color:var(--er-line); }
    #egrep .er-foot .pagination > .active > span,
    #egrep .er-foot .pagination > .active > a{ background:var(--er-red); border-color:var(--er-red); color:#fff; }

    @media (max-width:1399px){ #egrep .er-grid{ grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:1199px){ #egrep .er-sums{ grid-template-columns:1fr 1fr; } }
    @media (max-width:767px){
        #egrep .er-grid{ grid-template-columns:1fr 1fr; }
        #egrep .er-sums{ grid-template-columns:1fr; }
        #egrep .er-btns{ margin-left:0; }
        #egrep .er-bottom .er-field{ min-width:0; width:100%; }
    }
</style>
@stop

@section('content')
<div id="egrep">
    <form class="er-card" method="get" action="{{ route('reports.distance_report_objects') }}" id="erForm">
        <input type="hidden" name="to_date" id="erToDate" value="{{ $toDate }}">

        <div class="er-quick-row">
            <span class="er-label">Quick Date Selection</span>
            <button type="button" class="er-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="er-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="er-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="er-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="er-sep"></div>

        <div class="er-grid">
            <div>
                <label class="er-label">Date</label>
                <div class="er-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="date" value="{{ $date }}" id="erDate">
                </div>
                @if ($toDate != $date)
                    <div class="er-range-note">to {{ date('d M Y', strtotime($toDate)) }}</div>
                @endif
            </div>
            <div>
                <label class="er-label">Month</label>
                <div class="er-input"><i class="fa fa-calendar"></i>
                    <select id="erMonth">
                        @foreach ($monthNames as $mv => $mn)
                            <option value="{{ $mv }}" {{ $selMonth == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="er-label">Year</label>
                <div class="er-input"><i class="fa fa-calendar"></i>
                    <select id="erYear">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" {{ $selYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="er-label">Time</label>
                <div class="er-input"><i class="fa fa-clock-o"></i>
                    <select name="time_range">
                        @foreach ($timeRanges as $tv => $tl)
                            <option value="{{ $tv }}" {{ $timeRange == $tv ? 'selected' : '' }}>{{ $tl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="er-label">Vehicle</label>
                <div class="er-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="">All Vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ (int) $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <button type="submit" class="er-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
            <div>
                <a href="{{ route('reports.distance_report_objects') }}" class="er-reset"><i class="fa fa-refresh"></i> Reset</a>
            </div>
        </div>

        <div class="er-bottom">
            <div class="er-field">
                <label class="er-label">Vehicle Search</label>
                <div class="er-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Name / Plate">
                </div>
            </div>
            <div class="er-field">
                <label class="er-label">Status</label>
                <div class="er-input"><i class="fa fa-filter"></i>
                    <select name="status">
                        <option value="">All Status</option>
                        <option value="on" {{ request('status') === 'on' ? 'selected' : '' }}>On</option>
                        <option value="off" {{ request('status') === 'off' ? 'selected' : '' }}>Off</option>
                        <option value="idle" {{ request('status') === 'idle' ? 'selected' : '' }}>Idle</option>
                    </select>
                </div>
            </div>

            <div class="er-btns">
                <button type="button" class="er-abtn print" id="erPrint"><i class="fa fa-print"></i> Print</button>
                <div class="er-dd dropdown">
                    <button type="button" class="er-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-er-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-er-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="er-dd dropdown">
                    <button type="button" class="er-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-er-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-er-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="er-sums">
            <div class="er-sum s1">
                <div class="er-sum-icon"><i class="fa fa-cogs"></i></div>
                <div>
                    <div class="er-sum-label">Total Engine On</div>
                    <div class="er-sum-value">{{ $totals['on'] }}</div>
                    <div class="er-sum-note">(hh:mm:ss)</div>
                </div>
            </div>
            <div class="er-sum s2">
                <div class="er-sum-icon"><i class="fa fa-power-off"></i></div>
                <div>
                    <div class="er-sum-label">Total Engine Off</div>
                    <div class="er-sum-value">{{ $totals['off'] }}</div>
                    <div class="er-sum-note">(hh:mm:ss)</div>
                </div>
            </div>
            <div class="er-sum s3">
                <div class="er-sum-icon"><i class="fa fa-clock-o"></i></div>
                <div>
                    <div class="er-sum-label">Total Idle Time</div>
                    <div class="er-sum-value">{{ $totals['idle'] }}</div>
                    <div class="er-sum-note">(hh:mm:ss)</div>
                </div>
            </div>
            <div class="er-sum s4">
                <div class="er-sum-icon"><i class="fa fa-car"></i></div>
                <div>
                    <div class="er-sum-label">Total Events</div>
                    <div class="er-sum-value">{{ number_format($events) }}</div>
                    <div class="er-sum-note">(On/Off Events)</div>
                </div>
            </div>
        </div>
    </form>

    <div class="er-card" id="objects_report_table">
        <div class="er-table-head">
            <div class="er-table-title"><span class="ico"><i class="fa fa-power-off"></i></span> Engine Report Details</div>
            <div class="er-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="table-responsive">
            <table class="er-table" id="objects_report_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Vehicle</th>
                    <th>Status</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Duration</th>
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $seg)
                    @php
                        $st   = strtolower($seg['status']);
                        $from = strtotime($seg['from']);
                        $to   = strtotime($seg['to']);
                    @endphp
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td class="er-vehicle">{{ $seg['vehicle'] }}</td>
                        <td><span class="eg-badge eg-{{ $st }}"><i class="fa fa-power-off"></i> {{ $seg['status'] }}</span></td>
                        <td>{{ date('d M Y', $from) }}<br>{{ date('h:i:s a', $from) }}</td>
                        <td>{{ date('d M Y', $to) }}<br>{{ date('h:i:s a', $to) }}</td>
                        <td>{{ sprintf('%02d:%02d:%02d', intdiv($seg['duration'], 3600), intdiv($seg['duration'] % 3600, 60), $seg['duration'] % 60) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="6">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="er-foot">
            <div class="er-showing"><i class="fa fa-info-circle"></i> Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} entries</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#erForm');
    var TITLE = 'Engine Report';
    var FILE  = 'engine_report_{{ date('Y-m-d_H-i-s') }}';
    var TODAY = '{{ $today }}';

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    function setCustom() {
        $('.er-qbtn').removeClass('active');
        $('.er-qbtn[data-range=custom]').addClass('active');
    }

    $('.er-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.er-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick a date, then "Generate Report"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        $('#erDate').val(ymd(from));
        $('#erToDate').val(ymd(to));
        $form.trigger('submit');
    });

    // picking a single date = that day only
    $('#erDate').on('change', function () {
        $('#erToDate').val($(this).val());
        setCustom();
    });

    // Month / Year = whole month
    $('#erMonth, #erYear').on('change', function () {
        var y = parseInt($('#erYear').val(), 10), m = parseInt($('#erMonth').val(), 10);
        $('#erDate').val(ymd(new Date(y, m - 1, 1)));
        $('#erToDate').val(ymd(new Date(y, m, 0)));
        setCustom();
    });

    // ---- print / download / export ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#objects_report_table_data tr').each(function () {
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
        var win = window.open('', '_blank', 'width=1100,height=780');
        if (!win) return;
        var sums = $('.er-sums').clone();
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:20px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:18px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:12px;}' +
            '.er-sums{display:flex;gap:12px;margin-bottom:12px;} .er-sum{flex:1;border:1px solid #ddd;border-radius:8px;padding:8px 12px;}' +
            '.er-sum-icon{display:none;} .er-sum-label{font-weight:bold;color:#6b7280;} .er-sum-value{font-size:15px;font-weight:bold;} .er-sum-note{color:#6b7280;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:5px 8px;text-align:left;font-size:11px;}' +
            'th{background:#fdecee;} .fa{display:none;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.er-generated').text() + ' &middot; ' +
            $('#erDate').val() + ' to ' + $('#erToDate').val() + '</div>' +
            $('<div>').append(sums).html() +
            $('<div>').append($('#objects_report_table_data').clone()).html() +
            '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#erPrint').on('click', printReport);
    $(document).on('click', '[data-er-download]', function () {
        $(this).data('erDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-er-export]', function () {
        $(this).data('erExport') === 'csv' ? exportCSV() : exportXLS();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
