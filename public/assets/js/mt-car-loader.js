/**
 * MotoTrack running-car preloader with the company logo painted on the car door.
 *
 *   mtCarLoader(containerEl, '/assets/js/running-car.json', '/path/to/logo.png', function (anim) { ... });
 *
 * The logo is added as an image layer INSIDE the car's composition of the Lottie animation,
 * so it bounces together with the car. Its white background is made transparent and the empty
 * margins are cropped. If anything fails the plain car animation is shown.
 */
(function () {
    // free area on the car door (in the car composition's coordinates, 342 x 133)
    var DOOR = { cx: 168, cy: 97, w: 118, h: 30 };

    function cleanLogo(url, done) {
        if (!url) return done(null);
        var img = new Image();
        img.onload = function () {
            try {
                // work on a small copy: a big logo would make the clean-up slow and delay the car
                var k = Math.min(1, 400 / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
                var w = Math.max(1, Math.round(img.naturalWidth * k)), h = Math.max(1, Math.round(img.naturalHeight * k));
                var c = document.createElement('canvas'); c.width = w; c.height = h;
                var ctx = c.getContext('2d'); ctx.drawImage(img, 0, 0, w, h);
                var id = ctx.getImageData(0, 0, w, h), d = id.data;
                var top = h, left = w, right = -1, bottom = -1;
                for (var y = 0; y < h; y++) {
                    for (var x = 0; x < w; x++) {
                        var i = (y * w + x) * 4, m = Math.min(d[i], d[i + 1], d[i + 2]);
                        if (m > 235) d[i + 3] = Math.min(d[i + 3], Math.round((255 - m) * 12));
                        if (d[i + 3] > 20) {
                            if (x < left) left = x; if (x > right) right = x;
                            if (y < top) top = y; if (y > bottom) bottom = y;
                        }
                    }
                }
                if (right < 0) return done(null);
                ctx.putImageData(id, 0, 0);
                var cw = right - left + 1, ch = bottom - top + 1;
                var out = document.createElement('canvas'); out.width = cw; out.height = ch;
                out.getContext('2d').drawImage(c, left, top, cw, ch, 0, 0, cw, ch);
                done({ src: out.toDataURL('image/png'), w: cw, h: ch });
            } catch (e) { done(null); }
        };
        img.onerror = function () { done(null); };
        img.src = url;
    }

    function addLogo(data, logo) {
        if (!logo) return data;
        var comp = null;
        (data.assets || []).forEach(function (a) { if (a.id === 'comp_1') comp = a; });
        if (!comp || !comp.layers) return data;

        var scale = Math.min(DOOR.w / logo.w, DOOR.h / logo.h) * 100;
        data.assets.push({ id: 'mt_logo', w: logo.w, h: logo.h, u: '', p: logo.src, e: 1 });
        comp.layers.unshift({
            ddd: 0, ind: 999, ty: 2, nm: 'mt_logo', refId: 'mt_logo', sr: 1,
            ks: {
                o: { a: 0, k: 100 }, r: { a: 0, k: 0 },
                p: { a: 0, k: [DOOR.cx, DOOR.cy, 0] },
                a: { a: 0, k: [logo.w / 2, logo.h / 2, 0] },
                s: { a: 0, k: [scale, scale, 100] }
            },
            ao: 0, ip: 0, op: 99999, st: 0, bm: 0
        });
        return data;
    }

    window.mtCarLoader = function (container, jsonUrl, logoUrl, onReady) {
        if (!container || !window.lottie) return;

        var json = null, logo, pending = 2, started = false;
        function start() {
            if (--pending > 0 || started) return;
            started = true;
            try {
                var anim = lottie.loadAnimation({
                    container: container, renderer: 'svg', loop: true, autoplay: true,
                    animationData: json ? addLogo(json, logo) : undefined,
                    path: json ? undefined : jsonUrl
                });
                if (onReady) anim.addEventListener('DOMLoaded', function () { onReady(anim); });
                container.__mtAnim = anim;
            } catch (e) {}
        }

        fetch(jsonUrl, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) { json = d; start(); })
            .catch(function () { start(); });

        // never let the logo hold the car back: after 700 ms start without it
        var logoDone = false;
        var logoTimer = setTimeout(function () { if (!logoDone) { logoDone = true; start(); } }, 700);
        cleanLogo(logoUrl, function (l) { if (logoDone) return; logoDone = true; clearTimeout(logoTimer); logo = l; start(); });
    };
})();

/**
 * Small inline loader (tables / modals / panels): the app's own loader.add() shows a spinning icon.
 * Replace that icon with a small running car. Falls back to the old spinner if Lottie is missing.
 */
(function () {
    var me = document.currentScript && document.currentScript.src;
    var JSON_URL = me ? me.replace(/mt-car-loader\.js.*$/, 'running-car.json') : '/assets/js/running-car.json';
    var jsonPromise = null;

    function carJson() {
        if (!jsonPromise) {
            jsonPromise = fetch(JSON_URL, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .catch(function () { jsonPromise = null; return null; });
        }
        return jsonPromise;
    }

    function injectCss() {
        if (document.getElementById('mtMiniCarCss')) return;
        var st = document.createElement('style');
        st.id = 'mtMiniCarCss';
        st.textContent =
            '.loading .inner .mt-mini-car{width:min(130px,80%);aspect-ratio:400/225;margin:0 auto;}' +
            '.loading .inner .mt-mini-car svg{display:block;}' +
            '.loading.mt-has-car .inner > i.loader{display:none!important;}';
        document.head.appendChild(st);
    }

    function mount($loading) {
        if (!window.lottie || !$loading || !$loading.length) return;
        var inner = $loading.find('.inner')[0];
        if (!inner || inner.querySelector('.mt-mini-car')) return;

        injectCss();
        var box = document.createElement('div');
        box.className = 'mt-mini-car';
        inner.appendChild(box);

        carJson().then(function (data) {
            if (!data || !document.body.contains(box)) { if (box.parentNode) box.parentNode.removeChild(box); return; }
            try {
                box.__mtAnim = lottie.loadAnimation({
                    container: box, renderer: 'svg', loop: true, autoplay: true,
                    animationData: JSON.parse(JSON.stringify(data))   // lottie changes the data it gets
                });
                $loading.addClass('mt-has-car');
            } catch (e) { if (box.parentNode) box.parentNode.removeChild(box); }
        });
    }

    function patch() {
        var L = window.loader;
        if (!L || typeof L.add !== 'function' || !window.jQuery) return false;
        if (L.__mtCar) return true;

        var origAdd = L.add, origRemove = L.remove;

        L.add = function () {
            var $el = origAdd.apply(this, arguments);
            try { mount($el); } catch (e) {}
            return $el;
        };

        L.remove = function (t, e) {
            try {
                var $l = e || jQuery('.loading', jQuery(t));
                jQuery($l).find('.mt-mini-car').each(function () { if (this.__mtAnim) this.__mtAnim.destroy(); });
            } catch (x) {}
            return origRemove.apply(this, arguments);
        };

        L.__mtCar = true;
        return true;
    }

    // core.js may load after this file: keep trying for a while
    if (!patch()) {
        var tries = 0, timer = setInterval(function () {
            if (patch() || ++tries > 200) clearInterval(timer);
        }, 100);
        document.addEventListener('DOMContentLoaded', patch);
        window.addEventListener('load', patch);
    }
})();
