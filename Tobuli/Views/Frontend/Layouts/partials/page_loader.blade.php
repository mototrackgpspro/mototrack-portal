{{-- Full-page preloader (running car) for the admin-panel pages.
     Shown while a page loads and when leaving a page; hidden as soon as the page is ready. --}}
<div id="mtPageLoader" aria-hidden="true">
    <div class="mt-pl-box">
        <div id="mtPageLoaderAnim" class="mt-pl-anim"></div>
        <div class="mt-pl-text">Loading…</div>
    </div>
</div>
<style>
    #mtPageLoader{ position:fixed; inset:0; z-index:99999; display:flex; align-items:center; justify-content:center;
        background:rgba(255,255,255,.92); -webkit-backdrop-filter:blur(2px); backdrop-filter:blur(2px);
        opacity:1; visibility:visible; transition:opacity .35s ease, visibility .35s ease; }
    #mtPageLoader.mt-pl-hide{ opacity:0; visibility:hidden; pointer-events:none; }
    #mtPageLoader .mt-pl-box{ text-align:center; }
    #mtPageLoader .mt-pl-anim{ width:min(280px, 64vw); aspect-ratio:400 / 225; margin:0 auto; }
    #mtPageLoader .mt-pl-anim svg{ display:block; }
    #mtPageLoader .mt-pl-text{ margin-top:4px; font-size:14px; font-weight:600; color:var(--mt-red, #e11d2e); letter-spacing:.3px; }
</style>
@php $__mtLogo = Appearance::assetFileExists('logo') ? Appearance::getAssetFileUrl('logo') : (Appearance::assetFileExists('favicon') ? Appearance::getAssetFileUrl('favicon') : ''); @endphp
<script src="https://cdnjs.cloudflare.com/ajax/libs/lottie-web/5.12.2/lottie_light.min.js"></script>
<script src="{{ asset('assets/js/mt-car-loader.js') }}?v=1"></script>
<script>
(function () {
    var el = document.getElementById('mtPageLoader');
    if (!el) return;
    var anim = null;

    function play() {
        try {
            if (anim) { anim.play(); return; }
            if (!window.lottie || !window.mtCarLoader || play.started) return;
            play.started = true;
            mtCarLoader(document.getElementById('mtPageLoaderAnim'), '{{ asset('assets/js/running-car.json') }}', @json($__mtLogo),
                function (a) { anim = a; if (el.classList.contains('mt-pl-hide')) a.pause(); });
        } catch (e) {}
    }
    var safety = null;
    function show() { el.classList.remove('mt-pl-hide'); play(); clearTimeout(safety); safety = setTimeout(hide, 15000); }   // e.g. a link that only downloads a file
    function hide() { el.classList.add('mt-pl-hide'); setTimeout(function () { if (anim && el.classList.contains('mt-pl-hide')) anim.pause(); }, 400); }

    play();
    window.addEventListener('load', hide);
    setTimeout(hide, 12000);                       // never block the page longer than 12 s
    window.addEventListener('pageshow', function (e) { if (e.persisted) hide(); });   // back/forward cache

    // show again when navigating to another page (normal links and forms, not new tabs / downloads / js links)
    document.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        var href = a.getAttribute('href') || '';
        if (a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-modal') || a.hasAttribute('data-toggle')
            || href.charAt(0) === '#' || href.indexOf('javascript:') === 0 || href.indexOf('mailto:') === 0 || href.indexOf('tel:') === 0) return;
        if (a.host && a.host !== location.host) return;
        setTimeout(function () { if (!e.defaultPrevented) show(); }, 0);
    });
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f || f.target === '_blank' || (f.method || 'get').toLowerCase() === 'get' && f.closest('.modal')) return;
        if (f.closest('.modal')) return;                // modal forms are sent with ajax
        setTimeout(function () { if (!e.defaultPrevented) show(); }, 0);
    });
})();
</script>
