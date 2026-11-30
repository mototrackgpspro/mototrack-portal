{{-- Header bell: alert notifications already sent to the logged-in user (his own devices only).
     Used by Frontend/Layouts/partials/header.blade.php and Admin/Layouts/default.blade.php --}}
<li class="nav-bell" id="navBell"
    data-list-url="{{ route('notification_bell.index') }}"
    data-count-url="{{ route('notification_bell.count') }}"
    data-read-url="{{ route('notification_bell.read') }}"
    data-map-url="{{ route('objects.index') }}">
    <a href="javascript:void(0)" class="nav-bell-toggle" title="Notifications">
        <span class="icon nav-bell-icon">
            <svg viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true" focusable="false">
                <path fill="currentColor" d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22zm7-6V11a7 7 0 0 0-5.5-6.84V3.5a1.5 1.5 0 0 0-3 0v.66A7 7 0 0 0 5 11v5l-2 2v1h18v-1l-2-2z"/>
            </svg>
            <span class="nav-bell-badge" style="display:none">0</span>
        </span>
        <span class="text nav-bell-text">Notifications</span>
    </a>
    <div class="nav-bell-panel" role="dialog" aria-label="Notifications">
        <div class="nav-bell-head">
            <strong>Notifications</strong>
            <a href="javascript:void(0)" class="nav-bell-markall">Mark all as read</a>
        </div>
        @if (!empty($toastToggle))
            {{-- Admin pages only: show / hide the on-screen alert pop-ups (saved in this browser) --}}
            <label class="nav-bell-toast" title="Show the pop-up box when a device alert comes in">
                <input type="checkbox" id="mtToastToggle" checked>
                <span>Pop-up alerts</span>
                <span class="nav-bell-toast-state">On</span>
            </label>
        @endif
        <div class="nav-bell-list"><div class="nav-bell-empty">Loading…</div></div>
    </div>
</li>

<style>
    /* ---- bell position: right side, just before the account menu ---- */
    .top-nav .main-nav > li.nav-bell{ position:relative; margin-left:auto; }
    /* admin: account li is the last item, bell is rendered first -> reorder with flex order */
    .admin-layout .top-nav .main-nav.has-bell > li.nav-bell{ order:1; }
    .admin-layout .top-nav .main-nav.has-bell > li:last-child{ order:2; margin-left:0; }
    /* frontend: "My account" follows the bell and no longer needs to push itself right */
    #header .top-nav .main-nav > li.nav-bell ~ li{ margin-left:0; }
    /* open state: same dark highlight as other menu items (template adds a light grey one) */
    .top-nav .main-nav > li.nav-bell.open > a,
    .top-nav .main-nav > li.nav-bell.open > a:hover,
    .top-nav .main-nav > li.nav-bell.open > a:focus{ background:#0a2a5a !important; color:#fff !important; }

    .top-nav .main-nav > li.nav-bell > a{ padding-left:16px; padding-right:16px; }
    .nav-bell .nav-bell-icon{ position:relative; display:inline-flex; align-items:center; font-size:20px; line-height:1; }
    .nav-bell .nav-bell-text{ display:none !important; }
    .nav-bell .nav-bell-badge{
        position:absolute; top:-7px; right:-10px;
        min-width:18px; height:18px; padding:0 5px; box-sizing:border-box;
        border-radius:9px; background:#e5484d; color:#fff;
        font-size:11px; font-weight:700; line-height:18px; text-align:center;
        box-shadow:0 0 0 2px #fff;
    }

    /* ---- new notifications: red, ringing bell ---- */
    .nav-bell.has-new .nav-bell-icon svg{
        color:#ff4d4f;
        transform-origin:50% 8%;
        animation:navBellRing 2.4s ease-in-out infinite;
        filter:drop-shadow(0 0 4px rgba(255,77,79,.65));
    }
    .nav-bell.has-new .nav-bell-badge{ animation:navBellPulse 2.4s ease-out infinite; }
    @keyframes navBellRing{
        0%, 55%, 100%{ transform:rotate(0); }
        5%{ transform:rotate(16deg); }  10%{ transform:rotate(-14deg); }
        15%{ transform:rotate(11deg); } 20%{ transform:rotate(-8deg); }
        25%{ transform:rotate(5deg); }  30%{ transform:rotate(-3deg); }
        35%{ transform:rotate(0); }
    }
    @keyframes navBellPulse{
        0%  { box-shadow:0 0 0 2px #fff, 0 0 0 2px rgba(255,77,79,.7); }
        70% { box-shadow:0 0 0 2px #fff, 0 0 0 10px rgba(255,77,79,0); }
        100%{ box-shadow:0 0 0 2px #fff, 0 0 0 2px rgba(255,77,79,0); }
    }
    @media (prefers-reduced-motion: reduce){
        .nav-bell.has-new .nav-bell-icon svg,
        .nav-bell.has-new .nav-bell-badge{ animation:none; }
    }

    /* ---- dropdown panel ---- */
    .nav-bell .nav-bell-panel{
        display:none;
        position:absolute; top:100%; right:0; z-index:1300;
        width:370px; max-width:calc(100vw - 20px);
        background:#fff; color:#23324a;
        border-radius:0 0 8px 8px; box-shadow:0 10px 24px rgba(0,0,0,.18);
        font-size:13px; font-weight:400; line-height:1.4; text-align:left;
    }
    .nav-bell.open .nav-bell-panel{ display:block; }
    .nav-bell .nav-bell-head{
        display:flex; align-items:center; justify-content:space-between;
        padding:12px 16px; border-bottom:1px solid #e3e7ee; font-size:14px;
    }
    .nav-bell .nav-bell-head a{ color:#2f7bd1; font-size:12px; text-decoration:none; }
    .nav-bell .nav-bell-head a:hover{ text-decoration:underline; }
    .nav-bell .nav-bell-toast{ display:flex; align-items:center; gap:8px; margin:0; padding:8px 14px; border-bottom:1px solid #eee; font-size:12px; font-weight:600; color:#333; cursor:pointer; }
    .nav-bell .nav-bell-toast input{ margin:0; }
    .nav-bell .nav-bell-toast .nav-bell-toast-state{ margin-left:auto; font-weight:700; color:#2f9e44; }
    .nav-bell .nav-bell-toast.is-off .nav-bell-toast-state{ color:#e5484d; }
    .nav-bell .nav-bell-list{ max-height:420px; overflow-y:auto; }
    .nav-bell .nav-bell-item{
        display:flex; gap:10px; padding:10px 16px; border-bottom:1px solid #f0f2f6;
    }
    .nav-bell .nav-bell-item.unread{ background:#eef5fd; }
    .nav-bell .nav-bell-dot{ flex:0 0 8px; height:8px; margin-top:6px; border-radius:50%; background:#2f7bd1; }
    .nav-bell .nav-bell-item:not(.unread) .nav-bell-dot{ background:#c9d2de; }
    .nav-bell .nav-bell-body{ flex:1; min-width:0; }
    .nav-bell .nav-bell-msg{ font-weight:600; color:#23324a; word-wrap:break-word; }
    .nav-bell .nav-bell-meta{ color:#7c8aa0; font-size:12px; margin-top:2px; }
    .nav-bell .nav-bell-empty{ padding:28px 16px; text-align:center; color:#7c8aa0; }
    .nav-bell .nav-bell-item.has-location{ cursor:pointer; }
    .nav-bell .nav-bell-item.has-location:hover{ background:#e3eefb; }
    .nav-bell .nav-bell-item.has-location .nav-bell-meta:after{ content:" · Show on map"; color:#2f7bd1; }

    @media (max-width: 767px){
        .top-nav .main-nav > li.nav-bell{ margin-left:0 !important; }
        .nav-bell .nav-bell-text{ display:inline !important; }
        .nav-bell .nav-bell-panel{ position:static; width:auto; max-width:none; border-radius:0; box-shadow:none; }
    }
</style>

<script>
(function () {
    function init() {
        var root = document.getElementById('navBell');
        if (!root || root.getAttribute('data-ready')) return;
        root.setAttribute('data-ready', '1');

        var ul = root.parentNode;
        if (ul && ul.classList) ul.classList.add('has-bell');

        var toggle = root.querySelector('.nav-bell-toggle'),
            badge  = root.querySelector('.nav-bell-badge'),
            list   = root.querySelector('.nav-bell-list'),
            markAll = root.querySelector('.nav-bell-markall');

        function esc(s) {
            var d = document.createElement('div');
            d.innerHTML = s == null ? '' : String(s);     // decode entities coming from the transformer
            var t = d.textContent || '';
            d.textContent = t;                            // re-encode safely
            return d.innerHTML;
        }

        function request(url, method) {
            var headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
            if (method === 'POST') {
                var meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) headers['X-CSRF-TOKEN'] = meta.getAttribute('content');
            }
            return fetch(url, { method: method || 'GET', credentials: 'same-origin', headers: headers })
                .then(function (r) { return r.ok ? r.json() : null; });
        }

        function setBadge(n) {
            n = parseInt(n, 10) || 0;
            badge.textContent = n > 99 ? '99+' : n;
            badge.style.display = n > 0 ? '' : 'none';
            root.classList.toggle('has-new', n > 0);   // red, ringing bell while there are unread notifications
        }

        function render(items) {
            if (!items || !items.length) {
                list.innerHTML = '<div class="nav-bell-empty">No notifications yet</div>';
                return;
            }
            list.innerHTML = items.map(function (it) {
                var meta = [];
                if (it.device) meta.push(esc(it.device));
                if (it.geofence) meta.push(esc(it.geofence));
                if (it.speed !== null && it.speed !== undefined && it.speed !== '') meta.push(esc(it.speed));
                if (it.time) meta.push(esc(it.time));
                var dot = it.color ? ' style="background:' + esc(it.color) + '"' : '';
                var hasLoc = validLocation(it.lat, it.lng);
                var locAttr = hasLoc
                    ? ' data-lat="' + esc(it.lat) + '" data-lng="' + esc(it.lng) + '"' +
                      ' data-title="' + htmlEsc(textOf(it.message)) + '" data-meta="' + htmlEsc(textOf(meta.join(' · '))) + '"'
                    : '';
                return '<div class="nav-bell-item' + (it.unread ? ' unread' : '') + (hasLoc ? ' has-location' : '') + '"' + locAttr + '>' +
                       '<span class="nav-bell-dot"' + (it.unread ? dot : '') + '></span>' +
                       '<div class="nav-bell-body"><div class="nav-bell-msg">' + esc(it.message) + '</div>' +
                       '<div class="nav-bell-meta">' + meta.join(' · ') + '</div></div></div>';
            }).join('');
        }

        function validLocation(lat, lng) {
            lat = parseFloat(lat); lng = parseFloat(lng);
            return isFinite(lat) && isFinite(lng) && !(lat === 0 && lng === 0)
                && Math.abs(lat) <= 90 && Math.abs(lng) <= 180;
        }

        // click on a notification -> show where it happened on the map
        list.addEventListener('click', function (e) {
            var item = e.target.closest ? e.target.closest('.nav-bell-item.has-location') : null;
            if (!item) return;

            var lat = item.getAttribute('data-lat'),
                lng = item.getAttribute('data-lng'),
                title = item.getAttribute('data-title') || '',
                meta = item.getAttribute('data-meta') || '';

            close();

            if (mapAvailable()) {
                showOnMap(lat, lng, title, meta);
            } else {
                var url = root.getAttribute('data-map-url');
                url += (url.indexOf('?') >= 0 ? '&' : '?') +
                    'event_lat=' + encodeURIComponent(lat) +
                    '&event_lng=' + encodeURIComponent(lng) +
                    '&event_title=' + encodeURIComponent(title) +
                    '&event_meta=' + encodeURIComponent(meta);
                window.location.href = url;
            }
        });

        function markRead() {
            request(root.getAttribute('data-read-url'), 'POST').then(function () { setBadge(0); });
        }

        function open() {
            root.classList.add('open');
            list.innerHTML = '<div class="nav-bell-empty">Loading…</div>';
            request(root.getAttribute('data-list-url')).then(function (res) {
                if (!res) { list.innerHTML = '<div class="nav-bell-empty">Could not load notifications</div>'; return; }
                render(res.items);
                if (res.unread > 0) markRead();   // opening the list marks everything as read
            }).catch(function () {
                list.innerHTML = '<div class="nav-bell-empty">Could not load notifications</div>';
            });
        }

        function close() { root.classList.remove('open'); }

        toggle.addEventListener('click', function (e) {
            e.preventDefault(); e.stopPropagation();
            root.classList.contains('open') ? close() : open();
        });
        root.querySelector('.nav-bell-panel').addEventListener('click', function (e) { e.stopPropagation(); });
        markAll.addEventListener('click', function (e) {
            e.preventDefault();
            markRead();
            Array.prototype.forEach.call(list.querySelectorAll('.nav-bell-item.unread'), function (el) {
                el.classList.remove('unread');
            });
        });
        document.addEventListener('click', close);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

        // opened from another page with ?event_lat=..&event_lng=.. -> show it once the map has loaded
        (function showFromUrl() {
            var params = new URLSearchParams(window.location.search);
            if (!params.has('event_lat') || !params.has('event_lng')) return;

            var lat = params.get('event_lat'), lng = params.get('event_lng');
            if (!validLocation(lat, lng)) return;

            var title = params.get('event_title') || '',
                meta = params.get('event_meta') || '',
                tries = 0;

            (function wait() {
                var loading = document.getElementById('loading');
                var loaded = !loading || loading.style.display === 'none' || loading.offsetParent === null;

                if (mapAvailable() && loaded) {
                    // let the first automatic "fit all objects" finish, then move to the event
                    setTimeout(function () { showOnMap(lat, lng, title, meta); }, 800);

                    if (window.history && window.history.replaceState) {
                        ['event_lat', 'event_lng', 'event_title', 'event_meta'].forEach(function (k) { params.delete(k); });
                        var qs = params.toString();
                        window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
                    }
                    return;
                }

                if (++tries < 100) setTimeout(wait, 300);
            })();
        })();

        function poll() {
            request(root.getAttribute('data-count-url'))
                .then(function (res) { if (res) setBadge(res.unread); })
                .catch(function () {});
        }
        poll();
        setInterval(poll, 60000);
    }

    // plain text -> safe for HTML text and attribute values
    function htmlEsc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function textOf(html) {
        var d = document.createElement('div');
        d.innerHTML = html || '';
        return d.textContent || '';
    }

    function mapAvailable() {
        return typeof window.app !== 'undefined' && window.app && window.app.map
            && typeof window.app.showPoint === 'function' && typeof window.L !== 'undefined';
    }

    // title / meta are plain text
    function showOnMap(lat, lng, title, meta) {
        var app = window.app, latLng = L.latLng(parseFloat(lat), parseFloat(lng));

        // keep the map on the event for 5 minutes (instead of jumping back to "fit all objects")
        window.mtFitPauseUntil = Date.now() + 5 * 60 * 1000;

        app.showPoint(latLng);
        app.map.setView(latLng, Math.max(app.map.getZoom() || 0, 16));

        if (app.showPointMarker) {
            app.showPointMarker
                .bindPopup('<strong>' + htmlEsc(title) + '</strong>' + (meta ? '<br><small>' + htmlEsc(meta) + '</small>' : ''))
                .openPopup();
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>

@include('Frontend.Layouts.partials.sms_balance')
