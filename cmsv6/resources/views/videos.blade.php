<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Live Video - MotoTrack</title>
    <style>
        :root { --red: {{ $color }}; --red-dark: #9a1b1b; --bg: #f4f5f7; --card: #fff; --text: #222; --muted: #777; --line: #e3e3e3; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: var(--bg); color: var(--text); }
        header { background: var(--red); color: #fff; padding: 12px 20px; display: flex; align-items: center; gap: 16px; }
        header h1 { font-size: 18px; margin: 0; font-weight: 600; flex: 1; }
        header a { color: #fff; text-decoration: none; font-size: 14px; border: 1px solid rgba(255,255,255,.6); padding: 6px 12px; border-radius: 4px; }
        .wrap { display: flex; height: calc(100vh - 52px); }
        aside { width: 280px; background: var(--card); border-right: 1px solid var(--line); display: flex; flex-direction: column; }
        aside input { margin: 12px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 4px; }
        .list { overflow-y: auto; flex: 1; }
        .dev { padding: 10px 14px; border-bottom: 1px solid var(--line); cursor: pointer; }
        .dev:hover { background: #fafafa; }
        .dev.active { background: #fdecec; border-left: 4px solid var(--red); padding-left: 10px; }
        .dev .n { font-weight: 600; font-size: 14px; }
        .dev .s { font-size: 12px; color: var(--muted); margin-top: 2px; }
        main { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .bar { background: var(--card); border-bottom: 1px solid var(--line); padding: 10px 16px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .bar .title { font-weight: 600; margin-right: auto; }
        .tabs button, .bar select, .bar input, .btn { padding: 7px 12px; border: 1px solid var(--line); background: #fff; border-radius: 4px; cursor: pointer; font-size: 13px; }
        .tabs button.on, .btn.primary { background: var(--red); color: #fff; border-color: var(--red); }
        .stage { flex: 1; padding: 12px; overflow: auto; }
        .empty { color: var(--muted); text-align: center; margin-top: 80px; }
        .player-frame { width: 100%; height: 100%; min-height: 480px; border: 0; background: #000; border-radius: 6px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 10px; }
        .cell { background: #000; border-radius: 6px; overflow: hidden; position: relative; }
        .cell video { width: 100%; aspect-ratio: 16/9; display: block; background: #000; }
        .cell .lbl { position: absolute; top: 6px; left: 8px; color: #fff; font-size: 12px; background: rgba(0,0,0,.5); padding: 2px 6px; border-radius: 3px; }
        table { width: 100%; border-collapse: collapse; background: var(--card); font-size: 13px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid var(--line); text-align: left; }
        th { background: #fafafa; }
        .err { background: #fdecec; color: var(--red-dark); padding: 10px 14px; border-radius: 4px; margin: 12px; }
        @media (max-width: 760px) {
            .wrap { flex-direction: column; height: auto; }
            aside { width: 100%; max-height: 40vh; }
            .grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<header>
    <h1>Live Video</h1>
    <a href="{{ url('/') }}">&larr; Back to map</a>
</header>

<div class="wrap">
    <aside>
        <input id="q" type="search" placeholder="Search vehicle...">
        <div class="list" id="list">
            @if($error)
                <div class="err">{{ $error }}</div>
            @endif
            @forelse($devices as $d)
                <div class="dev" data-id="{{ $d['id'] }}" data-search="{{ strtolower($d['name'].' '.$d['plate'].' '.$d['imei']) }}">
                    <div class="n">{{ $d['name'] }}</div>
                    <div class="s">{{ $d['plate'] ?: $d['imei'] }} &middot; {{ $d['channels'] }} camera(s)</div>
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
        var q = this.value.toLowerCase();
        document.querySelectorAll('.dev').forEach(function (el) { el.style.display = el.dataset.search.indexOf(q) >= 0 ? '' : 'none'; });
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
</body>
</html>
