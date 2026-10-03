@extends('admin::Layouts.default')

@php
    $monthNames = ['01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'];
    $thisYear   = (int) date('Y');
    $years      = range($thisYear - 4, $thisYear + 1);
    $pageFirst  = $items->firstItem() ?: 0;
    $pageLast   = $items->lastItem() ?: 0;
@endphp

@section('styles')
<style>
    #llrep{
        --lr-red:var(--mt-red, #e11d2e); --lr-red-dark:var(--mt-red-dark, #b8141f);
        --lr-red-soft:var(--mt-red-soft, #fdecee); --lr-red-soft2:var(--mt-red-soft2, #fff5f6);
        --lr-ink:var(--mt-ink, #1f2937); --lr-muted:var(--mt-muted, #6b7280); --lr-line:#e8ebf0;
        --lr-green:#16a34a;
        color:var(--lr-ink); padding-bottom:20px;
    }
    #llrep .lr-card{ background:#fff; border:1px solid var(--lr-line); border-radius:14px; padding:18px 20px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:16px; }

    #llrep .lr-label{ display:block; font-size:12.5px; font-weight:700; color:var(--lr-ink); margin:0 0 6px; }
    #llrep .lr-quick{ display:flex; flex-wrap:wrap; gap:10px; }
    #llrep .lr-qbtn{ height:42px; min-width:130px; padding:0 18px; border:1px solid var(--lr-line); border-radius:9px; background:#fff; color:var(--lr-ink);
        font-weight:600; font-size:13.5px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #llrep .lr-qbtn i{ color:var(--lr-red); }
    #llrep .lr-qbtn:hover{ border-color:var(--lr-red); color:var(--lr-red); }
    #llrep .lr-qbtn.active{ background:var(--lr-red); border-color:var(--lr-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #llrep .lr-qbtn.active i{ color:#fff; }

    #llrep .lr-sep{ height:1px; background:var(--lr-line); margin:16px 0; }

    #llrep .lr-grid{ display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)) auto; gap:14px; align-items:end; }
    #llrep .lr-input{ display:flex; align-items:stretch; border:1px solid var(--lr-line); border-radius:9px; background:#fff; overflow:hidden; height:42px; }
    #llrep .lr-input > i{ width:42px; display:flex; align-items:center; justify-content:center; color:var(--lr-red); border-right:1px solid var(--lr-line); background:var(--lr-red-soft2); flex-shrink:0; }
    #llrep .lr-input select,
    #llrep .lr-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13.5px; background:#fff; color:var(--lr-ink); height:100%; }
    #llrep .lr-input:focus-within{ border-color:var(--lr-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }
    #llrep .lr-dates.is-disabled .lr-input{ opacity:.55; }

    #llrep .lr-generate{ height:44px; padding:0 26px; border:none; border-radius:9px; background:var(--lr-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #llrep .lr-generate:hover{ background:var(--lr-red-dark); }

    #llrep .lr-bottom{ display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px; margin-top:16px; }
    #llrep .lr-bottom .lr-search{ min-width:260px; }
    #llrep .lr-btns{ display:flex; gap:10px; margin-left:auto; flex-wrap:wrap; }
    #llrep .lr-abtn{ height:42px; padding:0 20px; border-radius:9px; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:8px; cursor:pointer; border:1px solid transparent; }
    #llrep .lr-abtn.print{ background:#fff; border-color:var(--lr-red); color:var(--lr-red); }
    #llrep .lr-abtn.print:hover{ background:var(--lr-red-soft2); }
    #llrep .lr-abtn.download{ background:var(--lr-red); color:#fff; }
    #llrep .lr-abtn.download:hover{ background:var(--lr-red-dark); }
    #llrep .lr-abtn.export{ background:var(--lr-green); color:#fff; }
    #llrep .lr-abtn.export:hover{ background:#12823b; }
    #llrep .lr-dd .dropdown-menu{ min-width:170px; border-radius:10px; padding:6px; border:1px solid var(--lr-line); box-shadow:0 12px 30px -12px rgba(15,23,42,.3); }
    #llrep .lr-dd .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
    #llrep .lr-dd .dropdown-menu > li > a:hover{ background:var(--lr-red-soft2); color:var(--lr-red); }
    #llrep .lr-dd .dropdown-menu > li > a i{ width:18px; color:var(--lr-muted); }

    #llrep .lr-generated{ text-align:right; font-size:12.5px; color:var(--lr-red); margin-bottom:10px; }
    #llrep .lr-generated i{ margin-right:5px; }
    #llrep table.lr-table{ width:100%; border-collapse:collapse; font-size:13px; }
    #llrep table.lr-table thead th{ background:var(--lr-red-soft2); color:var(--lr-ink); font-weight:700; padding:11px 12px; border-bottom:2px solid var(--lr-red-soft); text-align:left; white-space:nowrap; }
    #llrep table.lr-table tbody td{ padding:10px 12px; border-bottom:1px solid var(--lr-line); text-align:left; vertical-align:middle; }
    #llrep table.lr-table tbody tr:hover td{ background:#fcfcfd; }
    #llrep table.lr-table td.lr-nearby{ min-width:220px; max-width:320px; white-space:normal; word-break:break-word; line-height:1.4; }
    #llrep table.lr-table td.no-data{ text-align:center; padding:28px; color:var(--lr-muted); }
    #llrep .lr-nowrap{ white-space:nowrap; }

    #llrep .status-badge{ display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:6px; font-size:11px; font-weight:800; color:#fff; text-transform:uppercase; white-space:nowrap; }
    #llrep .status-badge:before{ content:""; width:7px; height:7px; border-radius:50%; background:rgba(255,255,255,.85); }
    #llrep .status-online{ background:var(--lr-green); }
    #llrep .status-offline{ background:#9ca3af; }
    #llrep .status-ack{ background:#f59e0b; }
    #llrep .status-engine{ background:#2f7bd1; }
    #llrep .status-blocked{ background:var(--lr-red); }

    #llrep .lr-map-btn{ display:inline-flex; align-items:center; gap:7px; height:34px; padding:0 14px; border-radius:8px; border:none; background:var(--lr-red); color:#fff;
        font-size:12px; font-weight:700; white-space:nowrap; cursor:pointer; }
    #llrep .lr-map-btn:hover{ background:var(--lr-red-dark); }
    #llrep .lr-map-btn[disabled]{ background:#d1d5db; cursor:not-allowed; }

    #llrep .lr-foot{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:12px; }
    #llrep .lr-showing{ font-size:13px; color:var(--lr-muted); }
    #llrep .lr-foot .pagination{ margin:0; }
    #llrep .lr-foot .pagination > li > a,
    #llrep .lr-foot .pagination > li > span{ border-radius:7px; margin-left:4px; color:var(--lr-ink); border-color:var(--lr-line); }
    #llrep .lr-foot .pagination > .active > span,
    #llrep .lr-foot .pagination > .active > a{ background:var(--lr-red); border-color:var(--lr-red); color:#fff; }

    /* map modal */
    #lrMapModal .modal-content{ border-radius:14px; overflow:hidden; border:none; }
    #lrMapModal .modal-header{ border-bottom:1px solid var(--mt-line, #eceef2); }
    #lrMapModal .modal-title{ font-weight:800; }
    #lrMapModal .modal-title i{ color:var(--mt-red, #e11d2e); margin-right:6px; }
    #lrMap{ height:420px; background:#eef2f7; }
    #lrMapModal .lr-map-info{ padding:12px 16px; font-size:13px; display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; align-items:center; }
    #lrMapModal .lr-map-info a{ color:var(--mt-red, #e11d2e); font-weight:700; }
    .lr-pin{ width:18px; height:18px; border-radius:50%; background:#e11d2e; border:3px solid #fff; box-shadow:0 2px 6px rgba(0,0,0,.45); }

    @media (max-width:1199px){ #llrep .lr-grid{ grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:767px){
        #llrep .lr-grid{ grid-template-columns:1fr 1fr; }
        #llrep .lr-btns{ margin-left:0; }
        #llrep .lr-bottom .lr-search{ min-width:0; width:100%; }
    }
</style>
@stop

@section('content')
<div id="llrep">
    <form class="lr-card" method="get" action="{{ route('reports.distance_report_lastlocation') }}" id="lrForm">
        <input type="hidden" name="range" id="lrRange" value="{{ $filter['range'] }}">

        <label class="lr-label">Quick Date Selection</label>
        <div class="lr-quick">
            <button type="button" class="lr-qbtn {{ $filter['range'] == 'all' ? 'active' : '' }}" data-range="all"><i class="fa fa-list"></i> All</button>
            <button type="button" class="lr-qbtn {{ $filter['range'] == 'today' ? 'active' : '' }}" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="lr-qbtn {{ $filter['range'] == 'yesterday' ? 'active' : '' }}" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="lr-qbtn {{ $filter['range'] == 'last7' ? 'active' : '' }}" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="lr-qbtn {{ $filter['range'] == 'custom' ? 'active' : '' }}" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>
        </div>

        <div class="lr-sep"></div>

        <div class="lr-grid">
            <div class="lr-dates {{ $filter['range'] == 'all' ? 'is-disabled' : '' }}">
                <label class="lr-label">From Date</label>
                <div class="lr-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="from_date" value="{{ $filter['from_date'] }}" class="lr-date">
                </div>
            </div>
            <div class="lr-dates {{ $filter['range'] == 'all' ? 'is-disabled' : '' }}">
                <label class="lr-label">To Date</label>
                <div class="lr-input"><i class="fa fa-calendar"></i>
                    <input type="date" name="to_date" value="{{ $filter['to_date'] }}" class="lr-date">
                </div>
            </div>
            <div class="lr-dates {{ $filter['range'] == 'all' ? 'is-disabled' : '' }}">
                <label class="lr-label">Month</label>
                <div class="lr-input"><i class="fa fa-calendar"></i>
                    <select id="lrMonth">
                        @foreach ($monthNames as $mv => $mn)
                            <option value="{{ $mv }}" {{ $filter['month'] == $mv ? 'selected' : '' }}>{{ $mn }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="lr-dates {{ $filter['range'] == 'all' ? 'is-disabled' : '' }}">
                <label class="lr-label">Year</label>
                <div class="lr-input"><i class="fa fa-calendar"></i>
                    <select id="lrYear">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" {{ $filter['year'] == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="lr-label">Vehicle</label>
                <div class="lr-input"><i class="fa fa-car"></i>
                    <select name="device_id">
                        <option value="">All Vehicles</option>
                        @foreach ($allDevices as $d)
                            <option value="{{ $d->id }}" {{ $filter['device_id'] == $d->id ? 'selected' : '' }}>{{ $d->name }}{{ $d->plate_number ? ' (' . $d->plate_number . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <button type="submit" class="lr-generate"><i class="fa fa-search"></i> Generate Report</button>
            </div>
        </div>

        <div class="lr-bottom">
            <div class="lr-search">
                <label class="lr-label">Search</label>
                <div class="lr-input"><i class="fa fa-search"></i>
                    <input type="text" name="search_phrase" value="{{ $search }}" placeholder="Search vehicles">
                </div>
            </div>

            <div class="lr-btns">
                <button type="button" class="lr-abtn print" id="lrPrint"><i class="fa fa-print"></i> Print</button>
                <div class="lr-dd dropdown">
                    <button type="button" class="lr-abtn download" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-download"></i> Download <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-lr-download="csv"><i class="fa fa-file-text-o"></i> CSV file</a></li>
                        <li><a href="javascript:" data-lr-download="pdf"><i class="fa fa-file-pdf-o"></i> PDF (Save as PDF)</a></li>
                    </ul>
                </div>
                <div class="lr-dd dropdown">
                    <button type="button" class="lr-abtn export" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-file-excel-o"></i> Export <i class="fa fa-angle-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <li><a href="javascript:" data-lr-export="xls"><i class="fa fa-file-excel-o"></i> Excel (.xls)</a></li>
                        <li><a href="javascript:" data-lr-export="csv"><i class="fa fa-file-text-o"></i> CSV (.csv)</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </form>

    <div class="lr-card" id="lastlocation_report_table">
        <div class="lr-generated"><i class="fa fa-clock-o"></i> Generated on: {{ $generatedAt }}</div>

        <div class="table-responsive">
            <table class="lr-table" id="lastlocation_report_table_data">
                <thead>
                <tr>
                    <th>Sl.</th>
                    <th>Vehicle</th>
                    <th>Customer (Subadmin)</th>
                    <th>Model</th>
                    <th>Chassis No.</th>
                    <th>Installation</th>
                    <th>Last Status</th>
                    <th>Last Location Time</th>
                    <th>Nearby Landmark</th>
                    <th class="lr-action">Action</th>
                </tr>
                </thead>

                <tbody>
                @php $si = $items->firstItem(); @endphp
                @forelse ($items as $row)
                    @php
                        $statusCode  = $row['status'];
                        $statusClass = in_array($statusCode, ['online', 'ack', 'engine', 'blocked']) ? 'status-' . $statusCode : 'status-offline';
                    @endphp
                    <tr>
                        <td>{{ $si++ }}</td>
                        <td>{{ $row['vehicle'] }}</td>
                        <td>{{ $row['customer'] }}</td>
                        <td>{{ $row['model'] }}</td>
                        <td>{{ $row['chassis_no'] }}</td>
                        <td class="lr-nowrap">{{ $row['installation_date'] }}</td>
                        <td><span class="status-badge {{ $statusClass }}">{{ $statusCode }}</span></td>
                        <td class="lr-nowrap">{{ $row['last_loc_time'] }}</td>
                        <td class="lr-nearby">{{ $row['nearby'] }}</td>
                        <td class="lr-action">
                            @if (!is_null($row['lat']) && !is_null($row['lng']))
                                <button type="button" class="lr-map-btn"
                                        data-lat="{{ $row['lat'] }}" data-lng="{{ $row['lng'] }}"
                                        data-name="{{ $row['vehicle'] }}" data-time="{{ $row['last_loc_time'] }}"
                                        data-address="{{ $row['nearby'] }}">
                                    <i class="fa fa-map-marker"></i> View on Map
                                </button>
                            @else
                                <button type="button" class="lr-map-btn" disabled title="No location"><i class="fa fa-map-marker"></i> View on Map</button>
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

        <div class="lr-foot">
            <div class="lr-showing">Showing {{ $pageFirst }} to {{ $pageLast }} of {{ $items->total() }} vehicles</div>
            <div class="nav-pagination">{!! $items->render() !!}</div>
        </div>
    </div>
</div>

<div class="modal fade" id="lrMapModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-map-marker"></i> <span id="lrMapTitle"></span></h4>
            </div>
            <div id="lrMap"></div>
            <div class="lr-map-info">
                <span id="lrMapAddress"></span>
                <a href="#" target="_blank" rel="noopener" id="lrMapGoogle"><i class="fa fa-external-link"></i> Open in Google Maps</a>
            </div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var $form = $('#lrForm');
    var TITLE = 'Vehicle Last Location Report';
    var FILE  = 'vehicle_last_location_{{ date('Y-m-d_H-i-s') }}';

    // ---- quick ranges ----
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }

    function setCustom() {
        $('.lr-qbtn').removeClass('active');
        $('.lr-qbtn[data-range=custom]').addClass('active');
        $('#lrRange').val('custom');
        $('.lr-dates').removeClass('is-disabled');
    }

    $('.lr-qbtn').on('click', function () {
        var range = $(this).data('range');
        $('.lr-qbtn').removeClass('active');
        $(this).addClass('active');
        $('#lrRange').val(range);
        $('.lr-dates').toggleClass('is-disabled', range === 'all');

        if (range === 'custom') return;   // pick dates, then "Generate Report"

        var today = new Date(), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7')     { from.setDate(today.getDate() - 6); }
        if (range !== 'all') {
            $form.find('[name=from_date]').val(ymd(from));
            $form.find('[name=to_date]').val(ymd(to));
        }
        $form.trigger('submit');
    });

    $form.on('change', '.lr-date', setCustom);

    // Month / Year: whole month
    $('#lrMonth, #lrYear').on('change', function () {
        var y = parseInt($('#lrYear').val(), 10), m = parseInt($('#lrMonth').val(), 10);
        $form.find('[name=from_date]').val(ymd(new Date(y, m - 1, 1)));
        $form.find('[name=to_date]').val(ymd(new Date(y, m, 0)));
        setCustom();
    });

    // ---- print / download / export ----
    function cellText($c) { return $c.text().replace(/\s+/g, ' ').trim(); }

    function tableRows() {
        var rows = [];
        $('#lastlocation_report_table_data tr').each(function () {
            var row = [];
            $(this).find('th,td').not('.lr-action').each(function () { row.push(cellText($(this))); });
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
        var $table = $('#lastlocation_report_table_data').clone();
        $table.find('.lr-action').remove();
        var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:24px;color:#1f2937;}' +
            'h2{margin:0 0 4px;font-size:18px;color:#e11d2e;} .meta{color:#6b7280;margin-bottom:14px;}' +
            'table{border-collapse:collapse;width:100%;} th,td{border:1px solid #bbb;padding:5px 8px;text-align:left;font-size:11px;}' +
            'th{background:#fdecee;} .status-badge{font-weight:bold;text-transform:uppercase;}';
        win.document.open();
        win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + TITLE + '</title><style>' + css + '</style></head><body>' +
            '<h2>' + TITLE + '</h2><div class="meta">' + $('.lr-generated').text() + '</div>' +
            $('<div>').append($table).html() + '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(function () { win.print(); }, 250);
    }

    $('#lrPrint').on('click', printReport);
    $(document).on('click', '[data-lr-download]', function () {
        $(this).data('lrDownload') === 'pdf' ? printReport() : exportCSV();
    });
    $(document).on('click', '[data-lr-export]', function () {
        $(this).data('lrExport') === 'csv' ? exportCSV() : exportXLS();
    });

    // ---- View on Map (modal) ----
    var lrMap = null, lrMarker = null, lrTarget = null;

    $(document).on('click', '.lr-map-btn:not([disabled])', function () {
        var $b = $(this);
        lrTarget = { lat: parseFloat($b.data('lat')), lng: parseFloat($b.data('lng')), name: $b.data('name'), time: $b.data('time'), address: $b.data('address') };
        $('#lrMapTitle').text(lrTarget.name);
        $('#lrMapAddress').text((lrTarget.address && lrTarget.address !== '-' ? lrTarget.address + ' · ' : '') + lrTarget.time);
        $('#lrMapGoogle').attr('href', 'https://www.google.com/maps?q=' + lrTarget.lat + ',' + lrTarget.lng);
        $('#lrMapModal').modal('show');
    });

    $('#lrMapModal').on('shown.bs.modal', function () {
        if (!lrTarget || typeof L === 'undefined') return;
        var pos = [lrTarget.lat, lrTarget.lng];

        if (!lrMap) {
            lrMap = L.map('lrMap').setView(pos, 16);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(lrMap);
        }
        lrMap.invalidateSize();
        lrMap.setView(pos, 16);

        if (lrMarker) lrMap.removeLayer(lrMarker);
        lrMarker = L.marker(pos, { icon: L.divIcon({ className: '', iconSize: [18, 18], iconAnchor: [9, 9], html: '<div class="lr-pin"></div>' }) })
            .addTo(lrMap)
            .bindPopup('<b>' + $('<div>').text(lrTarget.name).html() + '</b><br>' + $('<div>').text(lrTarget.time).html())
            .openPopup();
    });
})(jQuery);
</script>
@include('admin::Reports.partials.searchable_select')
@stop
