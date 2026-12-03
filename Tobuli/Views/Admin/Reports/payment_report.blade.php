@extends('admin::Layouts.default')

@php
    $monthNames = ['01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'];
    $thisYear   = (int) date('Y');
    $years      = range($thisYear - 4, $thisYear + 1);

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

    $pageFirst = $items->firstItem() ?: 0;
    $pageLast  = $items->lastItem() ?: 0;
@endphp

@section('styles')
<style>
    #payrep{
        --pr-red:var(--mt-red, #e11d2e); --pr-red-dark:var(--mt-red-dark, #b8141f);
        --pr-red-soft:var(--mt-red-soft, #fdecee); --pr-red-soft2:var(--mt-red-soft2, #fff5f6);
        --pr-ink:var(--mt-ink, #1f2937); --pr-muted:var(--mt-muted, #6b7280); --pr-line:#e8ebf0;
        --pr-green:#16a34a; --pr-green-soft:#ecfdf3;
        color:var(--pr-ink); padding-bottom:20px;
    }
    #payrep .pr-crumb{ font-size:13px; color:var(--pr-muted); margin:4px 0 10px; }
    #payrep .pr-crumb a{ color:var(--pr-red); text-decoration:none; }
    #payrep .pr-crumb i{ margin:0 6px; font-size:11px; }

    #payrep .pr-head{ display:flex; align-items:center; gap:16px; margin-bottom:16px; }
    #payrep .pr-head-icon{ width:58px; height:58px; border-radius:50%; flex-shrink:0; display:flex; align-items:center; justify-content:center;
        background:linear-gradient(135deg, var(--pr-red), var(--pr-red-dark)); color:#fff; font-size:24px; box-shadow:0 10px 22px -8px rgba(225,29,46,.55); }
    #payrep .pr-head h2{ margin:0; font-size:26px; font-weight:800; color:var(--pr-ink); }
    #payrep .pr-head p{ margin:3px 0 0; color:var(--pr-muted); font-size:13px; }

    #payrep .pr-card{ background:#fff; border:1px solid var(--pr-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    /* top bar: quick ranges + customer + generate */
    #payrep .pr-top{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; }
    #payrep .pr-quick{ display:flex; flex-wrap:wrap; gap:10px; }
    #payrep .pr-qbtn{ height:42px; padding:0 18px; border:1px solid var(--pr-line); border-radius:9px; background:#fff; color:var(--pr-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; }
    #payrep .pr-qbtn i{ color:var(--pr-muted); }
    #payrep .pr-qbtn:hover{ border-color:var(--pr-red); color:var(--pr-red); }
    #payrep .pr-qbtn:hover i{ color:var(--pr-red); }
    #payrep .pr-qbtn.active{ background:var(--pr-red); border-color:var(--pr-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #payrep .pr-qbtn.active i{ color:#fff; }
    #payrep .pr-top-right{ display:flex; align-items:flex-end; gap:12px; margin-left:auto; flex-wrap:wrap; }

    #payrep .pr-field label{ display:block; font-size:12.5px; font-weight:700; color:var(--pr-ink); margin:0 0 5px; }
    #payrep .pr-input{ display:flex; align-items:stretch; border:1px solid var(--pr-line); border-radius:9px; background:#fff; overflow:hidden; height:40px; }
    #payrep .pr-input > i{ width:40px; display:flex; align-items:center; justify-content:center; color:var(--pr-red); border-right:1px solid var(--pr-line); background:var(--pr-red-soft2); flex-shrink:0; }
    #payrep .pr-input select,
    #payrep .pr-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--pr-ink); height:100%; }
    #payrep .pr-input:focus-within{ border-color:var(--pr-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }
    #payrep .pr-customer{ min-width:250px; }

    #payrep .pr-generate{ height:44px; padding:0 26px; border:none; border-radius:9px; background:var(--pr-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; }
    #payrep .pr-generate:hover{ background:var(--pr-red-dark); }

    /* from / to rows */
    #payrep .pr-range{ margin-top:16px; background:#f8f9fb; border:1px solid var(--pr-line); border-radius:12px; padding:6px 14px; }
    #payrep .pr-range.is-disabled{ opacity:.55; }
    #payrep .pr-row{ display:grid; grid-template-columns:70px repeat(4, minmax(0, 1fr)); gap:14px; align-items:end; padding:10px 0; }
    #payrep .pr-row + .pr-row{ border-top:1px dashed var(--pr-line); }
    #payrep .pr-row-label{ font-size:17px; font-weight:800; color:var(--pr-ink); padding-bottom:9px; }

    /* extra filters + actions */
    #payrep .pr-actions{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; padding-top:16px; border-top:1px solid var(--pr-line); }
    #payrep .pr-actions .pr-field{ min-width:190px; }
    #payrep .pr-actions .pr-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #payrep .pr-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #payrep .pr-abtn.print{ background:#fff; border-color:var(--pr-red); color:var(--pr-red); }
    #payrep .pr-abtn.print:hover{ background:var(--pr-red-soft2); }
    #payrep .pr-abtn.download{ background:var(--pr-red); color:#fff; }
    #payrep .pr-abtn.download:hover{ background:var(--pr-red-dark); }
    #payrep .pr-abtn.export{ background:var(--pr-green); color:#fff; }
    #payrep .pr-abtn.export:hover{ background:#12823b; }
    #payrep .pr-dd{ position:relative; }
    #payrep .pr-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--pr-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #payrep .pr-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #payrep .pr-dd .dropdown-menu > li > a:hover{ background:var(--pr-red-soft2); color:var(--pr-red); }
    #payrep .pr-dd .dropdown-menu > li > a i{ width:18px; color:var(--pr-muted); }

    /* summary cards */
    #payrep .pr-sums{ display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-top:18px; }
    #payrep .pr-sum{ display:flex; align-items:center; gap:16px; padding:16px 20px; border-radius:12px; border:1px solid; }
    #payrep .pr-sum.paid{ background:var(--pr-green-soft); border-color:#bbf7d0; }
    #payrep .pr-sum.due{ background:var(--pr-red-soft2); border-color:#fecdd3; }
    #payrep .pr-sum-icon{ width:48px; height:48px; border-radius:50%; display:flex; align-items:center; justify-content:center; color:#fff; font-size:20px; flex-shrink:0; }
    #payrep .pr-sum.paid .pr-sum-icon{ background:var(--pr-green); }
    #payrep .pr-sum.due .pr-sum-icon{ background:var(--pr-red); }
    #payrep .pr-sum-label{ font-size:13.5px; font-weight:600; }
    #payrep .pr-sum.paid .pr-sum-label{ color:var(--pr-green); }
    #payrep .pr-sum.due .pr-sum-label{ color:var(--pr-red); }
    #payrep .pr-sum-value{ font-size:24px; font-weight:800; color:var(--pr-ink); line-height:1.2; }

    /* table */
    #payrep .pr-table-card{ padding:14px 16px; }
    #payrep .pr-generated{ text-align:right; font-size:12.5px; color:var(--pr-red); margin-bottom:8px; }
    #payrep .pr-generated i{ margin-right:5px; }
    #payrep table.pr-table{ width:100%; border-collapse:collapse; font-size:13px; }
    #payrep table.pr-table thead th{ background:var(--pr-red-soft2); color:var(--pr-ink); font-weight:700; padding:10px 12px; border-bottom:2px solid var(--pr-red-soft); text-align:left; white-space:nowrap; }
    #payrep table.pr-table tbody td{ padding:9px 12px; border-bottom:1px solid var(--pr-line); text-align:left; }
    #payrep table.pr-table tbody tr:hover td{ background:#fcfcfd; }
    #payrep table.pr-table .num{ text-align:right; white-space:nowrap; }
    #payrep table.pr-table tfoot td{ padding:9px 12px; font-weight:800; border-top:2px solid var(--pr-line); }
    #payrep table.pr-table tfoot tr.pr-page-total td{ font-weight:700; color:var(--pr-muted); background:#fafafa; }
    #payrep table.pr-table tfoot tr.pr-grand-total td{ background:var(--pr-green-soft); color:var(--pr-green); font-size:14px; border-top:2px solid #bbf7d0; }
    #payrep table.pr-table td.no-data{ text-align:center; padding:28px; color:var(--pr-muted); }
    #payrep .status-badge{ display:inline-block; min-width:48px; text-align:center; padding:3px 10px; border-radius:999px; font-size:11px; font-weight:700; color:#fff; }
    #payrep .status-paid{ background:var(--pr-green); }
    #payrep .status-due,
    #payrep .status-expired{ background:var(--pr-red); }
    #payrep .status-expiring_soon{ background:#f59e0b; color:#1f2937; }

    #payrep .pr-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #payrep .pr-showing{ font-size:13px; color:var(--pr-muted); }
    #payrep .pr-foot .pagination{ margin:0; }
    #payrep .pr-foot .pagination > li > a,
    #payrep .pr-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--pr-ink); border-color:var(--pr-line); }
    #payrep .pr-foot .pagination > .active > span,
    #payrep .pr-foot .pagination > .active > a{ background:var(--pr-red); border-color:var(--pr-red); color:#fff; }

    @media (max-width:991px){
        #payrep .pr-row{ grid-template-columns:1fr 1fr; }
        #payrep .pr-row-label{ grid-column:1 / -1; padding-bottom:0; }
        #payrep .pr-sums{ grid-template-columns:1fr; }
        #payrep .pr-top-right{ margin-left:0; width:100%; }
        #payrep .pr-customer{ flex:1; }
    }
    @media (max-width:560px){
        #payrep .pr-row{ grid-template-columns:1fr; }
        #payrep .pr-actions .pr-btns{ margin-left:0; }
    }
</style>
@stop

@section('content')
<div id="payrep">
    <form class="pr-card" method="get" action="{{ route('reports.payment_report') }}" id="prForm">
        <input type="hidden" name="range" id="prRange" value="{{ $filter['range'] }}">

        <div class="pr-top">
            <div class="pr-quick">
                <button type="button" class="pr-qbtn {{ $filter['range'] == 'all' ? 'active' : '' }}" data-range="all"><i class="fa fa-list"></i> All</button>
                <button type="button" class="pr-qbtn {{ $filter['range'] == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
                <button type="button" class="pr-qbtn {{ $filter['range'] == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
                <button type="button" class="pr-qbtn {{ $filter['range'] == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
                <button type="button" class="pr-qbtn {{ $filter['range'] == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
            </div>

            <div class="pr-top-right">
                @if ($isAdmin)
                <div class="pr-field pr-customer">
                    <label>Customer</label>
                    <div class="pr-input">
                        <i class="fa fa-user"></i>
                        <select name="customer_id">
                            <option value="0">All Customers</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer['id'] }}" data-search="{{ $customer['search'] ?? '' }}" {{ $filter['customer_id'] == $customer['id'] ? 'selected' : '' }}>{{ $customer['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                @endif
                <button type="submit" class="pr-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
        </div>

        <div class="pr-range {{ $filter['range'] == 'all' ? 'is-disabled' : '' }}" id="prRangeBox">
            @foreach (['from' => 'From', 'to' => 'To'] as $p => $label)
                <div class="pr-row">
                    <div class="pr-row-label">{{ $label }}</div>
                    <div class="pr-field">
                        <label>Date</label>
                        <div class="pr-input">
                            <i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_day">
                                @for ($d = 1; $d <= 31; $d++)
                                    @php $dv = sprintf('%02d', $d); @endphp
                                    <option value="{{ $dv }}" {{ $filter[$p . '_day'] == $dv ? 'selected' : '' }}>{{ $dv }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>
                    <div class="pr-field">
                        <label>Month</label>
                        <div class="pr-input">
                            <i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_month">
                                @foreach ($monthNames as $mv => $mn)
                                    <option value="{{ $mv }}" {{ $filter[$p . '_month'] == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="pr-field">
                        <label>Year</label>
                        <div class="pr-input">
                            <i class="fa fa-calendar"></i>
                            <select name="{{ $p }}_year">
                                @foreach ($years as $y)
                                    <option value="{{ $y }}" {{ $filter[$p . '_year'] == $y ? 'selected' : '' }}>{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="pr-field">
                        <label>{{ $p == 'from' ? 'Start Time' : 'End Time' }}</label>
                        <div class="pr-input">
                            <i class="fa fa-clock-o"></i>
                            <input type="time" name="{{ $p }}_time" value="{{ $filter[$p . '_time'] }}" required>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="pr-actions">
            <div class="pr-field">
                <label>Search</label>
                <div class="pr-input">
                    <i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Device, plate, phone, email or transaction">
                </div>
            </div>
            <div class="pr-field">
                <label>Source</label>
                <div class="pr-input">
                    <i class="fa fa-filter"></i>
                    <select name="source" id="prSource">
                        <option value="">All Sources</option>
                        @foreach ($sources as $src)
                            <option value="{{ $src }}" {{ $filter['source'] === $src ? 'selected' : '' }}>{{ $src }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="pr-btns">
                <button type="button" class="pr-abtn print" id="prPrint"><i class="fa fa-print"></i> Print</button>
                <div class="pr-dd dropdown">
                    <button type="button" class="pr-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-pr-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-pr-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="pr-dd dropdown">
                    <button type="button" class="pr-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-pr-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-pr-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="pr-sums">
            <div class="pr-sum paid">
                <div class="pr-sum-icon"><i class="fa fa-money"></i></div>
                <div>
                    <div class="pr-sum-label">Total Paid Amount</div>
                    <div class="pr-sum-value">{{ $currency }} {{ number_format($totalPaidAmount, 2) }}</div>
                </div>
            </div>
            <div class="pr-sum due">
                <div class="pr-sum-icon"><i class="fa fa-check"></i></div>
                <div>
                    <div class="pr-sum-label">Payments</div>
                    <div class="pr-sum-value">{{ number_format($paymentsCount) }}</div>
                </div>
            </div>
        </div>
    </form>

    <div class="pr-card pr-table-card" id="payment_report_table">
        <div class="pr-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>

        <div class="table-responsive">
            <table class="pr-table" id="payment_report_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Paid On</th>
                    <th>Source</th>
                    <th>Customer</th>
                    <th>Device</th>
                    <th>Plate No</th>
                    <th>Plan</th>
                    <th>Valid Until</th>
                    <th>Method</th>
                    <th>Received By</th>
                    <th>Transaction ID</th>
                    <th class="num">Amount</th>
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $row)
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td style="white-space:nowrap">{{ $row['paid_at'] }}</td>
                        <td style="white-space:nowrap">{{ $row['source'] }}</td>
                        <td>{{ $row['customer_name'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['plate_number'] ?: '-' }}</td>
                        <td>{{ $row['plan'] }}</td>
                        <td style="white-space:nowrap">{{ $row['valid_until'] }}</td>
                        <td><span class="status-badge status-paid">{{ $row['method'] }}</span></td>
                        <td>{{ $row['received_by'] }}</td>
                        <td style="font-size:12px">{{ $row['transaction'] }}</td>
                        <td class="num" style="white-space:nowrap">{{ $currency }} {{ $row['amount'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="no-data" colspan="12">{!! trans('admin.no_data') !!}</td>
                    </tr>
                @endforelse
                </tbody>

                <tfoot>
                @if ($items->lastPage() > 1)
                    @php $pageTotal = 0; foreach ($items as $r) { $pageTotal += (float) ($r['amount_raw'] ?? 0); } @endphp
                    <tr class="pr-page-total">
                        <td colspan="11">This Page Total ({{ number_format($items->count()) }} payments)</td>
                        <td class="num" style="white-space:nowrap">{{ $currency }} {{ number_format($pageTotal, 2) }}</td>
                    </tr>
                @endif
                <tr class="pr-grand-total">
                    <td colspan="11">Total Paid Amount ({{ number_format($paymentsCount) }} payments{{ $filter['source'] !== '' ? ' - ' . $filter['source'] : '' }})</td>
                    <td class="num" style="white-space:nowrap">{{ $currency }} {{ number_format($totalPaidAmount, 2) }}</td>
                </tr>
                </tfoot>
            </table>
        </div>

        <div class="pr-foot">
            <div class="pr-showing">Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} entries</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#prForm');
    var TITLE = 'Payment Report';
    var FILE  = 'payment_report_{{ date('Y-m-d_H-i-s') }}';

    // ---- quick ranges ----
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function setDate(prefix, d) {
        $form.find('[name=' + prefix + '_day]').val(pad(d.getDate()));
        $form.find('[name=' + prefix + '_month]').val(pad(d.getMonth() + 1));
        $form.find('[name=' + prefix + '_year]').val(d.getFullYear());
    }

    $('.pr-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.pr-qbtn').removeClass('active');
        $(this).addClass('active');
        $('#prRange').val(range);
        $('#prRangeBox').toggleClass('is-disabled', range === 'all');

        if (range === 'custom') return;   // pick dates, then "Generate Report"

        var today = new Date(), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        if (range !== 'all') {
            setDate('from', from); setDate('to', to);
            $form.find('[name=from_time]').val('00:00');
            $form.find('[name=to_time]').val('23:59');
        }
        $form.trigger('submit');
    });

    // changing a date / time field switches to "Custom"
    $('#prRangeBox').on('change', 'select, input[type=time]', function () {
        $('.pr-qbtn').removeClass('active');
        $('.pr-qbtn[data-range=custom]').addClass('active');
        $('#prRange').val('custom');
        $('#prRangeBox').removeClass('is-disabled');
    });

    // picking a source reloads the report straight away
    $('#prSource').on('change', function () { $form.trigger('submit'); });

    // ---- print / download / export (current table) ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#payment_report_table_data tr').each(function () {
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
        var win = window.open('', '_blank', 'width=1100,height=750');
        if (!win) return;
        var sums = $('.pr-sums').clone();
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:24px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:18px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:14px;}' +
            '.pr-sums{display:flex;gap:14px;margin-bottom:14px;} .pr-sum{flex:1;border:1px solid #ddd;border-radius:8px;padding:10px 14px;}' +
            '.pr-sum-icon{display:none;} .pr-sum-label{font-weight:bold;color:#6b7280;} .pr-sum-value{font-size:16px;font-weight:bold;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:5px 8px;text-align:left;font-size:11px;}' +
            'th{background:#fdecee;} .num{text-align:right;} tfoot td{font-weight:bold;}' +
            '.status-badge{font-weight:bold;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.pr-generated').text() + '</div>' +
            $('<div>').append(sums).html() +
            $('<div>').append($('#payment_report_table_data').clone()).html() +
            '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#prPrint').on('click', printReport);
    $(document).on('click', '[data-pr-download]', function () {
        $(this).data('prDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-pr-export]', function () {
        $(this).data('prExport') === 'csv' ? exportCSV() : exportXLS();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
