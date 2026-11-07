@extends('Admin.Layouts.default')

@section('styles')
<style>
    #srvst{color:#1f2937;padding-bottom:24px}
    #srvst .ss-head{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:14px}
    #srvst .ss-head h3{margin:0;font-size:18px;font-weight:600}
    #srvst .ss-pill{display:inline-block;padding:3px 10px;border-radius:12px;font-size:12px;font-weight:600}
    #srvst .ss-ok{background:#dcfce7;color:#15803d}
    #srvst .ss-warn{background:#fef3c7;color:#b45309}
    #srvst .ss-fail{background:#fee2e2;color:#b91c1c}
    #srvst .ss-muted{color:#6b7280;font-size:12px}
    #srvst .ss-banner{border-radius:8px;padding:10px 14px;margin-bottom:14px;font-size:13px}
    #srvst .ss-banner.ss-stale{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}
    #srvst .ss-box{background:#fff;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:16px;overflow:hidden}
    #srvst .ss-box h4{margin:0;padding:10px 14px;background:#fdecee;font-size:13px;text-transform:uppercase;letter-spacing:.03em}
    #srvst .ss-row{display:flex;align-items:flex-start;gap:12px;padding:9px 14px;border-top:1px solid #eef0f3;font-size:13px}
    #srvst .ss-dot{flex:0 0 10px;height:10px;border-radius:50%;margin-top:4px}
    #srvst .ss-dot.ss-ok{background:#16a34a}
    #srvst .ss-dot.ss-warn{background:#f59e0b}
    #srvst .ss-dot.ss-fail{background:#dc2626}
    #srvst .ss-name{flex:0 0 260px;font-weight:600}
    #srvst .ss-detail{flex:1;word-break:break-word}
    #srvst .ss-hint{display:block;color:#b91c1c;font-size:12px;margin-top:2px}
    #srvst .ss-empty{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;font-size:13px}
    #srvst .ss-empty code{background:#f3f4f6;border-radius:4px;padding:2px 6px;word-break:break-all}
    @media (max-width:767px){#srvst .ss-row{flex-wrap:wrap}#srvst .ss-name{flex:1 1 100%}}
</style>
@stop

@section('content')
<div id="srvst">
    <div class="ss-head">
        <h3><i class="fa fa-heartbeat"></i> Server Status</h3>
        <span id="ss-summary"></span>
        <span class="ss-muted" id="ss-when"></span>
        <a href="javascript:" class="btn btn-default btn-sm" id="ss-refresh"><i class="fa fa-refresh"></i> Refresh</a>
    </div>

    <div id="ss-banner"></div>
    <div id="ss-body"></div>
</div>
@stop

@section('javascript')
<script>
(function () {
    var dataUrl = @json(route('admin.server_status.data'));
    var initial = @json($status);
    var timer = null;

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    }

    function ago(seconds) {
        if (seconds === null || seconds === undefined) return '';
        if (seconds < 90) return seconds + ' sec ago';
        return Math.round(seconds / 60) + ' min ago';
    }

    function render(s) {
        var body = document.getElementById('ss-body');
        var banner = document.getElementById('ss-banner');
        var sum = document.getElementById('ss-summary');
        body.textContent = '';
        banner.textContent = '';
        sum.textContent = '';

        if (!s.available) {
            var empty = el('div', 'ss-empty');
            empty.appendChild(el('p', null, 'No monitor data yet. The collector has not run on the server.'));
            empty.appendChild(el('p', null, 'On the VPS, add this line to root\'s crontab (crontab -e):'));
            empty.appendChild(el('code', null, '* * * * * /usr/bin/php /var/www/mototrack/scripts/monitor-collect.php >> /var/log/mototrack-monitor.log 2>&1'));
            body.appendChild(empty);
            return;
        }

        if (s.stale) {
            banner.appendChild(el('div', 'ss-banner ss-stale',
                'The collector has not reported for ' + ago(s.age).replace(' ago', '') + '. The values below are old. Check that root\'s cron is running scripts/monitor-collect.php.'));
        }

        [['fail', 'problem'], ['warn', 'warning'], ['ok', 'OK']].forEach(function (x) {
            var n = (s.summary && s.summary[x[0]]) || 0;
            if (n || x[0] === 'ok') {
                sum.appendChild(el('span', 'ss-pill ss-' + x[0], n + ' ' + x[1] + (n === 1 || x[0] === 'ok' ? '' : 's')));
                sum.appendChild(document.createTextNode(' '));
            }
        });

        document.getElementById('ss-when').textContent = 'Checked ' + (s.generated_at || '') + ' (' + ago(s.age) + ')' + (s.host ? ' on ' + s.host : '');

        s.groups.forEach(function (g) {
            var box = el('div', 'ss-box');
            box.appendChild(el('h4', null, g.name));
            g.checks.forEach(function (c) {
                var row = el('div', 'ss-row');
                row.appendChild(el('span', 'ss-dot ss-' + c.status));
                row.appendChild(el('span', 'ss-name', c.name));
                var d = el('span', 'ss-detail', c.detail);
                if (c.hint) d.appendChild(el('span', 'ss-hint', c.hint));
                row.appendChild(d);
                box.appendChild(row);
            });
            body.appendChild(box);
        });
    }

    function load() {
        fetch(dataUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.json(); })
            .then(render)
            .catch(function () { /* keep what is shown */ });
    }

    render(initial);
    document.getElementById('ss-refresh').addEventListener('click', load);
    timer = setInterval(load, 30000);
})();
</script>
@stop
