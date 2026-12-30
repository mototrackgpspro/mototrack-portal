@extends('admin::Layouts.default')

@php
    // 12:00 AM ... 11:30 PM every 30 min, plus 11:59 PM
    $times = [];
    for ($m = 0; $m < 24 * 60; $m += 30) {
        $times[sprintf('%02d:%02d', intdiv($m, 60), $m % 60)] = date('h:i A', mktime(intdiv($m, 60), $m % 60));
    }
    $times['23:59'] = '11:59 PM';
    foreach ([$startTime, $endTime] as $t) {
        if (!isset($times[$t])) $times[$t] = date('h:i A', strtotime($t));
    }
    ksort($times);

    // which quick button is active
    $wholeDay  = $startTime == '00:00' && $endTime == '23:59';
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $last7From = date('Y-m-d', strtotime($today . ' -6 days'));
    if ($wholeDay && $startDate == $today && $endDate == $today)              $activeRange = 'today';
    elseif ($wholeDay && $startDate == $yesterday && $endDate == $yesterday)  $activeRange = 'yesterday';
    elseif ($wholeDay && $startDate == $last7From && $endDate == $today)      $activeRange = 'last7';
    else                                                                      $activeRange = 'custom';

    $pageFirst = $items->firstItem() ?: 0;
    $pageLast  = $items->lastItem() ?: 0;
@endphp

@section('styles')
<style>
    #dlrep{
        --dl-red:var(--mt-red, #e11d2e); --dl-red-dark:var(--mt-red-dark, #b8141f);
        --dl-red-soft:var(--mt-red-soft, #fdecee); --dl-red-soft2:var(--mt-red-soft2, #fff5f6);
        --dl-ink:var(--mt-ink, #1f2937); --dl-muted:var(--mt-muted, #6b7280); --dl-line:#e8ebf0;
        --dl-green:#16a34a;
        color:var(--dl-ink); padding-bottom:20px;
    }
    #dlrep .dl-card{ background:#fff; border:1px solid var(--dl-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }
    #dlrep .dl-label{ display:block; font-size:12.5px; font-weight:700; color:var(--dl-ink); margin:0 0 6px; }

    #dlrep .dl-input{ display:flex; align-items:stretch; border:1px solid var(--dl-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #dlrep .dl-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--dl-red); border-right:1px solid var(--dl-line); background:var(--dl-red-soft2); flex-shrink:0; }
    #dlrep .dl-input select,
    #dlrep .dl-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--dl-ink); height:100%; }
    #dlrep .dl-input:focus-within{ border-color:var(--dl-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #dlrep .dl-top{ display:grid; grid-template-columns:minmax(0, 1fr) minmax(0, 1.2fr) auto auto; gap:14px; align-items:end; }
    #dlrep .dl-apply{ height:42px; padding:0 18px; border:none; border-radius:9px; background:var(--dl-red); color:#fff; font-weight:700; font-size:13.5px;
        display:inline-flex; align-items:center; gap:8px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #dlrep .dl-apply:hover{ background:var(--dl-red-dark); }
    #dlrep .dl-reset{ height:42px; padding:0 14px; border:1px solid var(--dl-line); border-radius:9px; background:#fff; color:var(--dl-ink); font-weight:700; font-size:13.5px;
        display:inline-flex; align-items:center; gap:6px; white-space:nowrap; text-decoration:none; }
    #dlrep .dl-reset:hover{ border-color:var(--dl-red); color:var(--dl-red); text-decoration:none; }

    #dlrep .dl-quick{ display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:10px; margin-top:16px; }
    #dlrep .dl-qbtn{ height:42px; border:1px solid var(--dl-line); border-radius:9px; background:#fff; color:var(--dl-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #dlrep .dl-qbtn i{ color:var(--dl-red); }
    #dlrep .dl-qbtn:hover{ border-color:var(--dl-red); color:var(--dl-red); }
    #dlrep .dl-qbtn.active{ background:var(--dl-red); border-color:var(--dl-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #dlrep .dl-qbtn.active i{ color:#fff; }

    #dlrep .dl-range{ margin-top:14px; }
    #dlrep .dl-row{ display:grid; grid-template-columns:100px repeat(4, minmax(0, 1fr)); gap:14px; align-items:end; padding:8px 0; }
    #dlrep .dl-row + .dl-row{ border-top:1px dashed var(--dl-line); }
    #dlrep .dl-row-label{ height:64px; border-radius:10px; background:var(--dl-red-soft2); display:flex; align-items:center; padding-left:16px; font-weight:800; font-size:15px; }

    #dlrep .dl-actions{ display:flex; justify-content:flex-end; gap:10px; margin-top:14px; padding-top:14px; border-top:1px solid var(--dl-line); flex-wrap:wrap; }
    #dlrep .dl-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #dlrep .dl-abtn.print{ background:#fff; border-color:var(--dl-red); color:var(--dl-red); }
    #dlrep .dl-abtn.print:hover{ background:var(--dl-red-soft2); }
    #dlrep .dl-abtn.download{ background:var(--dl-red); color:#fff; }
    #dlrep .dl-abtn.download:hover{ background:var(--dl-red-dark); }
    #dlrep .dl-abtn.export{ background:var(--dl-green); color:#fff; }
    #dlrep .dl-abtn.export:hover{ background:#12823b; }
    #dlrep .dl-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--dl-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #dlrep .dl-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #dlrep .dl-dd .dropdown-menu > li > a:hover{ background:var(--dl-red-soft2); color:var(--dl-red); }
    #dlrep .dl-dd .dropdown-menu > li > a i{ width:18px; color:var(--dl-muted); }

    /* info chips */
    #dlrep .dl-chips{ display:flex; gap:14px; flex-wrap:wrap; padding:12px 16px; }
    #dlrep .dl-chip{ display:flex; align-items:center; gap:14px; padding:10px 18px; border-radius:10px; }
    #dlrep .dl-chip i{ font-size:26px; }
    #dlrep .dl-chip small{ display:block; font-size:12.5px; color:var(--dl-muted); }
    #dlrep .dl-chip b{ font-size:15px; }
    #dlrep .dl-chip.c1{ background:var(--dl-red-soft2); } #dlrep .dl-chip.c1 i{ color:var(--dl-red); }
    #dlrep .dl-chip.c2{ background:#ecfdf3; } #dlrep .dl-chip.c2 i{ color:var(--dl-green); }
    #dlrep .dl-chip.c3{ background:#f5f3ff; } #dlrep .dl-chip.c3 i{ color:#7c3aed; }

    /* table card */
    #dlrep .dl-table-card{ padding:0; overflow:hidden; }
    #dlrep .dl-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:16px 20px; }
    #dlrep .dl-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #dlrep .dl-table-title i{ color:var(--dl-red); font-size:22px; }
    #dlrep .dl-tabs{ display:flex; gap:8px; flex-wrap:wrap; }
    #dlrep .dl-tab{ height:34px; padding:0 14px; border:1px solid var(--dl-line); border-radius:8px; background:#fff; font-size:12.5px; font-weight:600; cursor:pointer; color:var(--dl-ink); }
    #dlrep .dl-tab:hover{ border-color:var(--dl-red); color:var(--dl-red); }
    #dlrep .dl-tab.active{ background:var(--dl-red); border-color:var(--dl-red); color:#fff; }

    #dlrep .dl-scroll{ overflow-x:auto; }
    #dlrep table.dl-table{ width:100%; border-collapse:collapse; font-size:13px; }
    #dlrep table.dl-table thead th{ background:var(--dl-red-soft2); color:var(--dl-ink); font-weight:700; padding:10px 12px; border-bottom:2px solid var(--dl-red-soft); white-space:nowrap; text-align:right; }
    #dlrep table.dl-table tbody td{ padding:9px 12px; border-bottom:1px solid var(--dl-line); white-space:nowrap; text-align:right; }
    #dlrep table.dl-table .tl{ text-align:left; }
    #dlrep table.dl-table .dl-total{ color:var(--dl-red); font-weight:800; font-size:14.5px; border-left:1px solid var(--dl-line); border-right:1px solid var(--dl-line); }
    #dlrep table.dl-table td.dl-vehicle{ color:var(--dl-red); font-weight:600; }
    #dlrep table.dl-table td.dl-empty{ color:#c0c4cc; }
    #dlrep table.dl-table tfoot td{ padding:10px 12px; font-weight:800; background:var(--dl-red-soft2); border-top:2px solid var(--dl-red-soft); white-space:nowrap; text-align:right; }
    #dlrep table.dl-table td.no-data{ text-align:center; padding:28px; color:var(--dl-muted); }
    #dlrep table.dl-table .dl-hidden{ display:none; }

    #dlrep .dl-note{ display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:10px 20px; font-size:12.5px; color:var(--dl-muted); border-top:1px solid var(--dl-line); }
    #dlrep .dl-note i{ color:var(--dl-red); margin-right:5px; }
    #dlrep .dl-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:12px 20px; border-top:1px solid var(--dl-line); }
    #dlrep .dl-showing{ font-size:13px; color:var(--dl-muted); }
    #dlrep .dl-foot-right{ display:flex; align-items:center; gap:12px; }
    #dlrep .dl-foot-right select{ height:34px; border:1px solid var(--dl-line); border-radius:8px; padding:0 8px; font-weight:600; }
    #dlrep .dl-foot .pagination{ margin:0; }
    #dlrep .dl-foot .pagination > li > a,
    #dlrep .dl-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--dl-ink); border-color:var(--dl-line); }
    #dlrep .dl-foot .pagination > .active > span,
    #dlrep .dl-foot .pagination > .active > a{ background:var(--dl-red); border-color:var(--dl-red); color:#fff; }

    #dlrep .dl-filters-inline{ display:grid; grid-template-columns:minmax(180px, 1.35fr) repeat(2, minmax(135px, 1fr)) repeat(2, minmax(115px, .85fr)) auto auto; gap:10px; align-items:end; margin-top:16px; }
    #dlrep .dl-dur{ display:inline-block; background:var(--dl-red-soft2); color:var(--dl-red); font-weight:700; border-radius:6px; padding:2px 10px; }
    #dlrep table.dl-table td.dl-km{ color:var(--dl-red); font-weight:800; }
    #dlrep table.dl-table thead th, #dlrep table.dl-table tbody td, #dlrep table.dl-table tfoot td{ text-align:left; }
    @media (max-width:1199px){
        #dlrep .dl-filters-inline{ grid-template-columns:repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width:991px){
        #dlrep .dl-filters-inline{ grid-template-columns:1fr 1fr; }
        #dlrep .dl-top{ grid-template-columns:1fr 1fr; }
        #dlrep .dl-quick{ grid-template-columns:1fr 1fr; }
        #dlrep .dl-row{ grid-template-columns:1fr 1fr; }
        #dlrep .dl-row-label{ grid-column:1 / -1; height:auto; padding:8px 14px; }
    }
</style>
@stop
@section('content')
<div id="dlrep">
    <form class="dl-card" method="get" action="{{ route('reports.distance_report_daily') }}" id="dlForm">
        <input type="hidden" name="limit" value="{{ request('limit', 25) }}">

        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <div class="dl-quick" style="flex:1; margin-top:0;">
                <button type="button" class="dl-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
                <button type="button" class="dl-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
                <button type="button" class="dl-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
                <button type="button" class="dl-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
            </div>
            <div style="display:flex; gap:10px;">
                <button type="button" class="dl-abtn print" id="dlPrint"><i class="fa fa-print"></i> Print</button>
                <button type="button" class="dl-abtn download" id="dlCsv"><i class="fa fa-download"></i> Export CSV</button>
            </div>
        </div>

        <div class="dl-filters-inline">
            <div>
                <label class="dl-label">Vehicle</label>
                <div class="dl-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ $selectedDevice && $selectedDevice->id == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="dl-label">Start Date</label>
                <div class="dl-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="start_date" value="{{ $startDate }}" class="dl-date">
                </div>
            </div>
            <div>
                <label class="dl-label">End Date</label>
                <div class="dl-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="end_date" value="{{ $endDate }}" class="dl-date">
                </div>
            </div>
            <div>
                <label class="dl-label">Start Time</label>
                <div class="dl-input"><i class="fa fa-clock-o"></i>
                    <input type="time" name="start_time" class="dl-date" value="{{ $startTime }}" required>
                </div>
            </div>
            <div>
                <label class="dl-label">End Time</label>
                <div class="dl-input"><i class="fa fa-clock-o"></i>
                    <input type="time" name="end_time" class="dl-date" value="{{ $endTime }}" required>
                </div>
            </div>
            <div><button type="submit" class="dl-apply"><i class="fa fa-search"></i> Apply Filters</button></div>
            <div><a href="{{ route('reports.distance_report_daily') }}" class="dl-reset"><i class="fa fa-refresh"></i> Reset</a></div>
        </div>
    </form>

    <div class="dl-card dl-chips">
        <div class="dl-chip c1"><i class="fa fa-car"></i><div><small>Vehicle:</small><b>{{ $selectedDevice ? $selectedDevice->name : '-' }}</b></div></div>
        <div class="dl-chip c2"><i class="fa fa-calendar"></i><div><small>Report period:</small><b>{{ $periodDays }} {{ $periodDays == 1 ? 'day' : 'days' }}</b></div></div>
        <div class="dl-chip c3"><i class="fa fa-road"></i><div><small>Total KM (selected period):</small><b>{{ number_format($totalKm, 2) }} km</b>@if (!empty($totalGapKm) && $totalGapKm > 0)<small style="display:block;font-weight:400" title="The vehicle moved while the tracker sent no data (no network / power): measured in a straight line from where it stopped sending to where it started again.">incl. {{ number_format($totalGapKm, 2) }} km while GPS offline</small>@endif</div></div>
        @if ($distanceTotals)
            <div class="dl-chip c1"><i class="fa fa-sun-o"></i><div><small>Today's KM:</small><b>{{ number_format($distanceTotals['today_km'], 2) }} km</b></div></div>
            <div class="dl-chip c2"><i class="fa fa-tachometer"></i><div>
                <small>Total KM since GPS installed{{ $distanceTotals['total_since'] ? ' (' . \Carbon\Carbon::parse($distanceTotals['total_since'])->format('d M Y') . ')' : '' }}:</small>
                <b>{{ number_format($distanceTotals['total_km'], 2) }} km</b>
            </div></div>
        @endif
    </div>

    <div class="dl-card dl-table-card" id="daily_report_table">
        <div class="dl-table-head">
            <div class="dl-table-title"><i class="fa fa-file-text-o"></i> Daily Activity</div>
            <div style="font-size:12.5px; color:var(--dl-red);"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="dl-scroll">
            <table class="dl-table" id="daily_report_table_data">
                <thead>
                <tr>
                    <th>SL</th>
                    <th>Date</th>
                    <th>KM</th>
                    <th>Start Time</th>
                    <th>End Time</th>
                    <th>Duration</th>
                </tr>
                </thead>
                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $row)
                    @php
                        $h = (int) floor($row['duration'] / 3600);
                        $m = (int) floor(($row['duration'] % 3600) / 60);
                        $s = (int) ($row['duration'] % 60);
                        $dur = sprintf('%02d:%02d:%02d', $h, $m, $s);
                    @endphp
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td>{{ $row['date']->format('d M, Y') }}</td>
                        <td class="dl-km">{{ number_format($row['km'], 2) }}@if (!empty($row['gap_km']) && $row['gap_km'] > 0)<br><small class="dl-offline" style="color:#6b7280;font-weight:400" title="Moved while the tracker sent no data (straight line)">incl. {{ number_format($row['gap_km'], 2) }} offline</small>@endif</td>
                        <td>{{ $row['start_time']->format('h:i:s A') }}</td>
                        <td>{{ $row['end_time']->format('h:i:s A') }}</td>
                        <td><span class="dl-dur">{{ $dur }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="6">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="dl-foot">
            <div class="dl-showing">Showing {{ $pageFirst }}–{{ $pageLast }} of {{ $items->total() }} records</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#dlForm');
    var TITLE = 'Daily Report';
    var TODAY = '{{ $today }}';

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }

    $('.dl-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.dl-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick dates, then "Apply Filters"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        $form.find('[name=start_date]').val(ymd(from));
        $form.find('[name=end_date]').val(ymd(to));
        $form.find('[name=start_time]').val('00:00');
        $form.find('[name=end_time]').val('23:59');
        $form.trigger('submit');
    });

    $form.on('change', '.dl-date', function () {
        $('.dl-qbtn').removeClass('active');
        $('.dl-qbtn[data-range=custom]').addClass('active');
    });

    // the CSV keeps plain numbers: the "incl. ... offline" line under a km value is left out
    function cellText($c) { var $x = $c.clone(); $x.find(".dl-offline").remove(); return $x.text().replace(/\s+/g, ' ').trim(); }

    $('#dlCsv').on('click', function () {
        var rows = [];
        $('#daily_report_table_data tr').each(function () {
            var row = [];
            $(this).find('th,td').each(function () { row.push('"' + cellText($(this)).replace(/"/g, '""') + '"'); });
            if (row.length) rows.push(row.join(','));
        });
        var blob = new Blob(['﻿' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        var url = URL.createObjectURL(blob), a = document.createElement('a');
        a.href = url; a.download = 'daily_report_{{ $startDate }}_{{ $endDate }}.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a); URL.revokeObjectURL(url);
    });

    $('#dlPrint').on('click', function () {
        var win = window.open('', '_blank', 'width=1000,height=760');
        if (!win) return;
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:22px;color:#1f2937;} h2{margin:0;color:#e11d2e;} .meta{color:#6b7280;margin:4px 0 14px;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:6px 8px;text-align:left;} th{background:#fdecee;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">{{ $selectedDevice ? e($selectedDevice->name) : '' }} &middot; {{ $startDate }} {{ $startTime }} to {{ $endDate }} {{ $endTime }} &middot; Total {{ number_format($totalKm, 2) }} km</div>' +
            $('<div>').append($('#daily_report_table_data').clone()).html() + '</body></html>');
        win.document.close(); win.focus();
        setTimeout(function () { win.print(); }, 250);
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
