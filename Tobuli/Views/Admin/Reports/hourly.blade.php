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
    #hrrep{
        --hr-red:var(--mt-red, #e11d2e); --hr-red-dark:var(--mt-red-dark, #b8141f);
        --hr-red-soft:var(--mt-red-soft, #fdecee); --hr-red-soft2:var(--mt-red-soft2, #fff5f6);
        --hr-ink:var(--mt-ink, #1f2937); --hr-muted:var(--mt-muted, #6b7280); --hr-line:#e8ebf0;
        --hr-green:#16a34a;
        color:var(--hr-ink); padding-bottom:20px;
    }
    #hrrep .hr-card{ background:#fff; border:1px solid var(--hr-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    #hrrep .hr-label{ display:block; font-size:12.5px; font-weight:700; color:var(--hr-ink); margin:0 0 6px; }
    #hrrep .hr-quick-row{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    #hrrep .hr-quick-row .hr-label{ margin:0 8px 0 0; font-size:14px; }
    #hrrep .hr-qbtn{ height:40px; min-width:120px; padding:0 18px; border:1px solid var(--hr-line); border-radius:9px; background:#fff; color:var(--hr-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #hrrep .hr-qbtn i{ color:var(--hr-red); }
    #hrrep .hr-qbtn:hover{ border-color:var(--hr-red); color:var(--hr-red); }
    #hrrep .hr-qbtn.active{ background:var(--hr-red); border-color:var(--hr-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #hrrep .hr-qbtn.active i{ color:#fff; }

    #hrrep .hr-sep{ height:1px; background:var(--hr-line); margin:16px 0; }

    #hrrep .hr-grid{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)) auto auto; gap:14px; align-items:end; }
    #hrrep .hr-input{ display:flex; align-items:stretch; border:1px solid var(--hr-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #hrrep .hr-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--hr-red); border-right:1px solid var(--hr-line); background:var(--hr-red-soft2); flex-shrink:0; }
    #hrrep .hr-input select,
    #hrrep .hr-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--hr-ink); height:100%; }
    #hrrep .hr-input:focus-within{ border-color:var(--hr-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #hrrep .hr-generate{ height:44px; padding:0 24px; border:none; border-radius:9px; background:var(--hr-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #hrrep .hr-generate:hover{ background:var(--hr-red-dark); }
    #hrrep .hr-reset{ height:44px; padding:0 18px; border:1px solid var(--hr-line); border-radius:9px; background:#fff; color:var(--hr-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #hrrep .hr-reset:hover{ border-color:var(--hr-red); color:var(--hr-red); text-decoration:none; }

    #hrrep .hr-bottom{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; }
    #hrrep .hr-bottom .hr-field{ min-width:220px; }
    #hrrep .hr-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #hrrep .hr-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #hrrep .hr-abtn.print{ background:#fff; border-color:var(--hr-red); color:var(--hr-red); }
    #hrrep .hr-abtn.print:hover{ background:var(--hr-red-soft2); }
    #hrrep .hr-abtn.download{ background:var(--hr-red); color:#fff; }
    #hrrep .hr-abtn.download:hover{ background:var(--hr-red-dark); }
    #hrrep .hr-abtn.export{ background:var(--hr-green); color:#fff; }
    #hrrep .hr-abtn.export:hover{ background:#12823b; }
    #hrrep .hr-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--hr-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #hrrep .hr-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #hrrep .hr-dd .dropdown-menu > li > a:hover{ background:var(--hr-red-soft2); color:var(--hr-red); }
    #hrrep .hr-dd .dropdown-menu > li > a i{ width:18px; color:var(--hr-muted); }

    /* summary cards */
    #hrrep .hr-sums{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)); gap:14px; margin-top:18px; }
    #hrrep .hr-sum{ display:flex; align-items:center; gap:18px; padding:16px 20px; border-radius:12px; border:1px solid; }
    #hrrep .hr-sum-icon{ font-size:38px; width:54px; text-align:center; flex-shrink:0; }
    #hrrep .hr-sum-label{ font-size:13.5px; font-weight:600; }
    #hrrep .hr-sum-value{ font-size:24px; font-weight:800; color:var(--hr-ink); line-height:1.25; }
    #hrrep .hr-sum-note{ font-size:12px; }
    #hrrep .hr-sum.s1{ background:var(--hr-red-soft2); border-color:#fecdd3; }
    #hrrep .hr-sum.s1 .hr-sum-icon, #hrrep .hr-sum.s1 .hr-sum-label, #hrrep .hr-sum.s1 .hr-sum-note{ color:var(--hr-red); }
    #hrrep .hr-sum.s2{ background:#ecfdf3; border-color:#bbf7d0; }
    #hrrep .hr-sum.s2 .hr-sum-icon, #hrrep .hr-sum.s2 .hr-sum-label, #hrrep .hr-sum.s2 .hr-sum-note{ color:var(--hr-green); }
    #hrrep .hr-sum.s3{ background:#f5f3ff; border-color:#ddd6fe; }
    #hrrep .hr-sum.s3 .hr-sum-icon, #hrrep .hr-sum.s3 .hr-sum-label, #hrrep .hr-sum.s3 .hr-sum-note{ color:#7c3aed; }
    #hrrep .hr-sum.s4{ background:#fff7ed; border-color:#fed7aa; }
    #hrrep .hr-sum.s4 .hr-sum-icon, #hrrep .hr-sum.s4 .hr-sum-label, #hrrep .hr-sum.s4 .hr-sum-note{ color:#ea580c; }
    #hrrep .hr-sum.s5{ background:#f0f9ff; border-color:#bae6fd; }
    #hrrep .hr-sum.s5 .hr-sum-icon, #hrrep .hr-sum.s5 .hr-sum-label{ color:#0284c7; }
    #hrrep .hr-sum-value{ font-size:22px; }
    #hrrep table.hr-table tfoot td{ padding:11px 10px; font-weight:800; background:var(--hr-red-soft2); border-top:2px solid var(--hr-red-soft); }
    #hrrep .hr-note{ font-size:12px; color:var(--hr-muted); }
    #hrrep .hr-note i{ color:var(--hr-red); margin-right:5px; }
    #hrrep .hr-foot-right{ display:flex; align-items:center; gap:14px; flex-wrap:wrap; }

    /* table card */
    #hrrep .hr-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
    #hrrep .hr-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #hrrep .hr-table-title span.ico{ width:36px; height:36px; border-radius:9px; background:var(--hr-red); color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:16px; }
    #hrrep .hr-generated{ font-size:12.5px; color:var(--hr-red); }
    #hrrep .hr-generated i{ margin-right:5px; }

    #hrrep table.hr-table{ width:100%; border-collapse:collapse; font-size:12.5px; }
    #hrrep table.hr-table thead th{ background:var(--hr-red-soft2); color:var(--hr-ink); font-weight:700; padding:11px 10px; border-bottom:2px solid var(--hr-red-soft); text-align:left; white-space:nowrap; }
    #hrrep table.hr-table tbody td{ padding:10px; border-bottom:1px solid var(--hr-line); text-align:left; vertical-align:middle; white-space:nowrap; }
    #hrrep table.hr-table tbody tr:hover td{ background:#fcfcfd; }
    #hrrep table.hr-table td.hr-wrap{ white-space:normal; word-break:break-word; min-width:190px; max-width:260px; line-height:1.4; }
    #hrrep table.hr-table td.hr-vehicle{ color:var(--hr-red); font-weight:700; }
    #hrrep .eg-badge{ display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; font-size:12px; font-weight:800; }
    #hrrep .eg-on{ background:#ecfdf3; color:var(--hr-green); }
    #hrrep .eg-idle{ background:#fff7ed; color:#ea580c; }
    #hrrep .eg-off{ background:var(--hr-red-soft); color:var(--hr-red); }
    #hrrep .hr-range-note{ font-size:11.5px; color:var(--hr-muted); margin-top:4px; }
    #hrrep table.hr-table td.no-data{ text-align:center; padding:28px; color:var(--hr-muted); }

    #hrrep .hr-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #hrrep .hr-showing{ font-size:13px; color:var(--hr-muted); }
    #hrrep .hr-foot .pagination{ margin:0; }
    #hrrep .hr-foot .pagination > li > a,
    #hrrep .hr-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--hr-ink); border-color:var(--hr-line); }
    #hrrep .hr-foot .pagination > .active > span,
    #hrrep .hr-foot .pagination > .active > a{ background:var(--hr-red); border-color:var(--hr-red); color:#fff; }

    @media (max-width:1399px){ #hrrep .hr-grid{ grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:1199px){ #hrrep .hr-sums{ grid-template-columns:1fr 1fr; } }
    @media (max-width:767px){
        #hrrep .hr-grid{ grid-template-columns:1fr 1fr; }
        #hrrep .hr-sums{ grid-template-columns:1fr; }
        #hrrep .hr-btns{ margin-left:0; }
        #hrrep .hr-bottom .hr-field{ min-width:0; width:100%; }
    }
</style>
@stop

@section('content')
<div id="hrrep">
    <form class="hr-card" method="get" action="{{ route('reports.distance_report_hourly') }}" id="hrForm">
        <input type="hidden" name="to_date" id="hrToDate" value="{{ $toDate }}">

        <div class="hr-quick-row">
            <span class="hr-label">Quick Date Selection</span>
            <button type="button" class="hr-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="hr-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="hr-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="hr-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="hr-sep"></div>

        <div class="hr-grid">
            <div>
                <label class="hr-label">Date</label>
                <div class="hr-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="date" value="{{ $date }}" id="hrDate">
                </div>
                @if ($toDate != $date)
                    <div class="hr-range-note">to {{ date('d M Y', strtotime($toDate)) }}</div>
                @endif
            </div>
            <div>
                <label class="hr-label">Month</label>
                <div class="hr-input"><i class="fa fa-calendar"></i>
                    <select id="hrMonth">
                        @foreach ($monthNames as $mv => $mn)
                            <option value="{{ $mv }}" {{ $selMonth == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="hr-label">Year</label>
                <div class="hr-input"><i class="fa fa-calendar"></i>
                    <select id="hrYear">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" {{ $selYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="hr-label">Time</label>
                <div class="hr-input"><i class="fa fa-clock-o"></i>
                    <select name="time_range">
                        @foreach ($timeRanges as $tv => $tl)
                            <option value="{{ $tv }}" {{ $timeRange == $tv ? 'selected' : '' }}>{{ $tl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="hr-label">Vehicle</label>
                <div class="hr-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="">All Vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ (int) $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <button type="submit" class="hr-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
            <div>
                <a href="{{ route('reports.distance_report_hourly') }}" class="hr-reset"><i class="fa fa-refresh"></i> Reset</a>
            </div>
        </div>

        <div class="hr-bottom">
            <div class="hr-field">
                <label class="hr-label">Vehicle Search</label>
                <div class="hr-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Name / Plate">
                </div>
            </div>
            <div class="hr-btns">
                <button type="button" class="hr-abtn print" id="hrPrint"><i class="fa fa-print"></i> Print</button>
                <div class="hr-dd dropdown">
                    <button type="button" class="hr-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-hr-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-hr-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="hr-dd dropdown">
                    <button type="button" class="hr-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-hr-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-hr-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="hr-sums">
            <div class="hr-sum s1">
                <div class="hr-sum-icon"><i class="fa fa-car"></i></div>
                <div>
                    <div class="hr-sum-label">Total Vehicles</div>
                    <div class="hr-sum-value">{{ number_format($summary['vehicles']) }}</div>
                </div>
            </div>
            <div class="hr-sum s2">
                <div class="hr-sum-icon"><i class="fa fa-road"></i></div>
                <div>
                    <div class="hr-sum-label">Total KM</div>
                    <div class="hr-sum-value">{{ number_format($summary['distance'], 2) }} km</div>
                </div>
            </div>
            <div class="hr-sum s3">
                <div class="hr-sum-icon"><i class="fa fa-tachometer"></i></div>
                <div>
                    <div class="hr-sum-label">Avg. Hourly Distance</div>
                    <div class="hr-sum-value">{{ number_format($summary['avg_hourly'], 2) }} km</div>
                </div>
            </div>
            <div class="hr-sum s4">
                <div class="hr-sum-icon"><i class="fa fa-clock-o"></i></div>
                <div>
                    <div class="hr-sum-label">Operating Hours</div>
                    <div class="hr-sum-value">{{ $summary['operating'] }}</div>
                </div>
            </div>
            <div class="hr-sum s5">
                <div class="hr-sum-icon"><i class="fa fa-dashboard"></i></div>
                <div>
                    <div class="hr-sum-label">Max Speed</div>
                    <div class="hr-sum-value">{{ number_format($summary['max_speed'], 2) }} km/h</div>
                </div>
            </div>
        </div>
    </form>

    <div class="hr-card" id="hourly_report_table">
        <div class="hr-table-head">
            <div class="hr-table-title"><span class="ico"><i class="fa fa-clock-o"></i></span> Hourly Report Details</div>
            <div class="hr-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="table-responsive">
            <table class="hr-table" id="hourly_report_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Date</th>
                    <th>Distance (km)</th>
                    <th>Hour Start</th>
                    <th>Hour End</th>
                    <th>Max Speed (km/h)</th>
                    <th>Min Speed (km/h)</th>
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $hourKey)
                    @php
                        $hourData = $hours[$hourKey] ?? ['km' => 0, 'max' => 0, 'min' => 0];
                        $startTs  = strtotime($hourKey);
                        $endTs    = $startTs + 3600;
                    @endphp
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td>{{ date('Y-m-d', $startTs) }}</td>
                        <td>{{ number_format($hourData['km'], 2) }}</td>
                        <td>{{ date('h:i A', $startTs) }}</td>
                        <td>{{ date('h:i A', $endTs) }}</td>
                        <td>{{ number_format($hourData['max'], 2) }}</td>
                        <td>{{ number_format($hourData['min'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="7">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>

                <tfoot>
                <tr>
                    <td colspan="2">Total</td>
                    <td>{{ number_format($sumKm, 2) }}</td>
                    <td colspan="4"></td>
                </tr>
                </tfoot>
            </table>
        </div>

        <div class="hr-foot">
            <div class="hr-note"><i class="fa fa-info-circle"></i> Distance and speed values are calculated based on your selected time range.</div>
            <div class="hr-foot-right">
                <div class="hr-showing">Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} entries</div>
                <div class="nav-pagination">{!! $items->render() !!}</div>
            </div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#hrForm');
    var TITLE = 'Hourly Report';
    var FILE  = 'hourly_report_{{ date('Y-m-d_H-i-s') }}';
    var TODAY = '{{ $today }}';

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    function setCustom() {
        $('.hr-qbtn').removeClass('active');
        $('.hr-qbtn[data-range=custom]').addClass('active');
    }

    $('.hr-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.hr-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick a date, then "Generate Report"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        $('#hrDate').val(ymd(from));
        $('#hrToDate').val(ymd(to));
        $form.trigger('submit');
    });

    // picking a single date = that day only
    $('#hrDate').on('change', function () {
        $('#hrToDate').val($(this).val());
        setCustom();
    });

    // Month / Year = whole month
    $('#hrMonth, #hrYear').on('change', function () {
        var y = parseInt($('#hrYear').val(), 10), m = parseInt($('#hrMonth').val(), 10);
        $('#hrDate').val(ymd(new Date(y, m - 1, 1)));
        $('#hrToDate').val(ymd(new Date(y, m, 0)));
        setCustom();
    });

    // ---- print / download / export ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#hourly_report_table_data tr').each(function () {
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
        var sums = $('.hr-sums').clone();
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:20px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:18px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:12px;}' +
            '.hr-sums{display:flex;gap:12px;margin-bottom:12px;} .hr-sum{flex:1;border:1px solid #ddd;border-radius:8px;padding:8px 12px;}' +
            '.hr-sum-icon{display:none;} .hr-sum-label{font-weight:bold;color:#6b7280;} .hr-sum-value{font-size:15px;font-weight:bold;} .hr-sum-note{color:#6b7280;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:5px 8px;text-align:left;font-size:11px;}' +
            'th{background:#fdecee;} .fa{display:none;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.hr-generated').text() + ' &middot; ' +
            $('#hrDate').val() + ' to ' + $('#hrToDate').val() + '</div>' +
            $('<div>').append(sums).html() +
            $('<div>').append($('#hourly_report_table_data').clone()).html() +
            '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#hrPrint').on('click', printReport);
    $(document).on('click', '[data-hr-download]', function () {
        $(this).data('hrDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-hr-export]', function () {
        $(this).data('hrExport') === 'csv' ? exportCSV() : exportXLS();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
