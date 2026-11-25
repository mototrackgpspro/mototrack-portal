@extends('Admin.Layouts.default')

@section('styles')
<style>
    #dbbk{color:#1f2937;padding-bottom:24px}
    #dbbk h3{margin:0 0 6px;font-size:18px;font-weight:600}
    #dbbk .bk-muted{color:#6b7280;font-size:12px}
    #dbbk .bk-banner{border-radius:8px;padding:10px 14px;margin:12px 0;font-size:13px}
    #dbbk .bk-ok{background:#dcfce7;color:#15803d;border:1px solid #86efac}
    #dbbk .bk-fail{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}
    #dbbk .bk-warn{background:#fef3c7;color:#92400e;border:1px solid #fcd34d}
    #dbbk table{width:100%;background:#fff;border:1px solid #e5e7eb;border-radius:8px;border-collapse:separate;border-spacing:0;overflow:hidden}
    #dbbk th,#dbbk td{padding:9px 14px;font-size:13px;text-align:left;border-top:1px solid #eef0f3}
    #dbbk th{background:#fdecee;border-top:0;text-transform:uppercase;font-size:12px;letter-spacing:.03em}
    #dbbk .bk-note{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;margin-top:16px;font-size:13px}
</style>
@stop

@section('content')
<div id="dbbk">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
        <div>
            <h3>DB Backups</h3>
            <div class="bk-muted">Made on Server 1 when you click Generate backup, copied to every web server. This page is served by: {{ $server }}</div>
        </div>
        <form method="POST" action="{{ route('admin.db_backups.generate') }}"
              onsubmit="this.querySelector('button').disabled=true;">
            @csrf
            <button type="submit" class="btn btn-primary" @if ($requested || $running) disabled @endif>
                <i class="fa fa-database"></i> Generate backup
            </button>
        </form>
    </div>

    @if (session('dbbk_msg'))
        <div class="bk-banner bk-warn">{{ session('dbbk_msg') }}</div>
    @endif

    @php
        $fmt = function ($b) { return $b >= 1073741824 ? round($b / 1073741824, 2) . ' GB' : round($b / 1048576, 1) . ' MB'; };
        
    @endphp

    @if ($running)
        <div class="bk-banner bk-warn"><i class="fa fa-spinner fa-spin"></i> Backup is being made on Server 1 (started {{ date('h:i A', $running) }}). This page refreshes by itself.</div>
    @elseif ($requested)
        <div class="bk-banner bk-warn"><i class="fa fa-clock-o"></i> Backup requested at {{ date('h:i A', $requested) }}. Server 1 starts it within a minute. This page refreshes by itself.</div>
    @endif

    @if (!$status)
        <div class="bk-banner bk-warn">No backup yet. Click <b>Generate backup</b> to make one.</div>
    @elseif (empty($status['ok']))
        <div class="bk-banner bk-fail">The last backup run had a problem: {{ $status['error'] ?? 'unknown error' }}</div>
    @elseif (empty($status['generated_ts']))
        <div class="bk-banner bk-warn">No backup made yet. Click <b>Generate backup</b> to make one.</div>
    @else
        <div class="bk-banner bk-ok">Last backup: {{ date('d M Y, h:i A', (int) $status['generated_ts']) }} (took {{ (int) ($status['took_s'] ?? 0) }} s)</div>
    @endif

    <table>
        <thead><tr><th>File</th><th>Contents</th><th>Size</th><th>Made</th><th></th></tr></thead>
        <tbody>
        @forelse ($files as $f)
            <tr>
                <td>{{ $f['name'] }}</td>
                <td>{{ $f['type'] }}</td>
                <td>{{ $fmt($f['size']) }}</td>
                <td>{{ date('d M Y, h:i A', $f['time']) }}</td>
                <td style="white-space:nowrap">
                    <a class="btn btn-xs btn-primary" href="{{ route('admin.db_backups.download', $f['name']) }}"><i class="fa fa-download"></i> Download</a>
                    <form method="POST" action="{{ route('admin.db_backups.delete', $f['name']) }}" style="display:inline"
                          onsubmit="return confirm('Delete {{ $f['name'] }} on ALL servers? Download it first - this cannot be undone.');">
                        @csrf
                        <button type="submit" class="btn btn-xs btn-danger"><i class="fa fa-trash"></i> Delete</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="bk-muted">No backup files on this server yet.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="bk-note">
        <b>These files contain all customer data.</b> Keep downloaded copies in a safe place. Every download and delete is logged.<br>
        Delete removes the backup from all servers (this one at once, the others within a minute).<br>
        Backups are never removed automatically - delete old ones here to free disk space.<br>
        Restore the portal database: <code>zcat mototrack-portal-DATE.sql.gz | mysql mototrack_portal</code> (replaces its tables).<br>
        Add one day of GPS positions (older files): <code>zcat mototrack-positions-DAY.sql.gz | mysql mototrack_traccar</code> (only adds, never deletes).
    </div>
</div>
@stop

@if ($requested || $running)
@section('javascript')
<script>setTimeout(function () { window.location.reload(); }, 15000);</script>
@stop
@endif
