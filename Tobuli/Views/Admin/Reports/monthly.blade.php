@extends('admin::Layouts.default')

@php
    $monthNames = ['01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'];
    $thisYear   = (int) date('Y');
    $years      = range($thisYear - 4, $thisYear + 1);
    foreach ([(int) $filter['from_year'], (int) $filter['to_year']] as $fy) { if (!in_array($fy, $years)) $years[] = $fy; }
    sort($years);

    // 12:00 AM ... 11:30 PM every 30 min, plus 11:59 PM
    $times = [];
    for ($m = 0; $m < 24 * 60; $m += 30) {
        $times[sprintf('%02d:%02d', intdiv($m, 60), $m % 60)] = date('h:i A', mktime(intdiv($m, 60), $m % 60));
    }
    $times['23:59'] = '11:59 PM';
    foreach ([$filter['from_time'], $filter['to_time']] as $t) {
        if (!isset($times[$t])) $times[$t] = date('h:i A', strtotime($t));
    }
    ksort($times);

    // which quick button is active
    $fromYmd   = $filter['from_year'] . '-' . $filter['from_month'] . '-' . $filter['from_day'];
    $toYmd     = $filter['to_year'] . '-' . $filter['to_month'] . '-' . $filter['to_day'];
    $wholeDay  = $filter['from_time'] == '00:00' && $filter['to_time'] == '23:59';
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $last7From = date('Y-m-d', strtotime($today . ' -6 days'));
    $monthFirst     = date('Y-m-01', strtotime($today));
    $monthLast      = date('Y-m-t', strtotime($today));
    $lastMonthFirst = date('Y-m-01', strtotime($monthFirst . ' -1 month'));
    $lastMonthLast  = date('Y-m-t', strtotime($lastMonthFirst));
    if ($wholeDay && $fromYmd == $monthFirst && $toYmd == $monthLast)               $activeRange = 'this_month';
    elseif ($wholeDay && $fromYmd == $lastMonthFirst && $toYmd == $lastMonthLast)   $activeRange = 'last_month';
    elseif ($wholeDay && $fromYmd == $today && $toYmd == $today)          $activeRange = 'today';
    elseif ($wholeDay && $fromYmd == $yesterday && $toYmd == $yesterday)  $activeRange = 'yesterday';
    elseif ($wholeDay && $fromYmd == $last7From && $toYmd == $today)      $activeRange = 'last7';
    else                                                                  $activeRange = 'custom';

    $pageFirst = $items->firstItem() ?: 0;
    $pageLast  = $items->lastItem() ?: 0;
@endphp

@section('styles')
<style>
    #mnrep{
        --mn-red:var(--mt-red, #e11d2e); --mn-red-dark:var(--mt-red-dark, #b8141f);
        --mn-red-soft:var(--mt-red-soft, #fdecee); --mn-red-soft2:var(--mt-red-soft2, #fff5f6);
        --mn-ink:var(--mt-ink, #1f2937); --mn-muted:var(--mt-muted, #6b7280); --mn-line:#e8ebf0;
        --mn-green:#16a34a;
        color:var(--mn-ink); padding-bottom:20px;
    }
    #mnrep .mn-card{ background:#fff; border:1px solid var(--mn-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }
    #mnrep .mn-label{ display:block; font-size:12.5px; font-weight:700; color:var(--mn-ink); margin:0 0 6px; }

    #mnrep .mn-input{ display:flex; align-items:stretch; border:1px solid var(--mn-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #mnrep .mn-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--mn-red); border-right:1px solid var(--mn-line); background:var(--mn-red-soft2); flex-shrink:0; }
    #mnrep .mn-input select,
    #mnrep .mn-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--mn-ink); height:100%; }
    #mnrep .mn-input:focus-within{ border-color:var(--mn-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #mnrep .mn-top{ display:grid; grid-template-columns:minmax(0, 1fr) minmax(0, 1.2fr) auto auto; gap:14px; align-items:end; }
    #mnrep .mn-apply{ height:44px; padding:0 26px; border:none; border-radius:9px; background:var(--mn-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #mnrep .mn-apply:hover{ background:var(--mn-red-dark); }
    #mnrep .mn-reset{ height:44px; padding:0 18px; border:1px solid var(--mn-line); border-radius:9px; background:#fff; color:var(--mn-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #mnrep .mn-reset:hover{ border-color:var(--mn-red); color:var(--mn-red); text-decoration:none; }

    #mnrep .mn-quick{ display:grid; grid-template-columns:repeat(6, minmax(0, 1fr)); gap:10px; margin-top:16px; }
    #mnrep .mn-qbtn{ height:42px; border:1px solid var(--mn-line); border-radius:9px; background:#fff; color:var(--mn-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #mnrep .mn-qbtn i{ color:var(--mn-red); }
    #mnrep .mn-qbtn:hover{ border-color:var(--mn-red); color:var(--mn-red); }
    #mnrep .mn-qbtn.active{ background:var(--mn-red); border-color:var(--mn-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #mnrep .mn-qbtn.active i{ color:#fff; }

    #mnrep .mn-range{ margin-top:14px; }
    #mnrep .mn-row{ display:grid; grid-template-columns:100px repeat(4, minmax(0, 1fr)); gap:14px; align-items:end; padding:8px 0; }
    #mnrep .mn-row + .mn-row{ border-top:1px dashed var(--mn-line); }
    #mnrep .mn-row-label{ height:64px; border-radius:10px; background:var(--mn-red-soft2); display:flex; align-items:center; padding-left:16px; font-weight:800; font-size:15px; }

    #mnrep .mn-actions{ display:flex; justify-content:flex-end; gap:10px; margin-top:14px; padding-top:14px; border-top:1px solid var(--mn-line); flex-wrap:wrap; }
    #mnrep .mn-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #mnrep .mn-abtn.print{ background:#fff; border-color:var(--mn-red); color:var(--mn-red); }
    #mnrep .mn-abtn.print:hover{ background:var(--mn-red-soft2); }
    #mnrep .mn-abtn.download{ background:var(--mn-red); color:#fff; }
    #mnrep .mn-abtn.download:hover{ background:var(--mn-red-dark); }
    #mnrep .mn-abtn.export{ background:var(--mn-green); color:#fff; }
    #mnrep .mn-abtn.export:hover{ background:#12823b; }
    #mnrep .mn-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--mn-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #mnrep .mn-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #mnrep .mn-dd .dropdown-menu > li > a:hover{ background:var(--mn-red-soft2); color:var(--mn-red); }
    #mnrep .mn-dd .dropdown-menu > li > a i{ width:18px; color:var(--mn-muted); }

    /* info chips */
    #mnrep .mn-chips{ display:flex; gap:14px; flex-wrap:wrap; padding:12px 16px; }
    #mnrep .mn-chip{ display:flex; align-items:center; gap:14px; padding:10px 18px; border-radius:10px; }
    #mnrep .mn-chip i{ font-size:26px; }
    #mnrep .mn-chip small{ display:block; font-size:12.5px; color:var(--mn-muted); }
    #mnrep .mn-chip b{ font-size:15px; }
    #mnrep .mn-chip.c1{ background:var(--mn-red-soft2); } #mnrep .mn-chip.c1 i{ color:var(--mn-red); }
    #mnrep .mn-chip.c2{ background:#ecfdf3; } #mnrep .mn-chip.c2 i{ color:var(--mn-green); }
    #mnrep .mn-chip.c3{ background:#f5f3ff; } #mnrep .mn-chip.c3 i{ color:#7c3aed; }

    /* table card */
    #mnrep .mn-table-card{ padding:0; overflow:hidden; }
    #mnrep .mn-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:16px 20px; }
    #mnrep .mn-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #mnrep .mn-table-title i{ color:var(--mn-red); font-size:22px; }
    #mnrep .mn-tabs{ display:flex; gap:8px; flex-wrap:wrap; }
    #mnrep .mn-tab{ height:34px; padding:0 14px; border:1px solid var(--mn-line); border-radius:8px; background:#fff; font-size:12.5px; font-weight:600; cursor:pointer; color:var(--mn-ink); }
    #mnrep .mn-tab:hover{ border-color:var(--mn-red); color:var(--mn-red); }
    #mnrep .mn-tab.active{ background:var(--mn-red); border-color:var(--mn-red); color:#fff; }

    /* horizontal scroll for the date columns */
    #mnrep{ min-width:0; max-width:100%; }
    #mnrep .mn-table-card{ width:100%; max-width:100%; min-width:0; contain:inline-size; }
    #mnrep .mn-scroll{ display:block; width:0; min-width:100%; max-width:100%; overflow-x:auto!important; overflow-y:hidden; -webkit-overflow-scrolling:touch; cursor:grab; }
    #mnrep .mn-scroll > table.mn-table{ display:table; }
    #mnrep .mn-scroll-top{ display:block; width:0; min-width:100%; max-width:100%; overflow-x:scroll; overflow-y:hidden; height:14px; }
    #mnrep .mn-scroll-top > div{ height:1px; }
    #mnrep .mn-scroll-top::-webkit-scrollbar{ height:10px; }
    #mnrep .mn-scroll-top::-webkit-scrollbar-thumb{ background:#f3a4ab; border-radius:10px; }
    #mnrep .mn-scroll-top::-webkit-scrollbar-track{ background:#f5f6f8; }
    #mnrep .mn-scroll.dragging{ cursor:grabbing; user-select:none; }
    #mnrep .mn-scroll::-webkit-scrollbar{ height:10px; }
    #mnrep .mn-scroll::-webkit-scrollbar-thumb{ background:#f3a4ab; border-radius:10px; }
    #mnrep .mn-scroll::-webkit-scrollbar-track{ background:#f5f6f8; }
    #mnrep table.mn-table{ width:max-content; min-width:100%; }
    #mnrep table.mn-table .mn-day{ min-width:78px; }
    #mnrep table.mn-table thead tr > :nth-child(2){ min-width:220px; }
    #mnrep table.mn-table thead tr > :nth-child(3){ min-width:170px; }
    #mnrep .mn-scroll-btns{ display:inline-flex; gap:6px; margin-left:8px; vertical-align:middle; }
    #mnrep .mn-scroll-btns button{ width:28px; height:24px; border:1px solid var(--mn-line); border-radius:6px; background:#fff; color:var(--mn-red); cursor:pointer; }
    #mnrep .mn-scroll-btns button:hover{ border-color:var(--mn-red); }
    #mnrep table.mn-table{ border-collapse:collapse; font-size:13px; }
    #mnrep table.mn-table thead th{ background:var(--mn-red-soft2); color:var(--mn-ink); font-weight:700; padding:10px 12px; border-bottom:2px solid var(--mn-red-soft); white-space:nowrap; text-align:right; }
    #mnrep table.mn-table tbody td{ padding:9px 12px; border-bottom:1px solid var(--mn-line); white-space:nowrap; text-align:right; }
    #mnrep table.mn-table .tl{ text-align:left; }
    #mnrep table.mn-table .mn-total{ color:var(--mn-red); font-weight:800; font-size:14.5px; border-left:1px solid var(--mn-line); border-right:1px solid var(--mn-line); }
    #mnrep table.mn-table td.mn-vehicle{ color:var(--mn-red); font-weight:600; }
    #mnrep table.mn-table td.mn-empty{ color:#c0c4cc; }
    #mnrep table.mn-table tfoot td{ padding:10px 12px; font-weight:800; background:var(--mn-red-soft2); border-top:2px solid var(--mn-red-soft); white-space:nowrap; text-align:right; }
    #mnrep table.mn-table td.no-data{ text-align:center; padding:28px; color:var(--mn-muted); }
    #mnrep table.mn-table .mn-hidden{ display:none; }

    #mnrep .mn-note{ display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:10px 20px; font-size:12.5px; color:var(--mn-muted); border-top:1px solid var(--mn-line); }
    #mnrep .mn-note i{ color:var(--mn-red); margin-right:5px; }
    #mnrep .mn-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:12px 20px; border-top:1px solid var(--mn-line); }
    #mnrep .mn-showing{ font-size:13px; color:var(--mn-muted); }
    #mnrep .mn-foot-right{ display:flex; align-items:center; gap:12px; }
    #mnrep .mn-foot-right select{ height:34px; border:1px solid var(--mn-line); border-radius:8px; padding:0 8px; font-weight:600; }
    #mnrep .mn-foot .pagination{ margin:0; }
    #mnrep .mn-foot .pagination > li > a,
    #mnrep .mn-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--mn-ink); border-color:var(--mn-line); }
    #mnrep .mn-foot .pagination > .active > span,
    #mnrep .mn-foot .pagination > .active > a{ background:var(--mn-red); border-color:var(--mn-red); color:#fff; }

    /* MotoTrack: fit every column in the card (font / spacing shrink with the number of days);
       when even the smallest size is too wide, scroll sideways with SL / Vehicle / Plate / Total kept on the left */
    #mnrep table.mn-table{ --mn-px:12px; }
    #mnrep table.mn-table thead th,
    #mnrep table.mn-table tbody td,
    #mnrep table.mn-table tfoot td{ padding-left:var(--mn-px); padding-right:var(--mn-px); }
    #mnrep table.mn-table.mn-fit{ width:100%; min-width:0; }
    #mnrep table.mn-table.mn-compact{ width:max-content; min-width:100%; }
    #mnrep table.mn-table.mn-fit .mn-day,
    #mnrep table.mn-table.mn-compact .mn-day{ min-width:0; }
    #mnrep table.mn-table.mn-fit thead tr > :nth-child(2),
    #mnrep table.mn-table.mn-compact thead tr > :nth-child(2){ min-width:120px; }
    #mnrep table.mn-table.mn-fit thead tr > :nth-child(3),
    #mnrep table.mn-table.mn-compact thead tr > :nth-child(3){ min-width:80px; }
    #mnrep table.mn-table.mn-fit tbody td:nth-child(2),
    #mnrep table.mn-table.mn-fit tbody td:nth-child(3),
    #mnrep table.mn-table.mn-compact tbody td:nth-child(2),
    #mnrep table.mn-table.mn-compact tbody td:nth-child(3){ white-space:normal; word-break:break-word; max-width:160px; }
    #mnrep table.mn-table th.mn-day{ line-height:1.15; text-align:center; }
    #mnrep table.mn-table th.mn-day .mn-dd-d{ display:block; font-size:1.05em; }
    #mnrep table.mn-table th.mn-day .mn-dd-m{ display:block; font-size:.8em; font-weight:600; color:var(--mn-muted); }
    #mnrep table.mn-table .mn-stick{ position:sticky; z-index:2; background:#fff; }
    #mnrep table.mn-table thead .mn-stick,
    #mnrep table.mn-table tfoot .mn-stick{ background:var(--mn-red-soft2); z-index:3; }
    #mnrep table.mn-table .mn-stick-last{ box-shadow:6px 0 8px -6px rgba(15,23,42,.25); }

    @media (max-width:991px){
        #mnrep .mn-top{ grid-template-columns:1fr 1fr; }
        #mnrep .mn-quick{ grid-template-columns:1fr 1fr; }
        #mnrep .mn-row{ grid-template-columns:1fr 1fr; }
        #mnrep .mn-row-label{ grid-column:1 / -1; height:auto; padding:8px 14px; }
    }
</style>
@stop

@section('content')
<div id="mnrep">
    <form class="mn-card" method="get" action="{{ route('reports.distance_report_monthly') }}" id="mnForm">
        <input type="hidden" name="limit" value="{{ $limit }}" id="mnLimit">

        <div class="mn-top">
            <div>
                <label class="mn-label">Vehicle</label>
                <div class="mn-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="">All vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ (int) $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="mn-label">Search vehicle or device</label>
                <div class="mn-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Search vehicle or device">
                </div>
            </div>
            <div><button type="submit" class="mn-apply"><i class="fa fa-search"></i> Apply Filters</button></div>
            <div><a href="{{ route('reports.distance_report_monthly') }}" class="mn-reset"><i class="fa fa-refresh"></i> Reset</a></div>
        </div>

        <label class="mn-label" style="margin-top:16px;margin-bottom:0;">Quick Date Selection</label>
        <div class="mn-quick" style="margin-top:6px;">
            <button type="button" class="mn-qbtn {{ $activeRange == 'this_month' ? 'active' : '' }}" data-range="this_month"><i class="fa fa-calendar"></i> This Month</button>
            <button type="button" class="mn-qbtn {{ $activeRange == 'last_month' ? 'active' : '' }}" data-range="last_month"><i class="fa fa-calendar"></i> Last Month</button>
            <button type="button" class="mn-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="mn-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="mn-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="mn-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="mn-range" id="mnRange">
            @foreach (['from' => 'From', 'to' => 'To'] as $p => $label)
                <div class="mn-row">
                    <div class="mn-row-label">{{ $label }}</div>
                    <div>
                        <label class="mn-label">Date</label>
                        <div class="mn-input"><i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_day">
                                @for ($dd = 1; $dd <= 31; $dd++)
                                    @php $dv = sprintf('%02d', $dd); @endphp
                                    <option value="{{ $dv }}" {{ $filter[$p . '_day'] == $dv ? 'selected' : '' }}>{{ $dv }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="mn-label">Month</label>
                        <div class="mn-input"><i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_month">
                                @foreach ($monthNames as $mv => $mnm)
                                    <option value="{{ $mv }}" {{ $filter[$p . '_month'] == $mv ? 'selected' : '' }}>{{ $mnm }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="mn-label">Year</label>
                        <div class="mn-input"><i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_year">
                                @foreach ($years as $y)
                                    <option value="{{ $y }}" {{ (int) $filter[$p . '_year'] == $y ? 'selected' : '' }}>{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="mn-label">{{ $p == 'from' ? 'Start Time' : 'End Time' }}</label>
                        <div class="mn-input"><i class="fa fa-clock-o"></i>
                            <select name="{{ $p }}_time">
                                @foreach ($times as $tv => $tl)
                                    <option value="{{ $tv }}" {{ $filter[$p . '_time'] == $tv ? 'selected' : '' }}>{{ $tl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mn-actions">
            <button type="button" class="mn-abtn print" id="mnPrint"><i class="fa fa-print"></i> Print</button>
            <div class="mn-dd dropdown">
                <button type="button" class="mn-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-right">
                    <li><a href="javascript:" data-mn-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                    <li><a href="javascript:" data-mn-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                </ul>
            </div>
            <div class="mn-dd dropdown">
                <button type="button" class="mn-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-right">
                    <li><a href="javascript:" data-mn-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                    <li><a href="javascript:" data-mn-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                </ul>
            </div>
        </div>
    </form>

    <div class="mn-card mn-chips">
        <div class="mn-chip c1"><i class="fa fa-calendar"></i><div><small>Reporting period:</small><b>{{ $rangeLabel }}</b></div></div>
        <div class="mn-chip c2"><i class="fa fa-car"></i><div><small>Vehicles:</small><b>{{ $items->total() }}</b></div></div>
        <div class="mn-chip c3"><i class="fa fa-road"></i><div><small>Distance unit:</small><b>km</b></div></div>
    </div>

    <div class="mn-card mn-table-card" id="table_distance_report">
        <div class="mn-table-head">
            <div class="mn-table-title"><i class="fa fa-file-text-o"></i> Monthly Distance Overview</div>
            <div class="mn-tabs">
                <button type="button" class="mn-tab active" data-group="all">All dates</button>
                @if (count($dateGroups) > 1)
                    @foreach ($dateGroups as $gi => $group)
                        @php
                            $gFirst = \Carbon\Carbon::parse($group[0]);
                            $gLast  = \Carbon\Carbon::parse(end($group));
                        @endphp
                        <button type="button" class="mn-tab" data-group="{{ $gi }}">{{ $gFirst->format('d') }} – {{ $gLast->format('d M') }}</button>
                    @endforeach
                @endif
            </div>
        </div>

        <div class="mn-scroll-top" id="mnScrollTop"><div></div></div>
        <div class="mn-scroll">
            <table class="mn-table" id="monthly_report_table">
                <thead>
                <tr>
                    <th class="tl">SL</th>
                    <th class="tl">Vehicle</th>
                    <th class="tl">Plate Number</th>
                    <th class="mn-total">Total (km)</th>
                    @foreach ($dateGroups as $gi => $group)
                        @foreach ($group as $dateKey)
                            <th class="mn-day" data-group="{{ $gi }}"><span class="mn-dd-d">{{ date('d', strtotime($dateKey)) }}</span> <span class="mn-dd-m">{{ date('M', strtotime($dateKey)) }}</span></th>
                        @endforeach
                    @endforeach
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $device)
                    <tr>
                        <td class="tl">{{ $si++ }}</td>
                        <td class="tl mn-vehicle">{{ $device->name }}</td>
                        <td class="tl">{{ $device->plate_number ?: '-' }}</td>
                        <td class="mn-total">{{ number_format($totals[$device->id] ?? 0, 2) }}</td>
                        @foreach ($dateGroups as $gi => $group)
                            @foreach ($group as $dateKey)
                                @php $km = $devices[$device->id][$dateKey] ?? null; @endphp
                                <td class="mn-day {{ is_null($km) ? 'mn-empty' : '' }}" data-group="{{ $gi }}">{{ is_null($km) ? '–' : number_format($km, 2) }}</td>
                            @endforeach
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="{{ count($dates) + 4 }}">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>

                <tfoot>
                <tr>
                    <td class="tl" colspan="3">Fleet total</td>
                    <td class="mn-total">{{ number_format($fleetTotal, 2) }}</td>
                    @foreach ($dateGroups as $gi => $group)
                        @foreach ($group as $dateKey)
                            <td class="mn-day" data-group="{{ $gi }}">{{ number_format($dayTotals[$dateKey] ?? 0, 2) }}</td>
                        @endforeach
                    @endforeach
                </tr>
                </tfoot>
            </table>
        </div>

        <div class="mn-note">
            <span><i class="fa fa-info-circle"></i> Daily values show distance travelled in kilometres. Fleet total covers all matching vehicles.</span>
            <span id="mnScrollHint">Scroll horizontally to view all dates
                <span class="mn-scroll-btns"><button type="button" data-dir="-1" title="Scroll left"><i class="fa fa-chevron-left"></i></button><button type="button" data-dir="1" title="Scroll right"><i class="fa fa-chevron-right"></i></button></span>
            </span>
        </div>

        <div class="mn-foot">
            <div class="mn-showing">Showing {{ $pageFirst }}–{{ $pageLast }} of {{ $items->total() }} vehicles</div>
            <div class="mn-foot-right">
                <select id="mnPerPage" title="Vehicles per page">
                    @foreach ([10, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" {{ $limit == $pp ? 'selected' : '' }}>{{ $pp }}</option>
                    @endforeach
                </select>
                <div class="nav-pagination">{!! $items->render() !!}</div>
            </div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#mnForm');
    var TITLE = 'Monthly Report';
    var FILE  = 'monthly_report_{{ $month }}';
    var TODAY = '{{ $today }}';

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
    function setDate(prefix, d) {
        $form.find('[name=' + prefix + '_day]').val(pad(d.getDate()));
        $form.find('[name=' + prefix + '_month]').val(pad(d.getMonth() + 1));
        $form.find('[name=' + prefix + '_year]').val(d.getFullYear());
    }

    $('.mn-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.mn-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick dates, then "Apply Filters"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        if (range === 'this_month') { from = new Date(today.getFullYear(), today.getMonth(), 1); to = new Date(today.getFullYear(), today.getMonth() + 1, 0); }
        if (range === 'last_month') { from = new Date(today.getFullYear(), today.getMonth() - 1, 1); to = new Date(today.getFullYear(), today.getMonth(), 0); }
        setDate('from', from); setDate('to', to);
        $form.find('[name=from_time]').val('00:00');
        $form.find('[name=to_time]').val('23:59');
        $form.trigger('submit');
    });

    $('#mnRange').on('change', 'select', function () {
        $('.mn-qbtn').removeClass('active');
        $('.mn-qbtn[data-range=custom]').addClass('active');
    });

    // vehicles per page
    $('#mnPerPage').on('change', function () {
        $('#mnLimit').val(this.value);
        $form.trigger('submit');
    });

    // date group tabs (show only those date columns)
    $('.mn-tab').on('click', function () {
        var g = String($(this).data('group'));
        $('.mn-tab').removeClass('active');
        $(this).addClass('active');
        $('#monthly_report_table .mn-day').each(function () {
            $(this).toggleClass('mn-hidden', g !== 'all' && String($(this).data('group')) !== g);
        });
    });

    // ---- horizontal scroll: buttons, Shift+wheel / wheel, drag ----
    (function () {
        var box = document.querySelector('#mnrep .mn-scroll');
        if (!box) return;

        var top = document.getElementById('mnScrollTop');
        if (top) {
            top.addEventListener('scroll', function () { if (box.scrollLeft !== top.scrollLeft) box.scrollLeft = top.scrollLeft; });
            box.addEventListener('scroll', function () { if (top.scrollLeft !== box.scrollLeft) top.scrollLeft = box.scrollLeft; });
        }

        var table = document.getElementById('monthly_report_table');

        // MotoTrack: make every column fit the card - try smaller text / spacing until the table fits
        var SIZES = [[13, 12], [12, 10], [11.5, 8], [11, 7], [10.5, 6], [10, 5], [9.5, 4], [9, 3]];

        function clearStick() {
            $(table).find('.mn-stick').removeClass('mn-stick mn-stick-last').css('left', '');
        }

        function stick() {
            // keep SL, Vehicle, Plate and Total on the left while the dates scroll
            var rows = table.querySelectorAll('tr');
            var head = table.querySelector('thead tr');
            if (!head) return;
            var lefts = [], x = 0;
            for (var i = 0; i < 4 && i < head.children.length; i++) {
                lefts.push(x);
                x += head.children[i].getBoundingClientRect().width;
            }
            Array.prototype.forEach.call(rows, function (tr) {
                var col = 0;
                Array.prototype.forEach.call(tr.children, function (cell) {
                    var span = cell.colSpan || 1;
                    if (col < 4) {
                        cell.classList.add('mn-stick');
                        cell.style.left = lefts[col] + 'px';
                        if (col + span >= 4) cell.classList.add('mn-stick-last');
                    }
                    col += span;
                });
            });
        }

        function fitTable() {
            if (!table) return;
            clearStick();
            table.classList.remove('mn-compact');
            var fitted = false;
            for (var i = 0; i < SIZES.length; i++) {
                table.style.fontSize = SIZES[i][0] + 'px';
                table.style.setProperty('--mn-px', SIZES[i][1] + 'px');
                table.classList.add('mn-fit');
                if (table.scrollWidth <= box.clientWidth + 1) { fitted = true; break; }
            }
            if (!fitted) {
                // too many days even at the smallest size: normal width + side scroll, first columns fixed
                table.classList.remove('mn-fit');
                table.classList.add('mn-compact');
                table.style.fontSize = '10px';
                table.style.setProperty('--mn-px', '5px');
                stick();
            }
        }

        function updateHint() {
            fitTable();
            $('#mnScrollHint').toggle(box.scrollWidth > box.clientWidth + 2);
            if (top) {
                top.firstElementChild.style.width = box.scrollWidth + 'px';
                top.style.display = box.scrollWidth > box.clientWidth + 2 ? '' : 'none';
            }
        }
        updateHint();
        var resizeTimer = null;
        $(window).on('load', updateHint).on('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(updateHint, 120);
        });
        setTimeout(updateHint, 300);
        $('.mn-tab').on('click', function () { setTimeout(updateHint, 0); });

        $('.mn-scroll-btns button').on('click', function () {
            box.scrollBy({ left: $(this).data('dir') * Math.max(240, box.clientWidth * 0.6), behavior: 'smooth' });
        });

        // mouse wheel scrolls sideways when the table is wider than the card
        box.addEventListener('wheel', function (e) {
            if (box.scrollWidth <= box.clientWidth) return;
            var d = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : (e.shiftKey ? e.deltaY : 0);
            // plain wheel over the date columns scrolls the dates sideways (until the end is reached)
            if (!d && $(e.target).closest('.mn-day').length) {
                var max = box.scrollWidth - box.clientWidth;
                if ((e.deltaY > 0 && box.scrollLeft < max) || (e.deltaY < 0 && box.scrollLeft > 0)) d = e.deltaY;
            }
            if (d) { box.scrollLeft += d; e.preventDefault(); }
        }, { passive: false });

        // drag with the mouse
        var down = false, startX = 0, startLeft = 0, moved = false;
        box.addEventListener('mousedown', function (e) {
            if (e.button !== 0) return;
            // the scrollbar itself: let the browser handle it (dragging the bar must not be reversed)
            var r = box.getBoundingClientRect();
            if (e.target === box || e.clientY > r.top + box.clientHeight) return;
            // links / buttons / fields inside the table keep working normally
            if ($(e.target).closest('a,button,input,select,textarea,label').length) return;
            down = true; moved = false; startX = e.pageX; startLeft = box.scrollLeft;
        });
        window.addEventListener('mousemove', function (e) {
            if (!down) return;
            var dx = e.pageX - startX;
            if (Math.abs(dx) > 4) { moved = true; box.classList.add('dragging'); }
            if (moved) { box.scrollLeft = startLeft - dx; e.preventDefault(); }
        });
        window.addEventListener('mouseup', function () { down = false; box.classList.remove('dragging'); });
    })();

    // ---- print / download / export (all dates, even hidden ones) ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#monthly_report_table tr').each(function () {
            var row = [];
            $(this).find('th,td').each(function () {
                var $c = $(this), span = parseInt($c.attr('colspan') || 1, 10);
                row.push(cellText($c));
                for (var i = 1; i < span; i++) row.push('');
            });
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
        var $table = $('#monthly_report_table').clone();
        $table.find('.mn-hidden').removeClass('mn-hidden');
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:10px;margin:16px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:17px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:10px;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:3px 5px;text-align:right;font-size:9px;white-space:nowrap;}' +
            'th{background:#fdecee;} .tl{text-align:left;} tfoot td{font-weight:bold;} @page{size:landscape;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">{{ $rangeLabel }} &middot; Generated on {{ $generatedAt }}</div>' +
            $('<div>').append($table).html() + '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#mnPrint').on('click', printReport);
    $(document).on('click', '[data-mn-download]', function () {
        $(this).data('mnDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-mn-export]', function () {
        $(this).data('mnExport') === 'csv' ? exportCSV() : exportXLS();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
