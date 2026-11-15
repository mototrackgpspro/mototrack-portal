<style>
    /* ===== top-nav for the objects (map) page — same design as Admin/Layouts/default ===== */
    :root{
        --navy:#123a6b;
        --navy-dark:#0d2b52;
        --navy-light:#1a4a86;
        --blue-accent:#2f7bd1;
        --blue-soft:#eaf2fc;
        --text-dark:#23324a;
        --border-grey:#e3e7ee;
        --topnav-h:64px;
        --brand-w:240px;
        --ui-font:14px;
        --ui-icon:17px;
        --topnav-bg:#0e4e9f;
        --topnav-hover:#0c3f88;
        --topnav-active:#0a2a5a;
    }

    #header.folded{
        position:relative;
        z-index:1100;
        background:var(--topnav-bg);
    }
    #header.folded:before{ display:none; }

    /* Bootstrap modals sit at z-index 1040 (backdrop) / 1050 (dialog). The header must stay above the
       map (1100) normally, but drop below the modal while one is open — otherwise it covers the
       top of the dialog and isn't dimmed by the backdrop. */
    body.modal-open #header.folded{ z-index:1030; }

    /* ============ TOP NAVBAR ============ */
    #header .top-nav{
        height:var(--topnav-h);
        min-height:var(--topnav-h);
        background:var(--topnav-bg) !important;
        background-color:var(--topnav-bg) !important;
        display:flex;
        align-items:stretch;
        padding:0;
        margin:0;
        box-shadow:0 2px 4px rgba(0,0,0,.18);
        position:relative;
        z-index:50;
        border:none;
        border-radius:0;
        font-size:13px;
        font-weight:400;
    }

    /* logo on a white panel flush with the left edge; its right edge is the white M-sketch strokes into the blue bar */
    #header .top-nav .brand-block{
      position:relative;
      width:var(--brand-w);
      margin:0;
      display:flex;
      align-items:center;
      justify-content:flex-start;
      padding:0 12px;
      flex-shrink:0;
      background:transparent;
      z-index:1;
    }
    #header .top-nav .brand-block::before{
      content:"";
      position:absolute;
      top:0; bottom:0;
      left:0; right:0; /* sketch fills the whole logo area */
      background:none; /* old M-sketch removed */
      z-index:-1;
    }

    #header .top-nav .brand-block .navbar-brand{
        background:transparent;
        border:none;
        float:none;
        height:100%;
        width:100%;
        max-width:none;
        padding:0;
        margin:0 !important;
        color:#202020;
        display:flex;
        align-items:center;
        justify-content:flex-start;
    }
    #header .top-nav .brand-block .navbar-brand:before,
    #header .top-nav .brand-block .navbar-brand:after{ display:none; }
    /* logo fills the white tab (scaled up or down, never distorted) */
    #header .top-nav .brand-block .navbar-brand img{
        display:block;
        height:calc(var(--topnav-h) * .6); /* logo sits on the sketch, left aligned */
        margin-left:4%;
        width:auto;
        max-width:100%;
        max-height:none;
        object-fit:contain;
    }

    #header .top-nav .main-nav{
        display:flex;
        flex:1;
        min-width:0;
        margin:0;
        padding:0;
        list-style:none;
        float:none!important;
        background-color:transparent !important;
        border-bottom:none !important;
    }
    #header .top-nav .main-nav:before,
    #header .top-nav .main-nav:after{ display:none !important; }
    #header .top-nav .main-nav > li{
        display:flex;
        align-items:stretch;
        color:#fff;
        font-size:var(--ui-font);
        position:relative;
        float:none;
    }
    #header .top-nav .main-nav > li > a{
        display:flex;
        flex-direction:row;
        align-items:center;
        justify-content:center;
        gap:9px;
        height:100%;
        padding:0 20px;
        color:#fff;
        font-size:var(--ui-font);
        font-weight:400;
        line-height:1.2;
        white-space:nowrap;
        background:transparent;
        text-decoration:none;
        transition:background .15s ease;
    }
    #header .top-nav .main-nav > li > a:hover,
    #header .top-nav .main-nav > li > a:focus{ color:#fff; background:var(--topnav-hover); }
    #header .top-nav .main-nav > li.active > a,
    #header .top-nav .main-nav > li.open > a{
        background:var(--topnav-active);
        color:#fff;
        box-shadow:none;
    }
    #header .top-nav .main-nav li .icon{ font-size:var(--ui-icon); line-height:1; color:#fff; }
    #header .top-nav .main-nav > li > a .icon+.text{ display:inline; }
    #header .top-nav .main-nav li .text{ display:inline; vertical-align:middle; }
    #header .top-nav .main-nav li .caret{ border-top-color:currentColor; margin-left:2px; }
    #header .top-nav .main-nav > li.language-selection .icon img{
        width:24px; height:auto; padding:0; border:none; border-radius:2px; background:transparent;
    }
    #header .top-nav .main-nav > li > a > .badge{ margin-left:-4px; }

    /* "My account" + language sit on the far right, account in bold with a ▼ */
    #header .top-nav .main-nav > li:nth-last-child(2){ margin-left:auto; }
    #header .top-nav .main-nav > li:nth-last-child(2) > a{ font-weight:700; padding-right:40px; }
    #header .top-nav .main-nav > li:nth-last-child(2)::after{
        content:"";
        position:absolute;
        right:18px;
        top:50%;
        margin-top:-3px;
        border-left:7px solid transparent;
        border-right:7px solid transparent;
        border-top:8px solid #fff;
        pointer-events:none;
    }

    #header .top-nav .main-nav > li > ul.dropdown-menu{
        top:100%;
        margin-top:0;
        border:none;
        border-radius:0 0 4px 4px;
        box-shadow:0 6px 16px rgba(0,0,0,.12);
        padding:6px 0;
        min-width:220px;
    }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a{
        padding:9px 16px;
        font-size:12.5px;
        color:var(--text-dark);
    }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover{ background:var(--blue-soft); color:var(--navy); }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a .icon{ margin-right:8px; color:var(--blue-accent); font-size:13px; }

    /* mobile nav toggle (hidden on desktop) */
    #header .top-nav .navbar-toggle{
        display:none;
        background:transparent;
        border:none;
        border-radius:0;
        cursor:pointer;
        margin-left:auto;
        padding:0 16px;
        outline:none;
    }
    #header .top-nav .navbar-toggle .icon-bar{
        display:block;
        width:20px;
        height:2px;
        background:#fff;
        border-radius:1px;
        margin:4px 0;
    }
    #header .top-nav .navbar-toggle .sr-only{ display:none; }
    #header .main-navbar .navbar-toggle:focus,
    #header .main-navbar .navbar-toggle:hover,
    .navbar-main .navbar-toggle:focus,
    .navbar-main .navbar-toggle:hover{ background-color:transparent !important; }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 1500px){
        :root{ --brand-w:220px; }
        #header .top-nav .brand-block{ padding:0 12px; }
        #header .top-nav .main-nav > li > a{ padding:0 14px; }
        #header .top-nav .main-nav > li:nth-last-child(2) > a{ padding-right:36px; }
    }
    @media (max-width: 1199px){
        :root{ --topnav-h:58px; --brand-w:190px; --ui-font:13px; --ui-icon:16px; }
        #header .top-nav .brand-block{ margin:0 8px 0 0; padding:0 12px; }
        #header .top-nav .main-nav > li > a{ padding:0 10px; gap:6px; }
        #header .top-nav .main-nav > li:nth-last-child(2) > a{ padding-right:30px; }
        #header .top-nav .main-nav > li:nth-last-child(2)::after{ right:12px; }
    }
    @media (max-width: 991px){
        :root{ --brand-w:160px; --ui-font:12.5px; --ui-icon:15px; }
        #header .top-nav .brand-block{ padding:0 12px; }
        #header .top-nav .main-nav > li > a{ padding:0 8px; }
    }
    @media (max-width: 767px){
        :root{ --topnav-h:56px; }
        #header .top-nav .navbar-toggle{ display:block !important; margin-left:auto !important; padding:0 16px !important; }
        #header .top-nav{
            flex-wrap:nowrap !important;
            position:relative !important;
        }
        #header .top-nav .brand-block{ width:auto !important; flex:1 !important; margin:0 !important; padding:0 12px !important; justify-content:flex-start !important; }
        #header .top-nav .brand-block::before{ transform:none !important; border-radius:0 !important; bottom:0 !important; left:0 !important; right:auto !important; width:230px !important; box-shadow:none !important; filter:none !important; }
        #header .top-nav .brand-block::after{ display:none !important; }
        #header .top-nav .brand-block .navbar-brand{ justify-content:flex-start !important; }
        #header .top-nav .brand-block .navbar-brand img{ height:calc(var(--topnav-h) * .6) !important; max-width:190px !important; margin-left:10px !important; }
        #header .top-nav .main-nav{
            display:none !important;
            position:absolute !important;
            top:56px !important;
            left:0 !important;
            right:0 !important;
            width:100% !important;
            flex-direction:column !important;
            align-items:stretch !important;
            float:none !important;
            background:var(--navy-dark) !important;
            border-top:1px solid rgba(255,255,255,.08) !important;
            max-height:calc(100vh - 56px) !important;
            overflow-y:auto !important;
            margin:0 !important;
            padding:0 !important;
            list-style:none !important;
            z-index:1200 !important;
        }
        #header .top-nav.open .main-nav{ display:flex !important; }
        #header .top-nav .main-nav > li{
            width:100% !important;
            border-bottom:1px solid rgba(255,255,255,.06) !important;
            float:none !important;
            display:block !important;
            margin-left:0 !important;
        }
        #header .top-nav .main-nav > li::after{ display:none !important; }
        #header .top-nav .main-nav > li > a{
            flex-direction:row !important;
            justify-content:flex-start !important;
            padding:13px 16px !important;
            gap:10px !important;
            width:100% !important;
            height:auto !important;
            color:#c4d3ea !important;
            font-size:14px !important;
            font-weight:400 !important;
            background:transparent !important;
            text-decoration:none !important;
        }
        #header .top-nav .main-nav > li > a:hover,
        #header .top-nav .main-nav > li > a:focus{ color:#fff !important; background:var(--topnav-active) !important; }
        #header .top-nav .main-nav li .icon{ font-size:15px !important; }
        #header .top-nav .main-nav li .text{ display:inline !important; }
        #header .top-nav .main-nav > li > ul.dropdown-menu{
            position:static !important;
            float:none !important;
            box-shadow:none !important;
            border:none !important;
            border-radius:0 !important;
            background:rgba(255,255,255,.06) !important;
            min-width:0 !important;
            display:none !important;
            padding:0 !important;
            margin:0 !important;
        }
        #header .top-nav .main-nav > li.open > ul.dropdown-menu,
        #header .top-nav .main-nav > li > ul.dropdown-menu.show{ display:block !important; }
        #header .top-nav .main-nav > li > ul.dropdown-menu > li > a{
            color:#e4ecf8 !important;
            padding:10px 28px !important;
            font-size:12.5px !important;
        }
        #header .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover{ background:rgba(255,255,255,.12) !important; color:#fff !important; }
    }

    /* ===== top menu = same as the admin pages: account menu is the LAST item, menus open on hover ===== */
    #header .top-nav .main-nav > li:nth-last-child(2){ margin-left:0; }
    #header .top-nav .main-nav > li:nth-last-child(2) > a{ font-weight:400; padding-right:20px; }
    #header .top-nav .main-nav > li:nth-last-child(2)::after{ display:none; }
    #header .top-nav .main-nav .icon.content{ flex:0 0 auto !important; padding:0 !important; min-width:0; margin:0 !important; min-height:0 !important; }
    #header .top-nav .main-nav > li > a > i[class=""],
    #header .top-nav .main-nav > li > a > i.selected{ display:none; }
    #header .top-nav .main-nav{ justify-content:flex-end; }   /* menu packed to the right, like the admin pages */
    #header .top-nav .main-nav > li:last-child{ margin-left:0; padding:0; }
    #header .top-nav .main-nav > li:last-child > a{
        display:block; line-height:var(--topnav-h); max-width:230px; padding:0 40px 0 20px;
        overflow:hidden; text-overflow:ellipsis; font-weight:700; font-size:var(--ui-font); color:#fff;
    }
    #header .top-nav .main-nav > li:last-child > a .caret{ display:none; }
    #header .top-nav .main-nav > li:last-child::after{
        content:""; position:absolute; right:20px; top:50%; margin-top:-3px;
        border-left:7px solid transparent; border-right:7px solid transparent; border-top:8px solid #fff; pointer-events:none;
    }
    #header .top-nav .main-nav > li:last-child > ul.dropdown-menu{ left:auto; right:0; }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a{ padding:9px 16px; font-size:12.5px; color:var(--text-dark, #1f2937); }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a .icon{ margin-right:8px; color:var(--blue-accent, #e11d2e); font-size:13px; }
    #header .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover{ background:var(--blue-soft, #fdecee); color:var(--navy, #b8141f); }
    @media (min-width: 768px){
        #header .top-nav .main-nav > li:hover > ul.dropdown-menu{ display:block; }
    }
    /* menu items, then the bell, then the account */
    #header .top-nav .main-nav.has-bell > li.nav-bell{ order:1 !important; margin-left:0 !important; }
    #header .top-nav .main-nav.has-bell > li:last-child{ order:2 !important; }
    @media (max-width: 1500px){ #header .top-nav .main-nav > li:last-child > a{ max-width:200px; padding-right:36px; } }
    @media (max-width: 1199px){ #header .top-nav .main-nav > li:last-child > a{ max-width:160px; padding-right:32px; } #header .top-nav .main-nav > li:last-child::after{ right:14px; } }
    @media (max-width: 991px){ #header .top-nav .main-nav > li:last-child > a{ max-width:130px; } }
</style>

<script>
(function(){
    document.addEventListener('click', function(e){
        var li = e.target.closest('#header .top-nav .main-nav > li.dropdown');
        if(!li) return;
        if(window.innerWidth > 767) return;
        var a = li.querySelector(':scope > a.dropdown-toggle');
        if(!a || !e.target.closest(a) && !e.target.closest(li.querySelector(':scope > ul.dropdown-menu'))) return;
        if(e.target.closest(li.querySelector(':scope > ul.dropdown-menu'))) return;
        e.preventDefault(); e.stopPropagation();
        var isOpen = li.classList.contains('open');
        document.querySelectorAll('#header .top-nav .main-nav > li.dropdown.open').forEach(function(o){ o.classList.remove('open'); });
        if(!isOpen) li.classList.add('open');
    }, true);
})();
</script>

<div id="header" class="folded">
    <nav class="navbar main-navbar top-nav">
        <div class="brand-block" style="margin-top: -1px">
            @if ( Appearance::assetFileExists('logo') )
                <a class="navbar-brand" href="/" title="{{ Appearance::getSetting('server_name') }}"><img src="{{ Appearance::getAssetFileUrl('logo') }}"></a>
            @endif
        </div>
<script>
/* Trim transparent / white padding around the uploaded logo so it can fill the header tab.
   Safe: on any error (e.g. image from another domain) the original logo is left untouched. */
(function () {
    var img = document.querySelector('.brand-block img');
    if (!img) return;
    function trimLogo() {
        try {
            if (img.getAttribute('data-trimmed')) return;
            var w = img.naturalWidth, h = img.naturalHeight;
            if (!w || !h) return;
            var c = document.createElement('canvas'); c.width = w; c.height = h;
            var ctx = c.getContext('2d'); ctx.drawImage(img, 0, 0);
            var d = ctx.getImageData(0, 0, w, h).data, top = h, left = w, right = -1, bottom = -1;
            for (var y = 0; y < h; y++) {
                for (var x = 0; x < w; x++) {
                    var i = (y * w + x) * 4;
                    var empty = d[i + 3] < 12 || (d[i] > 245 && d[i + 1] > 245 && d[i + 2] > 245);
                    if (!empty) {
                        if (x < left) left = x; if (x > right) right = x;
                        if (y < top) top = y; if (y > bottom) bottom = y;
                    }
                }
            }
            if (right < 0) return;
            var cw = right - left + 1, ch = bottom - top + 1;
            if (cw * ch > w * h * 0.85) return; // nothing worth trimming
            var out = document.createElement('canvas'); out.width = cw; out.height = ch;
            out.getContext('2d').drawImage(c, left, top, cw, ch, 0, 0, cw, ch);
            img.setAttribute('data-trimmed', '1');
            img.src = out.toDataURL('image/png');
        } catch (e) {}
    }
    if (img.complete) trimLogo(); else img.addEventListener('load', trimLogo);
})();
</script>

        <button type="button" class="navbar-toggle collapsed" id="navToggle" onclick="this.closest('.top-nav').classList.toggle('open'); document.querySelectorAll('#header .top-nav .main-nav > li.dropdown.open').forEach(function(o){ o.classList.remove('open'); });">
            <span class="sr-only">Toggle navigation</span>
            <span class="icon-bar"></span>
            <span class="icon-bar"></span>
            <span class="icon-bar"></span>
        </button>

        <ul class="nav navbar-nav navbar-right main-nav">
            {{-- the same top menu as the admin pages (Map, Users, Staff, Devices, Videos, Resources, Setup, Logs, account) --}}
            @if (app()->providerIsLoaded(\Staff\StaffServiceProvider::class) && \Staff\Roles::isStaff(Auth::user()))
                @include('staff::partials.nav')
            @else
                @include('Frontend.Layouts.partials.notification_bell', ['toastToggle' => true])
                {!! getNavigation() !!}
            @endif
        </ul>
    </nav>

<script>
    // "Pop-up alerts" on / off in the bell menu, same switch and same saved choice as the admin pages.
    // No window "load" here: on the map page it can come very late (or never), so set up on DOM ready
    // and hook toastr as soon as it is loaded (it is loaded after this header).
    (function () {
        var TOAST_KEY = 'mt_admin_toast_alerts';
        function toastsOn() {
            try { return localStorage.getItem(TOAST_KEY) !== '0'; } catch (e) { return true; }
        }
        function paint(box) {
            var label = box.closest('.nav-bell-toast');
            if (!label) return;
            label.classList.toggle('is-off', !box.checked);
            var state = label.querySelector('.nav-bell-toast-state');
            if (state) state.textContent = box.checked ? 'On' : 'Off';
        }

        document.addEventListener('change', function (e) {
            var box = e.target;
            if (!box || box.id !== 'mtToastToggle') return;
            try { localStorage.setItem(TOAST_KEY, box.checked ? '1' : '0'); } catch (err) {}
            paint(box);
            if (!box.checked && window.toastr) { try { toastr.clear(); } catch (err) {} }
        });

        function init() {
            var box = document.getElementById('mtToastToggle');
            if (box) { box.checked = toastsOn(); paint(box); }
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

        // the alert sound (the map's only "new Audio(...)") stays silent while pop-up alerts are off
        var NativeAudio = window.Audio;
        if (NativeAudio && !NativeAudio.mtToastWrapped) {
            window.Audio = function (src) {
                var audio = new NativeAudio(src), play = audio.play;
                audio.play = function () {
                    return toastsOn() ? play.apply(audio, arguments) : Promise.resolve();
                };
                return audio;
            };
            window.Audio.prototype = NativeAudio.prototype;
            window.Audio.mtToastWrapped = true;
        }

        // device alerts are shown with toastr.info(text, null, {backgroundColor: ...}); other messages are left alone
        var tries = 0, timer = setInterval(function () {
            if (window.toastr && toastr.info) {
                clearInterval(timer);
                if (toastr.mtToastWrapped) return;
                var info = toastr.info;
                toastr.info = function (message, title, opts) {
                    if (!toastsOn() && opts && 'backgroundColor' in opts) return;
                    return info.apply(this, arguments);
                };
                toastr.mtToastWrapped = true;
            } else if (++tries > 600) {
                clearInterval(timer);
            }
        }, 100);
    })();
</script>
</div>