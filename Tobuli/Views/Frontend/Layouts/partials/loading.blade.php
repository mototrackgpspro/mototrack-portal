<div id="loading">
    <div class="middle">
        <div class="inner">
            {{-- running car animation (Lottie); the old spinner stays as a fallback until it is ready --}}
            <div id="mtCarLoader" class="mt-car-loader" aria-label="Loading"></div>
            <i class="loader large" id="mtCarLoaderFallback"></i>
            <div class="mt-car-loader-text">Loading your vehicles…</div>
        </div>
    </div>
</div>
<style>
    #loading .mt-car-loader{ width:min(320px, 70vw); height:auto; aspect-ratio:400 / 225; margin:0 auto; }
    #loading .mt-car-loader svg{ display:block; }
    #loading .mt-car-loader-text{ margin-top:6px; text-align:center; font-size:14px; font-weight:600; color:var(--mt-red, #e11d2e); letter-spacing:.3px; }
    #loading.mt-car-ready #mtCarLoaderFallback{ display:none; }
</style>
@php $__mtLogo = Appearance::assetFileExists('logo') ? Appearance::getAssetFileUrl('logo') : (Appearance::assetFileExists('favicon') ? Appearance::getAssetFileUrl('favicon') : ''); @endphp
<script src="https://cdnjs.cloudflare.com/ajax/libs/lottie-web/5.12.2/lottie_light.min.js"></script>
<script src="{{ asset('assets/js/mt-car-loader.js') }}?v=1"></script>
<script type="text/javascript">
    (function () {
        try {
            if (!window.lottie || !window.mtCarLoader) return;
            var anim = null;
            mtCarLoader(document.getElementById('mtCarLoader'), '{{ asset('assets/js/running-car.json') }}', @json($__mtLogo), function (a) {
                anim = a;
                document.getElementById('loading').classList.add('mt-car-ready');
            });
            // stop the animation once the loader is hidden (saves CPU)
            var el = document.getElementById('loading');
            var watch = setInterval(function () {
                if (getComputedStyle(el).display === 'none') { if (anim) anim.destroy(); clearInterval(watch); }
            }, 1000);
        } catch (e) {}
    })();

    setTimeout(function(){
        $('#loading').hide();
    }, 60000);
</script>
