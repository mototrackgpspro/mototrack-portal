{{--
    MotoTrack: system alert pop-up for admins, on every admin page and the map.
    Every 60 s it asks admin/server-status/alerts for IMPORTANT problems only (a stopped / failed service, worker,
    position flow, payment gateway, disk / memory, or a key scheduled job that failed). A new problem opens a
    pop-up with a sound. "Got it" hides that problem for 30 minutes; if it is still there then, it pops up again.
    A problem that goes away and comes back pops up at once. While any problem is open, a red button stays at the
    bottom right. Included only for admins (see the layouts).
--}}
<style>
    #mt-sysalert-btn{position:fixed;right:18px;bottom:18px;z-index:100000;display:none;background:#dc2626;color:#fff;border:0;border-radius:22px;padding:9px 16px;font-size:13px;font-weight:600;box-shadow:0 6px 18px rgba(220,38,38,.35);cursor:pointer;animation:mtSysPulse 1.6s infinite}
    @keyframes mtSysPulse{0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.45)}50%{box-shadow:0 0 0 10px rgba(220,38,38,0)}}
    #mt-sysalert{position:fixed;inset:0;z-index:100001;display:none;align-items:center;justify-content:center;background:rgba(17,24,39,.55);padding:16px}
    #mt-sysalert .mt-sa-box{background:#fff;border-radius:10px;width:100%;max-width:560px;max-height:85vh;display:flex;flex-direction:column;box-shadow:0 20px 50px rgba(0,0,0,.3);overflow:hidden}
    #mt-sysalert .mt-sa-head{background:#dc2626;color:#fff;padding:14px 18px;font-size:16px;font-weight:600;display:flex;align-items:center;gap:10px}
    #mt-sysalert .mt-sa-list{overflow:auto;padding:6px 18px}
    #mt-sysalert .mt-sa-item{padding:10px 0;border-bottom:1px solid #f1f1f1;font-size:13px;color:#1f2937}
    #mt-sysalert .mt-sa-item:last-child{border-bottom:0}
    #mt-sysalert .mt-sa-title{font-weight:600}
    #mt-sysalert .mt-sa-new{display:inline-block;background:#fee2e2;color:#b91c1c;border-radius:8px;font-size:11px;padding:1px 7px;margin-left:6px}
    #mt-sysalert .mt-sa-detail{color:#374151;margin-top:2px;word-break:break-word}
    #mt-sysalert .mt-sa-hint{color:#b91c1c;font-size:12px;margin-top:3px;word-break:break-word;white-space:pre-wrap}
    #mt-sysalert .mt-sa-foot{padding:12px 18px;border-top:1px solid #eee;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
    #mt-sysalert .mt-sa-muted{color:#6b7280;font-size:12px}
    #mt-sysalert .mt-sa-actions{display:flex;gap:8px}
    #mt-sysalert .mt-sa-actions a,#mt-sysalert .mt-sa-actions button{border-radius:6px;padding:7px 14px;font-size:13px;font-weight:600;border:1px solid #d1d5db;background:#fff;color:#1f2937;cursor:pointer;text-decoration:none}
    #mt-sysalert .mt-sa-actions .mt-sa-primary{background:#dc2626;border-color:#dc2626;color:#fff}
</style>

<button type="button" id="mt-sysalert-btn"><i class="fa fa-exclamation-triangle"></i> <span></span></button>

<div id="mt-sysalert" role="alertdialog" aria-modal="true" aria-labelledby="mt-sysalert-title">
    <div class="mt-sa-box">
        <div class="mt-sa-head"><i class="fa fa-exclamation-triangle"></i> <span id="mt-sysalert-title">System problem</span></div>
        <div class="mt-sa-list"></div>
        <div class="mt-sa-foot">
            <span class="mt-sa-muted"></span>
            <div class="mt-sa-actions">
                <a href="{{ route('admin.server_status.index') }}">Open Server Status</a>
                <button type="button" class="mt-sa-primary" data-mt-sa-ack>Got it</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var URL_ALERTS = @json(route('admin.server_status.alerts'));
    var SOUND = @json(asset('assets/audio/beepbeep.mp3'));
    var CHECK_EVERY = 60000;          // ask the server every minute
    var REMIND_AFTER = 30 * 60000;    // "Got it" hides a problem for 30 minutes
    var STORE = 'mt_sysalert_ack';

    var modal = document.getElementById('mt-sysalert');
    var list = modal.querySelector('.mt-sa-list');
    var when = modal.querySelector('.mt-sa-muted');
    var btn = document.getElementById('mt-sysalert-btn');
    var current = [];

    function readAcks() {
        try { return JSON.parse(localStorage.getItem(STORE) || '{}') || {}; } catch (e) { return {}; }
    }

    function saveAcks(acks) {
        try { localStorage.setItem(STORE, JSON.stringify(acks)); } catch (e) {}
    }

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null && text !== '') e.textContent = text;
        return e;
    }

    function open(newIds, checkedAt) {
        list.textContent = '';
        current.forEach(function (a) {
            var item = el('div', 'mt-sa-item');
            var title = el('div', 'mt-sa-title', a.title);
            if (newIds[a.id]) title.appendChild(el('span', 'mt-sa-new', 'new'));
            item.appendChild(title);
            if (a.detail) item.appendChild(el('div', 'mt-sa-detail', a.detail));
            if (a.hint) item.appendChild(el('div', 'mt-sa-hint', a.hint));
            list.appendChild(item);
        });
        document.getElementById('mt-sysalert-title').textContent =
            current.length === 1 ? 'System problem' : current.length + ' system problems';
        when.textContent = checkedAt ? 'Checked ' + checkedAt : '';
        modal.style.display = 'flex';
    }

    function close() {
        modal.style.display = 'none';
    }

    function beep() {
        try {
            var audio = new Audio(SOUND);
            var played = audio.play();
            if (played && played.catch) played.catch(function () {});
        } catch (e) {}
    }

    function check() {
        fetch(URL_ALERTS, {credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || !data.alerts) return;

                current = data.alerts;
                var acks = readAcks();
                var now = Date.now();
                var ids = {};
                var newIds = {};
                var due = false;

                current.forEach(function (a) {
                    ids[a.id] = true;
                    if (!acks[a.id]) newIds[a.id] = true;
                    if (!acks[a.id] || now - acks[a.id] > REMIND_AFTER) due = true;
                });

                // a problem that went away is forgotten, so if it comes back it pops up at once
                Object.keys(acks).forEach(function (id) { if (!ids[id]) delete acks[id]; });
                saveAcks(acks);

                btn.querySelector('span').textContent = current.length + (current.length === 1 ? ' system problem' : ' system problems');
                btn.style.display = current.length ? 'block' : 'none';

                if (!current.length) {
                    close();
                    return;
                }

                if (due && modal.style.display !== 'flex') {
                    open(newIds, data.checked_at);
                    beep();
                }
            })
            .catch(function () { /* try again next minute */ });
    }

    modal.querySelector('[data-mt-sa-ack]').addEventListener('click', function () {
        var acks = readAcks();
        var now = Date.now();
        current.forEach(function (a) { acks[a.id] = now; });
        saveAcks(acks);
        close();
    });

    btn.addEventListener('click', function () { open({}, null); });

    setTimeout(check, 3000);
    setInterval(check, CHECK_EVERY);
})();
</script>
