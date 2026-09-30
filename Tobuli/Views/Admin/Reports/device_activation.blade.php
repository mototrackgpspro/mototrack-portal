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
    if ($wholeDay && $fromYmd == $today && $toYmd == $today)              $activeRange = 'today';
    elseif ($wholeDay && $fromYmd == $yesterday && $toYmd == $yesterday)  $activeRange = 'yesterday';
    elseif ($wholeDay && $fromYmd == $last7From && $toYmd == $today)      $activeRange = 'last7';
    else                                                                  $activeRange = 'custom';

    $pageFirst = $items->firstItem() ?: 0;
    $pageLast  = $items->lastItem() ?: 0;
@endphp

@section('styles')
<style>
    #tprep{
        --tp-red:var(--mt-red, #e11d2e); --tp-red-dark:var(--mt-red-dark, #b8141f);
        --tp-red-soft:var(--mt-red-soft, #fdecee); --tp-red-soft2:var(--mt-red-soft2, #fff5f6);
        --tp-ink:var(--mt-ink, #1f2937); --tp-muted:var(--mt-muted, #6b7280); --tp-line:#e8ebf0;
        --tp-green:#16a34a;
        color:var(--tp-ink); padding-bottom:20px;
    }
    #tprep .tp-card{ background:#fff; border:1px solid var(--tp-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }
    #tprep .tp-label{ display:block; font-size:12.5px; font-weight:700; color:var(--tp-ink); margin:0 0 6px; }

    #tprep .tp-input{ display:flex; align-items:stretch; border:1px solid var(--tp-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #tprep .tp-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--tp-red); border-right:1px solid var(--tp-line); background:var(--tp-red-soft2); flex-shrink:0; }
    #tprep .tp-input select,
    #tprep .tp-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--tp-ink); height:100%; }
    #tprep .tp-input:focus-within{ border-color:var(--tp-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    #tprep .tp-top{ display:grid; grid-template-columns:minmax(0, 1fr) minmax(0, 1.2fr) auto auto; gap:14px; align-items:end; }
    #tprep .tp-apply{ height:44px; padding:0 26px; border:none; border-radius:9px; background:var(--tp-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #tprep .tp-apply:hover{ background:var(--tp-red-dark); }
    #tprep .tp-reset{ height:44px; padding:0 18px; border:1px solid var(--tp-line); border-radius:9px; background:#fff; color:var(--tp-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #tprep .tp-reset:hover{ border-color:var(--tp-red); color:var(--tp-red); text-decoration:none; }

    #tprep .tp-quick{ display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:10px; margin-top:16px; }
    #tprep .tp-qbtn{ height:42px; border:1px solid var(--tp-line); border-radius:9px; background:#fff; color:var(--tp-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #tprep .tp-qbtn i{ color:var(--tp-red); }
    #tprep .tp-qbtn:hover{ border-color:var(--tp-red); color:var(--tp-red); }
    #tprep .tp-qbtn.active{ background:var(--tp-red); border-color:var(--tp-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #tprep .tp-qbtn.active i{ color:#fff; }

    #tprep .tp-range{ margin-top:14px; }
    #tprep .tp-row{ display:grid; grid-template-columns:100px repeat(4, minmax(0, 1fr)); gap:14px; align-items:end; padding:8px 0; }
    #tprep .tp-row + .tp-row{ border-top:1px dashed var(--tp-line); }
    #tprep .tp-row-label{ height:64px; border-radius:10px; background:var(--tp-red-soft2); display:flex; align-items:center; padding-left:16px; font-weight:800; font-size:15px; }

    #tprep .tp-actions{ display:flex; justify-content:flex-end; gap:10px; margin-top:14px; padding-top:14px; border-top:1px solid var(--tp-line); flex-wrap:wrap; }
    #tprep .tp-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #tprep .tp-abtn.print{ background:#fff; border-color:var(--tp-red); color:var(--tp-red); }
    #tprep .tp-abtn.print:hover{ background:var(--tp-red-soft2); }
    #tprep .tp-abtn.download{ background:var(--tp-red); color:#fff; }
    #tprep .tp-abtn.download:hover{ background:var(--tp-red-dark); }
    #tprep .tp-abtn.export{ background:var(--tp-green); color:#fff; }
    #tprep .tp-abtn.export:hover{ background:#12823b; }
    #tprep .tp-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--tp-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #tprep .tp-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #tprep .tp-dd .dropdown-menu > li > a:hover{ background:var(--tp-red-soft2); color:var(--tp-red); }
    #tprep .tp-dd .dropdown-menu > li > a i{ width:18px; color:var(--tp-muted); }

    /* info chips */
    #tprep .tp-chips{ display:flex; gap:14px; flex-wrap:wrap; padding:12px 16px; }
    #tprep .tp-chip{ display:flex; align-items:center; gap:14px; padding:10px 18px; border-radius:10px; }
    #tprep .tp-chip i{ font-size:26px; }
    #tprep .tp-chip small{ display:block; font-size:12.5px; color:var(--tp-muted); }
    #tprep .tp-chip b{ font-size:15px; }
    #tprep .tp-chip.c1{ background:var(--tp-red-soft2); } #tprep .tp-chip.c1 i{ color:var(--tp-red); }
    #tprep .tp-chip.c2{ background:#ecfdf3; } #tprep .tp-chip.c2 i{ color:var(--tp-green); }
    #tprep .tp-chip.c3{ background:#f5f3ff; } #tprep .tp-chip.c3 i{ color:#7c3aed; }

    /* table card */
    #tprep .tp-table-card{ padding:0; overflow:hidden; }
    #tprep .tp-table-head{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:16px 20px; }
    #tprep .tp-table-title{ display:flex; align-items:center; gap:12px; font-size:19px; font-weight:800; }
    #tprep .tp-table-title i{ color:var(--tp-red); font-size:22px; }
    #tprep .tp-tabs{ display:flex; gap:8px; flex-wrap:wrap; }
    #tprep .tp-tab{ height:34px; padding:0 14px; border:1px solid var(--tp-line); border-radius:8px; background:#fff; font-size:12.5px; font-weight:600; cursor:pointer; color:var(--tp-ink); }
    #tprep .tp-tab:hover{ border-color:var(--tp-red); color:var(--tp-red); }
    #tprep .tp-tab.active{ background:var(--tp-red); border-color:var(--tp-red); color:#fff; }

    #tprep .tp-scroll{ overflow-x:auto; }
    #tprep table.tp-table{ width:100%; border-collapse:collapse; font-size:13px; }
    #tprep table.tp-table thead th{ background:var(--tp-red-soft2); color:var(--tp-ink); font-weight:700; padding:10px 12px; border-bottom:2px solid var(--tp-red-soft); white-space:nowrap; text-align:right; }
    #tprep table.tp-table tbody td{ padding:9px 12px; border-bottom:1px solid var(--tp-line); white-space:nowrap; text-align:right; }
    #tprep table.tp-table .tl{ text-align:left; }
    #tprep table.tp-table .tp-total{ color:var(--tp-red); font-weight:800; font-size:14.5px; border-left:1px solid var(--tp-line); border-right:1px solid var(--tp-line); }
    #tprep table.tp-table td.tp-vehicle{ color:var(--tp-red); font-weight:600; }
    #tprep table.tp-table td.tp-empty{ color:#c0c4cc; }
    #tprep table.tp-table tfoot td{ padding:10px 12px; font-weight:800; background:var(--tp-red-soft2); border-top:2px solid var(--tp-red-soft); white-space:nowrap; text-align:right; }
    #tprep table.tp-table td.no-data{ text-align:center; padding:28px; color:var(--tp-muted); }
    #tprep table.tp-table .tp-hidden{ display:none; }

    #tprep .tp-note{ display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:10px 20px; font-size:12.5px; color:var(--tp-muted); border-top:1px solid var(--tp-line); }
    #tprep .tp-note i{ color:var(--tp-red); margin-right:5px; }
    #tprep .tp-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:12px 20px; border-top:1px solid var(--tp-line); }
    #tprep .tp-showing{ font-size:13px; color:var(--tp-muted); }
    #tprep .tp-foot-right{ display:flex; align-items:center; gap:12px; }
    #tprep .tp-foot-right select{ height:34px; border:1px solid var(--tp-line); border-radius:8px; padding:0 8px; font-weight:600; }
    #tprep .tp-foot .pagination{ margin:0; }
    #tprep .tp-foot .pagination > li > a,
    #tprep .tp-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--tp-ink); border-color:var(--tp-line); }
    #tprep .tp-foot .pagination > .active > span,
    #tprep .tp-foot .pagination > .active > a{ background:var(--tp-red); border-color:var(--tp-red); color:#fff; }

    #tprep .tp-sums{ display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:14px; margin-bottom:16px; }
    #tprep .tp-sum{ display:flex; align-items:center; gap:16px; padding:18px 20px; border-radius:14px; border:1px solid; background:#fff; }
    #tprep .tp-sum-icon{ width:52px; height:52px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0; }
    #tprep .tp-sum-label{ font-size:13.5px; font-weight:700; }
    #tprep .tp-sum-value{ font-size:24px; font-weight:800; color:var(--tp-ink); }
    #tprep .tp-sum.s1{ border-color:#fecdd3; background:var(--tp-red-soft2); } #tprep .tp-sum.s1 .tp-sum-icon{ background:#fde2e4; color:var(--tp-red); }
    #tprep .tp-sum.s2{ border-color:#bbf7d0; background:#ecfdf3; } #tprep .tp-sum.s2 .tp-sum-icon{ background:#d1fae5; color:var(--tp-green); }
    #tprep .tp-sum.s3{ border-color:#fed7aa; background:#fff7ed; } #tprep .tp-sum.s3 .tp-sum-icon{ background:#ffedd5; color:#ea580c; }
    #tprep .tp-sum.s4{ border-color:#ddd6fe; background:#f5f3ff; } #tprep .tp-sum.s4 .tp-sum-icon{ background:#ede9fe; color:#7c3aed; }
    #tprep table.tp-table td.tp-km{ color:var(--tp-red); font-weight:800; }
    #tprep table.tp-table td.tp-addr{ white-space:normal; min-width:200px; max-width:300px; line-height:1.4; }
    #tprep .tp-dur{ display:inline-block; background:var(--tp-red-soft2); color:var(--tp-red); font-weight:700; border-radius:6px; padding:2px 10px; }
    #tprep td.tp-empty-row{ text-align:center !important; padding:36px 10px !important; color:var(--tp-muted); white-space:normal; }
    #tprep .tp-empty{ font-size:30px; color:#94a3b8; margin-bottom:6px; }
    #tprep .tp-empty .dash{ display:inline-block; width:50px; border-top:2px dashed #94a3b8; margin:0 8px; vertical-align:middle; }
    #tprep td.tp-empty-row b{ color:var(--tp-ink); font-size:14px; }
    #tprep .tp-top{ grid-template-columns:minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr) auto auto; }
    #tprep .al-badge{ display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:999px; font-size:12px; font-weight:700; white-space:nowrap; }
    #tprep .al-badge i{ font-size:12px; }
    #tprep .al-red{ background:#fee2e2; color:#dc2626; }
    #tprep .al-orange{ background:#ffedd5; color:#ea580c; }
    #tprep .al-green{ background:#dcfce7; color:#16a34a; }
    #tprep .al-blue{ background:#dbeafe; color:#2563eb; }
    #tprep .al-purple{ background:#ede9fe; color:#7c3aed; }
    #tprep .al-grey{ background:#f1f5f9; color:#475569; }
    #tprep .al-detail{ display:block; font-size:11.5px; color:var(--tp-muted); margin-top:3px; white-space:normal; max-width:240px; }
    #tprep .al-veh b{ display:block; color:var(--tp-red); }
    #tprep .al-veh small{ color:var(--tp-muted); }
    #tprep .al-map{ color:#2563eb; text-decoration:none; white-space:nowrap; }
    #tprep .al-map:hover{ text-decoration:underline; }
    #tprep .al-types{ display:flex; flex-wrap:wrap; gap:8px; padding:0 20px 14px; }
    #tprep .al-type-chip{ display:inline-flex; align-items:center; gap:8px; padding:6px 12px; border:1px solid var(--tp-line); border-radius:999px; font-size:12.5px; font-weight:600; color:var(--tp-ink); background:#fff; text-decoration:none; }
    #tprep .al-type-chip b{ background:var(--tp-red-soft); color:var(--tp-red); border-radius:999px; padding:0 8px; font-size:11.5px; }
    #tprep .tp-sum-value.small{ font-size:16px; line-height:1.25; }
    #tprep .tp-sum-value small{ font-size:12px; color:var(--tp-muted); font-weight:600; }
    @media (max-width:991px){
        #tprep .tp-sums{ grid-template-columns:1fr 1fr; }
        #tprep .tp-top{ grid-template-columns:1fr 1fr; }
        #tprep .tp-quick{ grid-template-columns:1fr 1fr; }
        #tprep .tp-row{ grid-template-columns:1fr 1fr; }
        #tprep .tp-row-label{ grid-column:1 / -1; height:auto; padding:8px 14px; }
    }
</style>
@stop

@section('content')
<div id="tprep">
    <form class="tp-card" method="get" action="{{ route('reports.device_activation_report') }}" id="tpForm">
        

        <div class="tp-top">
            <div>
                <label class="tp-label">Vehicle</label>
                <div class="tp-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="0">All Vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ $deviceId == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="tp-label">Status</label>
                <div class="tp-input"><i class="fa fa-filter"></i>
                    <select name="status">
                        <option value="">All</option>
                        @foreach ($statusOptions as $sv => $sl)
                            <option value="{{ $sv }}" {{ $status === $sv ? 'selected' : '' }}>{{ $sl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="tp-label">Search</label>
                <div class="tp-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Vehicle, IMEI, SIM, model or APN…">
                </div>
            </div>
            <div><button type="submit" class="tp-apply"><i class="fa fa-search"></i> Generate Report</button></div>
            <div><a href="{{ route('reports.device_activation_report') }}" class="tp-reset"><i class="fa fa-refresh"></i> Reset</a></div>
        </div>
        <input type="hidden" name="per_page" value="{{ $perPage }}">

        <label class="tp-label" style="margin-top:16px;margin-bottom:0;">Quick Date Selection</label>
        <div class="tp-quick" style="margin-top:6px;">
            <button type="button" class="tp-qbtn {{ $activeRange == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="tp-qbtn {{ $activeRange == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="tp-qbtn {{ $activeRange == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="tp-qbtn {{ $activeRange == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="tp-range" id="tpRange">
            @foreach (['from' => 'From', 'to' => 'To'] as $p => $label)
                <div class="tp-row">
                    <div class="tp-row-label">{{ $label }}</div>
                    <div>
                        <label class="tp-label">Date</label>
                        <div class="tp-input"><i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_day">
                                @for ($dd = 1; $dd <= 31; $dd++)
                                    @php $dv = sprintf('%02d', $dd); @endphp
                                    <option value="{{ $dv }}" {{ $filter[$p . '_day'] == $dv ? 'selected' : '' }}>{{ $dv }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="tp-label">Month</label>
                        <div class="tp-input"><i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_month">
                                @foreach ($monthNames as $mv => $mnm)
                                    <option value="{{ $mv }}" {{ $filter[$p . '_month'] == $mv ? 'selected' : '' }}>{{ $mnm }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="tp-label">Year</label>
                        <div class="tp-input"><i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_year">
                                @foreach ($years as $y)
                                    <option value="{{ $y }}" {{ (int) $filter[$p . '_year'] == $y ? 'selected' : '' }}>{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="tp-label">{{ $p == 'from' ? 'Start Time' : 'End Time' }}</label>
                        <div class="tp-input"><i class="fa fa-clock-o"></i>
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

        <div class="tp-actions">
            <button type="button" class="tp-abtn print" id="tpPrint"><i class="fa fa-print"></i> Print</button>
            <div class="tp-dd dropdown">
                <button type="button" class="tp-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-right">
                    <li><a href="javascript:" data-tp-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                    <li><a href="javascript:" data-tp-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                </ul>
            </div>
            <div class="tp-dd dropdown">
                <button type="button" class="tp-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-right">
                    <li><a href="javascript:" data-tp-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                    <li><a href="javascript:" data-tp-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                </ul>
            </div>
        </div>
    </form>

    @php
        $stBadge = [
            'sent'    => ['al-green',  'fa-check-circle',        'Sent'],
            'queued'  => ['al-blue',   'fa-clock-o',             'Waiting to send'],
            'sending' => ['al-blue',   'fa-spinner',             'Sending…'],
            'partial' => ['al-orange', 'fa-exclamation-circle',  'Partly sent'],
            'failed'  => ['al-red',    'fa-times-circle',        'Failed'],
            'stuck'   => ['al-red',    'fa-hourglass-end',       'Not sent (queue worker?)'],
        ];
    @endphp

    <div class="tp-sums">
        <div class="tp-sum s1"><div class="tp-sum-icon"><i class="fa fa-paper-plane"></i></div>
            <div><div class="tp-sum-label">Total Activations</div><div class="tp-sum-value">{{ $summary['total'] ?: '—' }}</div></div></div>
        <div class="tp-sum s2"><div class="tp-sum-icon"><i class="fa fa-check"></i></div>
            <div><div class="tp-sum-label">SMS Sent</div><div class="tp-sum-value">{{ $summary['total'] ? $summary['sent'] : '—' }}</div></div></div>
        <div class="tp-sum s3"><div class="tp-sum-icon"><i class="fa fa-exclamation-triangle"></i></div>
            <div><div class="tp-sum-label">Failed / Not Sent</div><div class="tp-sum-value">{{ $summary['total'] ? $summary['failed'] : '—' }}</div></div></div>
        <div class="tp-sum s4"><div class="tp-sum-icon"><i class="fa fa-signal"></i></div>
            <div><div class="tp-sum-label">Tracker Connected</div><div class="tp-sum-value">{{ $summary['total'] ? $summary['connected'] : '—' }}</div></div></div>
    </div>

    <div class="tp-card tp-table-card" id="activation_report_table">
        <div class="tp-table-head">
            <div class="tp-table-title"><i class="fa fa-list"></i> Device Activation History{{ $selectedDevice ? ' — ' . $selectedDevice->name : '' }}</div>
            <div style="font-size:12.5px; color:var(--tp-red);"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>
        </div>

        <div class="tp-scroll">
            <table class="tp-table" id="activation_report_table_data">
                <thead>
                <tr>
                    <th class="tl">SL</th>
                    <th class="tl">Date &amp; Time</th>
                    <th class="tl">Vehicle</th>
                    <th class="tl">IMEI</th>
                    <th class="tl">SIM Number</th>
                    <th class="tl">Device Model</th>
                    <th class="tl">APN</th>
                    <th class="tl">Activated By</th>
                    <th class="tl">SMS Status</th>
                    <th class="tl">Tracker Connected</th>
                    <th class="tl">Commands</th>
                </tr>
                </thead>
                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $row)
                    @php $b = $stBadge[$row['status']] ?? ['al-grey', 'fa-question', ucfirst($row['status'])]; @endphp
                    <tr>
                        <td class="tl">{{ $si++ }}</td>
                        <td class="tl">{{ $row['time'] }}</td>
                        <td class="tl tp-vehicle">{{ $row['device'] }}@if ($row['plate'])<span class="al-detail">{{ $row['plate'] }}</span>@endif</td>
                        <td class="tl">{{ $row['imei'] }}</td>
                        <td class="tl">{{ $row['sim'] }}</td>
                        <td class="tl tp-addr">{{ $row['config'] }}</td>
                        <td class="tl">{{ $row['apn'] }}</td>
                        <td class="tl">{{ $row['user'] }}<span class="al-detail">{{ $row['source'] }}</span></td>
                        <td class="tl">
                            <span class="al-badge {{ $b[0] }}"><i class="fa {{ $b[1] }}"></i>{{ $b[2] }}</span>
                            @if ($row['sent_at'])<span class="al-detail">at {{ $row['sent_at'] }}</span>@endif
                            @if ($row['error'])<span class="al-detail" style="color:#dc2626">{{ $row['error'] }}</span>@endif
                        </td>
                        <td class="tl">
                            @if ($row['connected'])
                                <span class="al-badge al-green"><i class="fa fa-signal"></i>Yes</span>
                                <span class="al-detail">last data {{ $row['last_data'] }}</span>
                            @else
                                <span class="al-badge al-grey"><i class="fa fa-minus-circle"></i>Not yet</span>
                                @if ($row['last_data'])<span class="al-detail">last data {{ $row['last_data'] }}</span>@endif
                            @endif
                        </td>
                        <td class="tl" style="white-space:normal;min-width:220px;">
                            <details>
                                <summary style="cursor:pointer;color:#2563eb;">{{ count($row['commands']) }} SMS</summary>
                                <ol style="margin:6px 0 0;padding-left:18px;font-family:monospace;font-size:11.5px;">
                                    @foreach ($row['commands'] as $ci => $cmd)
                                        @php $res = $row['results'][$ci] ?? null; @endphp
                                        <li>{{ $cmd }}@if ($res) <b style="color:{{ $res['ok'] ? '#16a34a' : '#dc2626' }}">{{ $res['ok'] ? '✓' : '✗' }}</b>@endif</li>
                                    @endforeach
                                </ol>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="tp-empty-row">
                            <div class="tp-empty"><i class="fa fa-paper-plane-o"></i></div>
                            <b>No device activations found</b><br><span>Activations sent from Map → device menu → Device configuration, or from Add device, appear here.</span>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="tp-foot">
            <div class="tp-showing">Showing {{ $items->firstItem() ?: 0 }}–{{ $items->lastItem() ?: 0 }} of {{ $items->total() }} activations</div>
            <div class="tp-foot-right">
                <select id="alPerPage" title="Rows per page">
                    @foreach ([25, 50, 100, 200] as $pp)
                        <option value="{{ $pp }}" {{ $perPage == $pp ? 'selected' : '' }}>{{ $pp }} / page</option>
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
    var $form = $('#tpForm');
    var TITLE = 'Device Activation Report';
    var FILE  = 'device_activation_report_{{ $date }}';
    var TODAY = '{{ $today }}';

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
    function setDate(prefix, d) {
        $form.find('[name=' + prefix + '_day]').val(pad(d.getDate()));
        $form.find('[name=' + prefix + '_month]').val(pad(d.getMonth() + 1));
        $form.find('[name=' + prefix + '_year]').val(d.getFullYear());
    }

    $('.tp-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.tp-qbtn').removeClass('active');
        $(this).addClass('active');
        if (range === 'custom') return;   // pick dates, then "Apply Filters"

        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        setDate('from', from); setDate('to', to);
        $form.find('[name=from_time]').val('00:00');
        $form.find('[name=to_time]').val('23:59');
        $form.trigger('submit');
    });

    $('#tpRange').on('change', 'select', function () {
        $('.tp-qbtn').removeClass('active');
        $('.tp-qbtn[data-range=custom]').addClass('active');
    });

    // ---- print / download / export (all dates, even hidden ones) ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#activation_report_table_data tr').each(function () {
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
        var $table = $('#activation_report_table_data').clone();
        $table.find('.tp-hidden').removeClass('tp-hidden');
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:10px;margin:16px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:17px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:10px;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:3px 5px;text-align:right;font-size:9px;white-space:nowrap;}' +
            'th{background:#fdecee;} .tl{text-align:left;} tfoot td{font-weight:bold;} ';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">{{ $selectedDevice ? e($selectedDevice->name) : 'All Vehicles' }} &middot; {{ $filter['from_year'] }}-{{ $filter['from_month'] }}-{{ $filter['from_day'] }} {{ $filter['from_time'] }} to {{ $filter['to_year'] }}-{{ $filter['to_month'] }}-{{ $filter['to_day'] }} {{ $filter['to_time'] }} &middot; Activations {{ $summary['total'] }} &middot; Generated on {{ $generatedAt }}</div>' +
            $('<div>').append($table).html() + '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#alPerPage').on('change', function () {
        $form.find('[name=per_page]').val($(this).val());
        $form.trigger('submit');
    });

    $('#tpPrint').on('click', printReport);
    $(document).on('click', '[data-tp-download]', function () {
        $(this).data('tpDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-tp-export]', function () {
        $(this).data('tpExport') === 'csv' ? exportCSV() : exportXLS();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
