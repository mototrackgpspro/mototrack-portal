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
    #srvst .ss-dot.ss-run{background:#2563eb}
    #srvst .ss-dot.ss-idle{background:#9ca3af}
    #srvst .ss-jobs{width:100%;border-collapse:collapse;font-size:13px}
    #srvst .ss-jobs th{text-align:left;font-weight:600;color:#6b7280;font-size:12px;padding:8px 10px;border-top:1px solid #eef0f3;white-space:nowrap}
    #srvst .ss-jobs td{padding:8px 10px;border-top:1px solid #eef0f3;vertical-align:top}
    #srvst .ss-jobs tr.ss-job{cursor:pointer}
    #srvst .ss-jobs tr.ss-job:hover td{background:#fafafa}
    #srvst .ss-cmd{font-family:Menlo,Consolas,monospace;font-size:12px;word-break:break-all}
    #srvst .ss-note{display:block;font-size:12px;margin-top:2px;color:#6b7280}
    #srvst .ss-note.ss-bad{color:#b91c1c}
    #srvst .ss-tag{display:inline-block;font-size:11px;padding:1px 6px;border-radius:8px;background:#f3f4f6;color:#4b5563;margin-left:4px}
    #srvst .ss-res-success{color:#15803d;font-weight:600}
    #srvst .ss-res-failed{color:#b91c1c;font-weight:600}
    #srvst .ss-res-running{color:#2563eb;font-weight:600}
    #srvst .ss-res-unknown{color:#b45309;font-weight:600}
    #srvst .ss-more td{background:#f9fafb}
    #srvst .ss-more pre{background:#111827;color:#e5e7eb;border-radius:6px;padding:10px;font-size:12px;max-height:260px;overflow:auto;white-space:pre-wrap;margin:6px 0 0}
    #srvst .ss-runs{border-collapse:collapse;font-size:12px;margin-top:4px}
    #srvst .ss-runs td{padding:3px 12px 3px 0;border:0;background:transparent}
    /* MotoTrack: several servers - one column per server */
    #srvst .ss-cols{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);gap:16px;align-items:start}
    #srvst .ss-col-title{margin:0 0 10px;padding:9px 14px;background:#1f2937;color:#fff;border-radius:8px;font-size:15px;font-weight:600;text-align:center}
    #srvst .ss-cols .ss-row{flex-wrap:wrap;row-gap:2px;column-gap:8px}
    #srvst .ss-cols .ss-name{flex:0 0 calc(100% - 18px)}
    #srvst .ss-cols .ss-detail{flex:0 0 100%;padding-left:18px;overflow-wrap:anywhere}
    /* MotoTrack: web traffic by server - traffic share bar and requests/min chart */
    #srvst .ss-share{display:flex;height:22px;margin:10px 14px;border-radius:6px;overflow:hidden;background:#f3f4f6;font-size:11px;color:#fff;font-weight:600}
    #srvst .ss-share span{display:flex;align-items:center;justify-content:center;white-space:nowrap;overflow:hidden}
    #srvst .ss-chart{padding:4px 14px 10px}
    #srvst .ss-chart svg{width:100%;height:160px;display:block}
    #srvst .ss-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:12px;margin-top:4px}
    #srvst .ss-legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px;vertical-align:-1px}
    @media (max-width:991px){#srvst .ss-cols{grid-auto-flow:row}}
    @media (max-width:767px){#srvst .ss-row{flex-wrap:wrap}#srvst .ss-name{flex:1 1 100%}#srvst .ss-jobs .ss-hide-sm{display:none}}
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

    var openJobs = {};

    function shortTime(t) {
        if (!t) return '-';
        var today = new Date();
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var todayText = today.getFullYear() + '-' + pad(today.getMonth() + 1) + '-' + pad(today.getDate());
        var m = String(t).match(/^(\d{4}-\d{2}-\d{2}) (\d{2}):(\d{2}):(\d{2})$/);
        if (!m) return t;
        var h = parseInt(m[2], 10), ap = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        var clock = pad(h) + ':' + m[3] + ':' + m[4] + ' ' + ap;
        return m[1] === todayText ? clock : m[1].slice(5) + ' ' + clock;
    }

    function took(sec) {
        if (sec === null || sec === undefined) return '-';
        if (sec < 60) return sec + ' s';
        if (sec < 3600) return Math.floor(sec / 60) + ' min ' + (sec % 60) + ' s';
        return Math.floor(sec / 3600) + ' h ' + Math.floor((sec % 3600) / 60) + ' min';
    }

    function result(run) {
        if (!run) return el('span', 'ss-muted', 'never');
        var words = {success: 'OK', failed: 'Failed', running: 'Running', unknown: 'No end reported'};
        var text = words[run.status] || run.status;
        if (run.status === 'failed' && run.exit_code !== null) text += ' (exit ' + run.exit_code + ')';
        return el('span', 'ss-res-' + run.status, text);
    }

    function renderJobs(sch, body) {
        var box = el('div', 'ss-box');
        box.appendChild(el('h4', null, 'Scheduled jobs (app/Console/Kernel.php)'));

        if (!sch || !sch.available) {
            var row = el('div', 'ss-row');
            row.appendChild(el('span', 'ss-dot ss-warn'));
            var d = el('span', 'ss-detail', 'No job history yet. It starts after the deploy that adds it (php artisan migrate runs in the deploy).');
            if (sch && sch.error) d.appendChild(el('span', 'ss-hint', sch.error));
            row.appendChild(d);
            box.appendChild(row);
            body.appendChild(box);
            return;
        }

        if (sch.activity_age !== null && sch.activity_age > 180) {
            var warn = el('div', 'ss-row');
            warn.appendChild(el('span', 'ss-dot ss-fail'));
            warn.appendChild(el('span', 'ss-detail', 'No job has started for ' + ago(sch.activity_age).replace(' ago', '') +
                '. The scheduler (supervisor program "mototrack-scheduler") may be stopped.'));
            box.appendChild(warn);
        }

        var table = el('table', 'ss-jobs');
        var head = el('tr');
        [['', ''], ['Job', ''], ['When', ''], ['Last run', ''], ['Took', 'ss-hide-sm'], ['Result', ''], ['Next run', 'ss-hide-sm'], ['Last 24 h', 'ss-hide-sm']]
            .forEach(function (h) { head.appendChild(el('th', h[1], h[0])); });
        table.appendChild(head);

        sch.tasks.forEach(function (t) {
            var tr = el('tr', 'ss-job');
            var dotCell = el('td');
            dotCell.appendChild(el('span', 'ss-dot ss-' + t.state));
            tr.appendChild(dotCell);

            var job = el('td');
            job.appendChild(el('span', 'ss-cmd', t.command));
            if (t.background) job.appendChild(el('span', 'ss-tag', 'background'));
            if (t.no_overlap) job.appendChild(el('span', 'ss-tag', 'one at a time'));
            if (t.note) job.appendChild(el('span', 'ss-note' + (t.state === 'fail' || t.state === 'warn' ? ' ss-bad' : ''), t.note));
            tr.appendChild(job);

            var when = el('td', null, t.when);
            if (t.when !== t.expression) when.appendChild(el('span', 'ss-note', t.expression));
            tr.appendChild(when);

            tr.appendChild(el('td', null, t.last ? shortTime(t.last.started_at) : '-'));
            tr.appendChild(el('td', 'ss-hide-sm', t.last ? took(t.last.duration_sec) : '-'));
            var res = el('td');
            res.appendChild(result(t.last));
            tr.appendChild(res);
            tr.appendChild(el('td', 'ss-hide-sm', shortTime(t.next_run)));
            var day = el('td', 'ss-hide-sm', t.runs_24h + ' runs');
            if (t.fails_24h) day.appendChild(el('span', 'ss-note ss-bad', t.fails_24h + ' failed'));
            tr.appendChild(day);
            table.appendChild(tr);

            var more = el('tr', 'ss-more');
            more.style.display = openJobs[t.key] ? '' : 'none';
            var cell = el('td');
            cell.colSpan = 8;

            if (t.last_failure) {
                cell.appendChild(el('div', null, 'Last failure: ' + shortTime(t.last_failure.started_at) +
                    ' (exit ' + t.last_failure.exit_code + ', took ' + took(t.last_failure.duration_sec) + ')'));
                cell.appendChild(el('pre', null, t.last_failure.output || (t.background
                    ? 'Background job: its output is not kept. Run the command by hand on the server to see the error.'
                    : 'No output.')));
            }
            if (t.last_skipped) {
                cell.appendChild(el('div', 'ss-muted', 'Last skipped: ' + shortTime(t.last_skipped) + ' (' +
                    (t.skip_reason === 'busy' ? 'the previous run was still working' : 'its condition was off') + ')'));
            }

            var runs = el('table', 'ss-runs');
            if (t.recent.length) {
                var rh = el('tr');
                ['Started', 'Ended', 'Took', 'Result'].forEach(function (h) { rh.appendChild(el('td', 'ss-muted', h)); });
                runs.appendChild(rh);
            }
            t.recent.forEach(function (r) {
                var rr = el('tr');
                rr.appendChild(el('td', null, shortTime(r.started_at)));
                rr.appendChild(el('td', null, shortTime(r.finished_at)));
                rr.appendChild(el('td', null, took(r.duration_sec)));
                var rc = el('td');
                rc.appendChild(result(r));
                rr.appendChild(rc);
                runs.appendChild(rr);
            });
            cell.appendChild(t.recent.length ? runs : el('div', 'ss-muted', 'No runs recorded yet.'));
            more.appendChild(cell);
            table.appendChild(more);

            tr.addEventListener('click', function () {
                openJobs[t.key] = !openJobs[t.key];
                more.style.display = openJobs[t.key] ? '' : 'none';
            });
        });

        box.appendChild(table);
        box.appendChild(el('div', 'ss-row ss-muted', 'Click a job to see its last runs and the error of its last failure. Times are Bangladesh time.'));
        body.appendChild(box);
    }

    var SERIES = ['#2563eb', '#16a34a', '#d97706', '#9333ea', '#dc2626'];

    // MotoTrack: share bar (now) and requests per minute per server over the last 24 h (10-minute steps)
    function renderTraffic(box, checks, chart, title) {
        // same colour for a server / pool in the bar and the chart
        var labels = chart.map(function (srv) { return srv.label; });
        var colour = function (name) {
            var i = labels.indexOf(name);
            if (i < 0) { labels.push(name); i = labels.length - 1; }
            return SERIES[i % SERIES.length];
        };
        var bar = el('div', 'ss-share');
        checks.forEach(function (c) {
            if (c.share === undefined || !c.share) return;
            var name = c.name.replace(/^Pool | - (up|down)$/g, '');
            var part = el('span', null, c.share >= 8 ? name + ' ' + c.share + '%' : '');
            part.style.width = c.share + '%';
            part.style.background = colour(name);
            part.title = c.name + ': ' + c.share + '%';
            bar.appendChild(part);
        });
        box.appendChild(bar);

        var all = [];
        chart.forEach(function (srv) { srv.points.forEach(function (p) { all.push(p); }); });
        if (!all.length) return;

        var W = 800, H = 160, P = 24;
        var minX = Math.min.apply(null, all.map(function (p) { return p[0]; }));
        var maxX = Math.max.apply(null, all.map(function (p) { return p[0]; }));
        var maxY = Math.max(1, Math.max.apply(null, all.map(function (p) { return p[1]; })));
        var x = function (v) { return P + (maxX === minX ? 0 : (v - minX) / (maxX - minX) * (W - 2 * P)); };
        var y = function (v) { return H - P - v / maxY * (H - 2 * P); };
        var NS = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(NS, 'svg');
        svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
        svg.setAttribute('preserveAspectRatio', 'none');
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', 'Requests per minute per server, last 24 hours');

        var text = function (tx, ty, str, anchor) {
            var t = document.createElementNS(NS, 'text');
            t.setAttribute('x', tx); t.setAttribute('y', ty); t.setAttribute('font-size', '11'); t.setAttribute('fill', '#6b7280');
            if (anchor) t.setAttribute('text-anchor', anchor);
            t.textContent = str;
            svg.appendChild(t);
        };
        var base = document.createElementNS(NS, 'line');
        base.setAttribute('x1', P); base.setAttribute('x2', W - P); base.setAttribute('y1', H - P); base.setAttribute('y2', H - P);
        base.setAttribute('stroke', '#e5e7eb');
        svg.appendChild(base);
        text(P, 12, maxY + ' req/min');
        var hm = function (ts) { var d = new Date(ts * 1000); return (d.getHours() < 10 ? '0' : '') + d.getHours() + ':' + (d.getMinutes() < 10 ? '0' : '') + d.getMinutes(); };
        text(P, H - 6, hm(minX));
        text(W - P, H - 6, hm(maxX), 'end');

        var legend = el('div', 'ss-legend');
        chart.forEach(function (srv, i) {
            var line = document.createElementNS(NS, 'polyline');
            line.setAttribute('fill', 'none');
            line.setAttribute('stroke', colour(srv.label));
            line.setAttribute('stroke-width', '2');
            line.setAttribute('vector-effect', 'non-scaling-stroke');
            line.setAttribute('points', srv.points.map(function (p) { return x(p[0]) + ',' + y(p[1]); }).join(' '));
            svg.appendChild(line);
            var item = el('span', null, srv.label);
            var sw = el('i');
            sw.style.background = colour(srv.label);
            item.insertBefore(sw, item.firstChild);
            legend.appendChild(item);
        });

        var wrap = el('div', 'ss-chart');
        wrap.appendChild(el('div', 'ss-muted', title));
        wrap.appendChild(svg);
        wrap.appendChild(legend);
        box.appendChild(wrap);
    }

    function render(s) {
        var body = document.getElementById('ss-body');
        var banner = document.getElementById('ss-banner');
        var sum = document.getElementById('ss-summary');
        body.textContent = '';
        banner.textContent = '';
        sum.textContent = '';

        if (!s.available) {
            renderJobs(s.schedule, body);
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

        document.getElementById('ss-when').textContent = 'Checked ' + (s.generated_at || '') + ' (' + ago(s.age) + ')' + (s.host ? ' on ' + s.host : '')
            + (s.timings ? ' - page data built in ' + (s.timings.jobs_ms + s.timings.redis_ms) + ' ms (job history ' + s.timings.jobs_ms + ' ms, other servers ' + s.timings.redis_ms + ' ms)' : '');

        var badJobs = (s.schedule && s.schedule.tasks ? s.schedule.tasks : []).filter(function (t) { return t.state === 'fail'; }).length;
        if (badJobs) {
            sum.appendChild(el('span', 'ss-pill ss-fail', badJobs + ' job' + (badJobs === 1 ? '' : 's') + ' failing'));
            sum.appendChild(document.createTextNode(' '));
        }

        renderJobs(s.schedule, body);

        // MotoTrack: several servers - each server's sections go in its own column. With one server no group
        // has a "server", so the page looks as before.
        var columns = {};

        s.groups.forEach(function (g) {
            var box = el('div', 'ss-box');
            box.appendChild(el('h4', null, g.server ? g.base : g.name));
            g.checks.forEach(function (c) {
                var row = el('div', 'ss-row');
                row.appendChild(el('span', 'ss-dot ss-' + c.status));
                row.appendChild(el('span', 'ss-name', c.name));
                var d = el('span', 'ss-detail', c.detail);
                if (c.hint) d.appendChild(el('span', 'ss-hint', c.hint));
                row.appendChild(d);
                box.appendChild(row);
            });

            if (g.base === 'Web traffic by server' && s.traffic_chart) {
                renderTraffic(box, g.checks, s.traffic_chart, 'Requests per minute in each server\'s nginx log, last 24 hours');
            }
            if (g.base === 'Load balancer (Cloudflare)' && s.lb_chart) {
                renderTraffic(box, g.checks, s.lb_chart, 'Requests per minute Cloudflare sent to each pool, last 24 hours');
            }

            if (!g.server) {
                body.appendChild(box);
                return;
            }

            if (!columns[g.server]) {
                columns[g.server] = el('div');
                columns[g.server].appendChild(el('div', 'ss-col-title', g.server));
            }
            columns[g.server].appendChild(box);
        });

        // fixed order whichever server serves the page; "Node A" is the first node
        var sortName = function (name) { return name.replace(/\bA$/, '1'); };
        var names = Object.keys(columns).sort(function (a, b) {
            return sortName(a).localeCompare(sortName(b), undefined, {numeric: true});
        });

        if (names.length) {
            var grid = el('div', 'ss-cols');
            names.forEach(function (name) { grid.appendChild(columns[name]); });
            body.appendChild(grid);
        }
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
