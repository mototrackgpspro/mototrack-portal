@extends('Admin.Layouts.default')

@section('styles')
    <style>
        .cmsv6-video { --red: {{ $color }}; --red-dark: #9a1b1b; --card: #fff; --text: #222; --muted: #777; --line: #e3e3e3; }
        .cmsv6-video, .cmsv6-video * { box-sizing: border-box; }
        .cmsv6-video .wrap { display: flex; height: calc(100vh - 150px); min-height: 520px; background: var(--card); border: 1px solid var(--line); border-radius: 4px; overflow: hidden; }
        .cmsv6-video aside { width: 320px; background: var(--card); border-right: 1px solid var(--line); display: flex; flex-direction: column; }
        .cmsv6-video aside input { margin: 12px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 4px; }
        .cmsv6-video .list { overflow-y: auto; flex: 1; }
        .cmsv6-video .dev { padding: 10px 14px; border-bottom: 1px solid var(--line); cursor: pointer; }
        .cmsv6-video .dev:hover { background: #fafafa; }
        .cmsv6-video .dev.active { background: #fdecec; border-left: 4px solid var(--red); padding-left: 10px; }
        .cmsv6-video .dev .n { font-weight: 600; font-size: 14px; }
        .cmsv6-video .dev .s { font-size: 12px; color: var(--muted); margin-top: 2px; word-break: break-word; }
        .cmsv6-video .dev .u { font-size: 12px; color: var(--text); margin-top: 3px; word-break: break-word; }
        .cmsv6-video main { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .cmsv6-video .bar { background: var(--card); border-bottom: 1px solid var(--line); padding: 10px 16px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .cmsv6-video .bar .title { font-weight: 600; margin-right: auto; }
        .cmsv6-video .tabs button, .cmsv6-video .bar select, .cmsv6-video .bar input, .cmsv6-video .btn { padding: 7px 12px; border: 1px solid var(--line); background: #fff; border-radius: 4px; cursor: pointer; font-size: 13px; height: auto; width: auto; }
        .cmsv6-video .tabs button.on, .cmsv6-video .btn.primary { background: var(--red); color: #fff; border-color: var(--red); }
        .cmsv6-video .stage { flex: 1; padding: 12px; overflow: auto; background: #f4f5f7; }
        .cmsv6-video .empty { color: var(--muted); text-align: center; margin-top: 80px; }
        .cmsv6-video .player-frame { width: 100%; height: 100%; min-height: 480px; border: 0; background: #000; border-radius: 6px; }
        .cmsv6-video .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 10px; }
        .cmsv6-video .cell { background: #000; border-radius: 6px; overflow: hidden; position: relative; }
        .cmsv6-video .cell video { width: 100%; aspect-ratio: 16/9; display: block; background: #000; }
        .cmsv6-video .cell .lbl { position: absolute; top: 6px; left: 8px; color: #fff; font-size: 12px; background: rgba(0,0,0,.5); padding: 2px 6px; border-radius: 3px; }
        .cmsv6-video table { width: 100%; border-collapse: collapse; background: var(--card); font-size: 13px; }
        .cmsv6-video th, .cmsv6-video td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; }
        .cmsv6-video th { background: #fafafa; }
        .cmsv6-video .err { background: #fdecec; color: var(--red-dark); padding: 10px 14px; border-radius: 4px; margin: 12px; }
        @media (max-width: 760px) {
            .cmsv6-video .wrap { flex-direction: column; height: auto; }
            .cmsv6-video aside { width: 100%; max-height: 40vh; }
            .cmsv6-video .grid { grid-template-columns: 1fr; }
        }
    </style>
@stop

@section('content')
<div class="cmsv6-video">
<div class="wrap">
    <aside>
        <input id="q" type="search" placeholder="Search phone, model, IMEI, SIM, user...">
        <div class="list" id="list">
            @if($error)
                <div class="err">{{ $error }}</div>
            @endif
            @forelse($devices as $d)
                <div class="dev" data-id="{{ $d['id'] }}" data-search="{{ strtolower($d['name'].' '.$d['plate'].' '.$d['imei'].' '.$d['model'].' '.$d['sim'].' '.collect($d['users'])->map(function ($u) { return $u['name'].' '.$u['phone']; })->implode(' ')) }}">
                    <div class="n">{{ $d['name'] }}</div>
                    @if($d['model'] || $d['plate_number'])
                        <div class="s">{{ $d['model'] }}@if($d['model'] && $d['plate_number']) &middot; @endif{{ $d['plate_number'] }}</div>
                    @endif
                    @foreach(collect($d['users'])->pluck('phone')->filter()->unique() as $phone)
                        <div class="u">{{ $phone }}</div>
                    @endforeach
                </div>
            @empty
                @unless($error)
                    <div class="empty" style="margin-top:30px">No vehicles with cameras.</div>
                @endunless
            @endforelse
        </div>
    </aside>

    <main>
        <div class="bar">
            <span class="title" id="title">Select a vehicle</span>
            <span class="tabs">
                <button id="tabLive" class="on" type="button">Live</button>
                <button id="tabRec" type="button">Recordings</button>
            </span>
            <select id="stream" title="Quality">
                <option value="1">Sub stream (smooth)</option>
                <option value="0">Main stream (HD)</option>
            </select>
            <span id="recCtl" style="display:none">
                <input type="date" id="date" value="{{ date('Y-m-d') }}">
                <select id="loc">
                    <option value="1">On device</option>
                    <option value="2">On server</option>
                </select>
                <button class="btn primary" id="search" type="button">Search</button>
            </span>
        </div>
        <div class="stage" id="stage"><div class="empty">Choose a vehicle on the left to start video.</div></div>
    </main>
</div>
</div>
@stop

@section('javascript')
<script src="https://cdnjs.cloudflare.com/ajax/libs/flv.js/1.6.2/flv.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/hls.js/1.5.13/hls.min.js"></script>
<script>
(function () {
    var MODE = @json($mode);
    var devices = @json($devices->keyBy('id'));
    var base = @json(url('cmsv6/videos'));
    var current = null, tab = 'live', players = [];

    var $ = function (id) { return document.getElementById(id); };
    var stage = $('stage');

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    function stopPlayers() {
        players.forEach(function (p) { try { p.destroy(); } catch (e) {} });
        players = [];
    }

    function getJSON(url) {
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); });
    }

    function select(id) {
        current = devices[id];
        if (!current) return;
        document.querySelectorAll('.dev').forEach(function (el) { el.classList.toggle('active', el.dataset.id == id); });
        $('title').textContent = current.name + (current.plate ? ' (' + current.plate + ')' : '');
        tab === 'live' ? loadLive() : showRecordingsHelp();
    }

    function loadLive() {
        if (!current) return;
        stopPlayers();
        stage.innerHTML = '<div class="empty">Connecting&hellip;</div>';

        getJSON(base + '/' + current.id + '/live?stream=' + $('stream').value).then(function (res) {
            if (!res.status) { stage.innerHTML = '<div class="err">' + esc(res.message) + '</div>'; return; }

            if (MODE === 'iframe') {
                stage.innerHTML = '<iframe class="player-frame" allow="autoplay; fullscreen" allowfullscreen src="' + esc(res.urls.player) + '"></iframe>';
                return;
            }

            stage.innerHTML = '<div class="grid" id="grid"></div>';
            res.channels.forEach(function (ch) {
                var cell = document.createElement('div');
                cell.className = 'cell';
                cell.innerHTML = '<span class="lbl">' + esc(ch.name) + '</span><video muted autoplay playsinline controls></video>';
                $('grid').appendChild(cell);
                var video = cell.querySelector('video');

                if (MODE === 'flv' && window.flvjs && flvjs.isSupported()) {
                    var p = flvjs.createPlayer({ type: 'flv', isLive: true, url: ch.flv }, { enableStashBuffer: false });
                    p.attachMediaElement(video); p.load(); p.play();
                    players.push(p);
                } else if (MODE === 'hls') {
                    if (window.Hls && Hls.isSupported()) {
                        var h = new Hls({ liveDurationInfinity: true }); h.loadSource(ch.hls); h.attachMedia(video);
                        players.push(h);
                    } else {
                        video.src = ch.hls; // Safari
                    }
                }
            });
        }).catch(function () {
            stage.innerHTML = '<div class="err">Could not load video. Please try again.</div>';
        });
    }

    function showRecordingsHelp() {
        stopPlayers();
        stage.innerHTML = current
            ? '<div class="empty">Pick a date and press Search.</div>'
            : '<div class="empty">Choose a vehicle first.</div>';
    }

    function loadRecordings() {
        if (!current) return;
        stage.innerHTML = '<div class="empty">Searching&hellip;</div>';
        var url = base + '/' + current.id + '/recordings?date=' + $('date').value + '&location=' + $('loc').value;

        getJSON(url).then(function (res) {
            if (!res.status) { stage.innerHTML = '<div class="err">' + esc(res.message) + '</div>'; return; }
            if (!res.files.length) { stage.innerHTML = '<div class="empty">No recordings for this day.</div>'; return; }

            var rows = res.files.map(function (f) {
                var start = f.beg != null ? secToTime(f.beg) : '';
                var end = f.end != null ? secToTime(f.end) : '';
                var link = f.PlaybackUrl || f.PlaybackUrlWs || f.DownUrl || '';
                return '<tr><td>CH' + (Number(f.chn) + 1) + '</td><td>' + esc(start) + ' - ' + esc(end) + '</td><td>' +
                    esc(f.len ? (f.len / 1048576).toFixed(1) + ' MB' : '') + '</td><td>' +
                    (link ? '<a class="btn primary" target="_blank" rel="noopener" href="' + esc(link) + '">Play</a>' : '-') + '</td></tr>';
            }).join('');

            stage.innerHTML = '<table><thead><tr><th>Camera</th><th>Time</th><th>Size</th><th></th></tr></thead><tbody>' + rows + '</tbody></table>';
        }).catch(function () {
            stage.innerHTML = '<div class="err">Could not load recordings.</div>';
        });
    }

    function secToTime(s) {
        s = Number(s); var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;
        return [h, m, x].map(function (n) { return (n < 10 ? '0' : '') + n; }).join(':');
    }

    document.querySelectorAll('.dev').forEach(function (el) {
        el.addEventListener('click', function () { select(el.dataset.id); });
    });

    $('q').addEventListener('input', function () {
        var q = this.value.toLowerCase().trim();
        var qd = q.replace(/\D/g, ''); // digits only, so phone/SIM match with spaces, dashes or +88
        document.querySelectorAll('.dev').forEach(function (el) {
            var hay = el.dataset.search, digits = hay.replace(/\D/g, '');
            var hit = hay.indexOf(q) >= 0 || (qd.length >= 3 && qd === q.replace(/[\s\-+()]/g, '') && digits.indexOf(qd) >= 0);
            el.style.display = hit ? '' : 'none';
        });
    });

    $('tabLive').addEventListener('click', function () {
        tab = 'live'; this.classList.add('on'); $('tabRec').classList.remove('on');
        $('recCtl').style.display = 'none'; $('stream').style.display = ''; loadLive();
    });
    $('tabRec').addEventListener('click', function () {
        tab = 'rec'; this.classList.add('on'); $('tabLive').classList.remove('on');
        $('recCtl').style.display = ''; $('stream').style.display = 'none'; showRecordingsHelp();
    });
    $('stream').addEventListener('change', loadLive);
    $('search').addEventListener('click', loadRecordings);
    window.addEventListener('beforeunload', stopPlayers);

    var pre = @json($selected);
    if (pre && devices[pre]) select(pre);
})();
</script>
@stop
