{{-- Report pages: turns the vehicle / customer dropdowns into a type-to-search box.
     The original <select> stays in the form (hidden), so submitting and "change" handlers work as before. --}}
<style>
    .ss-wrap{ position:relative; flex:1; min-width:0; display:flex; align-items:stretch; }
    .ss-wrap .ss-input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; width:100%; padding:0 30px 0 10px; font-size:13.5px; background:transparent; color:inherit; height:100%; min-height:38px; }
    .ss-wrap .ss-caret{ position:absolute; right:10px; top:50%; transform:translateY(-50%); pointer-events:none; color:#94a3b8; font-size:12px; }
    /* the list lives on <body> (the input boxes clip their content) and is placed under the box */
    .ss-list{ position:fixed; z-index:30000; max-height:300px; overflow-y:auto; background:#fff;
        border:1px solid #e3e7ee; border-radius:10px; box-shadow:0 16px 34px -12px rgba(15,23,42,.35); padding:4px; display:none; }
    .ss-list.open{ display:block; }
    .ss-list .ss-opt{ padding:8px 10px; border-radius:7px; font-size:13px; cursor:pointer; color:#1f2937; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .ss-list .ss-opt:hover, .ss-list .ss-opt.hl{ background:var(--mt-red-soft2, #fff5f6); color:var(--mt-red, #e11d2e); }
    .ss-list .ss-opt.sel{ font-weight:700; }
    .ss-list .ss-opt mark{ background:#fde68a; color:inherit; padding:0; border-radius:2px; }
    .ss-list .ss-empty, .ss-list .ss-more{ padding:8px 10px; font-size:12px; color:#94a3b8; }
    select.ss-hidden{ display:none !important; }
</style>
<script>
(function () {
    var MAX = 200;   // options drawn at once (the rest appear while typing)

    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    function enhance(sel) {
        if (sel.dataset.ss) return;
        sel.dataset.ss = '1';

        var opts = Array.prototype.map.call(sel.options, function (o) {
            return { value: o.value, text: o.text.trim(), key: (o.text + ' ' + (o.getAttribute('data-search') || '')).toLowerCase() };
        });

        var wrap = document.createElement('div'); wrap.className = 'ss-wrap';
        var input = document.createElement('input');
        input.type = 'text'; input.className = 'ss-input'; input.autocomplete = 'off';
        input.placeholder = sel.name === 'customer_id' ? 'Search customer…' : 'Search vehicle or plate…';
        var caret = document.createElement('i'); caret.className = 'fa fa-search ss-caret';
        var list = document.createElement('div'); list.className = 'ss-list';
        wrap.appendChild(input); wrap.appendChild(caret); document.body.appendChild(list);
        sel.parentNode.insertBefore(wrap, sel.nextSibling);
        sel.classList.add('ss-hidden');

        var current = [], hl = -1;
        function selectedText() { var o = sel.options[sel.selectedIndex]; return o ? o.text.trim() : ''; }
        input.value = selectedText();

        function reEsc(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
        // position of p at the start of a word in s, or -1
        function wordPos(s, p) { var m = new RegExp('(^|[^a-z0-9])' + reEsc(p)).exec(s); return m ? m.index + m[1].length : -1; }

        // builds the highlighted label from the plain text (never runs a regex over HTML,
        // so a second word like "r" can't land inside an earlier <mark> tag)
        function highlight(text, term, parts) {
            var low = text.toLowerCase(), mark = new Array(text.length);
            function fill(pos, len) { for (var k = pos; k < pos + len && k < text.length; k++) mark[k] = true; }
            if (term && low.indexOf(term) !== -1) {
                var pp = wordPos(low, term); fill(pp >= 0 ? pp : low.indexOf(term), term.length);
            } else {
                parts.forEach(function (p) { var pos = wordPos(low, p); if (pos < 0) pos = low.indexOf(p); if (pos >= 0) fill(pos, p.length); });
            }
            var out = '', on = false;
            for (var k = 0; k < text.length; k++) {
                if (mark[k] && !on) { out += '<mark>'; on = true; }
                if (!mark[k] && on) { out += '</mark>'; on = false; }
                out += esc(text[k]);
            }
            return on ? out + '</mark>' : out;
        }

        function render(term) {
            var parts = (term || '').toLowerCase().trim().split(/\s+/).filter(Boolean);
            term = parts.join(' ');
            // best matches first: whole phrase at a word start (e.g. "Md R" -> "Md Rokon"),
            // then whole phrase anywhere, then every word at a word start, then plain contains
            current = opts.map(function (o, idx) {
                if (!parts.every(function (p) { return o.key.indexOf(p) !== -1; })) return null;
                var low = o.text.toLowerCase(), score = 3;
                if (wordPos(low, term) !== -1) score = 0;
                else if (low.indexOf(term) !== -1) score = 1;
                else if (parts.every(function (p) { return wordPos(o.key, p) !== -1; })) score = 2;
                return { o: o, s: score, i: idx };
            }).filter(Boolean).sort(function (a, b) { return a.s - b.s || a.i - b.i; }).map(function (r) { return r.o; });
            var html = current.slice(0, MAX).map(function (o, i) {
                var t = parts.length ? highlight(o.text, term, parts) : esc(o.text);
                return '<div class="ss-opt' + (o.value === sel.value ? ' sel' : '') + '" data-i="' + i + '">' + t + '</div>';
            }).join('');
            if (!current.length) html = '<div class="ss-empty">No match</div>';
            else if (current.length > MAX) html += '<div class="ss-more">' + (current.length - MAX) + ' more… keep typing to narrow down</div>';
            list.innerHTML = html;
            hl = -1;
        }
        function place() {
            var box = (wrap.parentNode && wrap.parentNode.getBoundingClientRect) ? wrap.parentNode.getBoundingClientRect() : wrap.getBoundingClientRect();
            list.style.left = box.left + 'px';
            list.style.width = Math.max(box.width, 240) + 'px';
            var below = window.innerHeight - box.bottom;
            if (below < 220 && box.top > below) { list.style.top = ''; list.style.bottom = (window.innerHeight - box.top + 4) + 'px'; }
            else { list.style.bottom = ''; list.style.top = (box.bottom + 4) + 'px'; }
        }
        function isOpen() { return list.classList.contains('open'); }
        function open() { if (!isOpen()) { render(input.value === selectedText() ? '' : input.value); place(); list.classList.add('open'); wrap.classList.add('open'); } }
        function close() { list.classList.remove('open'); wrap.classList.remove('open'); input.value = selectedText(); }
        window.addEventListener('resize', function () { if (isOpen()) place(); });
        window.addEventListener('scroll', function () { if (isOpen()) place(); }, true);
        function choose(i) {
            var o = current[i]; if (!o) return;
            sel.value = o.value;
            input.value = o.text;
            list.classList.remove('open'); wrap.classList.remove('open');
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            if (window.jQuery) jQuery(sel).trigger('change');
        }
        function move(d) {
            var items = list.querySelectorAll('.ss-opt'); if (!items.length) return;
            hl = (hl + d + items.length) % items.length;
            items.forEach(function (el, k) { el.classList.toggle('hl', k === hl); });
            items[hl].scrollIntoView({ block: 'nearest' });
        }

        input.addEventListener('focus', function () { input.select(); open(); });
        input.addEventListener('click', open);
        input.addEventListener('input', function () { render(input.value); place(); list.classList.add('open'); wrap.classList.add('open'); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); open(); move(1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
            else if (e.key === 'Enter') { if (isOpen()) { e.preventDefault(); choose(hl >= 0 ? hl : 0); } }
            else if (e.key === 'Escape') { close(); input.blur(); }
        });
        list.addEventListener('mousedown', function (e) {
            var el = e.target.closest('.ss-opt'); if (!el) return;
            e.preventDefault(); choose(+el.getAttribute('data-i'));
        });
        document.addEventListener('mousedown', function (e) { if (isOpen() && !wrap.contains(e.target) && !list.contains(e.target)) close(); });
        // keep in sync if a script changes the select
        sel.addEventListener('change', function () { if (!isOpen()) input.value = selectedText(); });
    }

    function init() {
        document.querySelectorAll('form select[name="device_id"], form select[name="customer_id"], form select[name="user_id"]').forEach(enhance);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>
