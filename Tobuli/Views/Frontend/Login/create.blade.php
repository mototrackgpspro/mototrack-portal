<!doctype html>
<html lang="{{ Language::iso() }}">
<head>
    @include('Frontend.Layouts.partials.head')
    @php
        // ---- 3D login scene configuration ------------------------------------
        $__gpsAssets = 'assets/gps-login';
        $__gpsCss    = public_path($__gpsAssets . '/css/gps-login.css');

        // Static picture shown when WebGL is unavailable:
        // the "Background" uploaded in the admin panel, or the default picture.
        $__loginHero = Appearance::assetFileExists('background')
            ? Appearance::getAssetFileUrl('background')
            : asset('images/login/login-bg.jpg');

        // three.js: a local copy (public/assets/gps-login/vendor/three/) is used when present, CDN otherwise
        $__threeLocal = file_exists(public_path($__gpsAssets . '/vendor/three/three.module.min.js'));
        $__threeBase  = $__threeLocal
            ? asset($__gpsAssets . '/vendor/three') . '/'
            : 'https://cdn.jsdelivr.net/npm/three@0.160.0/';
        $__importMap = [
            'imports' => [
                'three'         => $__threeLocal ? $__threeBase . 'three.module.min.js' : $__threeBase . 'build/three.module.min.js',
                'three/addons/' => $__threeLocal ? $__threeBase . 'addons/' : $__threeBase . 'examples/jsm/',
            ],
        ];

        // Cache busting for the scene modules: every module URL is mapped to
        // "?v=<last modified time>", so browsers always load the latest files after an update.
        $__jsDir = public_path($__gpsAssets . '/js');
        $__jsVersion = 0;
        if (is_dir($__jsDir)) {
            $__it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($__jsDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($__it as $__f) {
                if (strtolower($__f->getExtension()) !== 'js') continue;
                $__rel = str_replace('\\', '/', substr($__f->getPathname(), strlen($__jsDir) + 1));
                $__url = asset($__gpsAssets . '/js/' . $__rel);
                $__importMap['imports'][$__url] = $__url . '?v=' . $__f->getMTime();
                $__jsVersion = max($__jsVersion, $__f->getMTime());
            }
        }

        // Optional GLB models: only files that really exist are passed to the scene
        $__models = [];
        foreach (['bus', 'truck', 'car', 'train', 'bridge' => 'padma-bridge', 'monument'] as $__key => $__file) {
            $__key = is_int($__key) ? $__file : $__key;
            if (file_exists(public_path('assets/3d/' . $__file . '.glb'))) {
                $__models[$__key] = asset('assets/3d/' . $__file . '.glb');
            }
        }

        $__gpsConfig = [
            'models'   => (object) $__models,
            // Live data source for the markers. Options:
            //   ['provider' => 'mock', 'intervalMs' => 1000]
            //   ['provider' => 'polling', 'url' => url('/api/login-showcase-vehicles'), 'intervalMs' => 5000]
            //   ['provider' => 'socket', 'url' => 'https://your-socket-host', 'room' => 'showcase', 'event' => 'position']
            'tracking' => ['provider' => 'mock', 'intervalMs' => 1000],
            'vehicles' => [
                ['id' => 'BUS-102',   'type' => 'bus',   'speed' => 42, 'status' => 'moving', 'lat' => 23.4460, 'lng' => 90.2620, 'direction' => 1],
                ['id' => 'TRUCK-205', 'type' => 'truck', 'speed' => 35, 'status' => 'moving', 'lat' => 23.4455, 'lng' => 90.2580, 'direction' => 1],
                ['id' => 'CAR-301',   'type' => 'car',   'speed' => 55, 'status' => 'online', 'lat' => 23.4450, 'lng' => 90.2700, 'direction' => -1],
                ['id' => 'TRAIN-701', 'type' => 'train', 'speed' => 60, 'status' => 'moving', 'lat' => 23.4452, 'lng' => 90.2750, 'direction' => -1],
            ],
        ];
    @endphp

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset($__gpsAssets . '/css/gps-login.css') }}?v={{ file_exists($__gpsCss) ? filemtime($__gpsCss) : 1 }}">
    @unless ($__threeLocal)
        <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    @endunless

    <script type="importmap">{!! json_encode($__importMap, JSON_UNESCAPED_SLASHES) !!}</script>
    <script>window.GPS_LOGIN = {!! json_encode($__gpsConfig, JSON_UNESCAPED_SLASHES) !!};</script>
</head>
<body class="gps-login">

<div class="gps-login__layout">

    {{-- ================= LEFT: 3D Padma Bridge scene ================= --}}
    <section class="gps-scene" id="gpsScene" aria-label="Live vehicle tracking over the Padma Bridge">
        <div class="gps-scene__fallback" style="background-image:url('{{ $__loginHero }}')"></div>
        <div class="gps-scene__mount" id="gpsSceneMount"></div>
        <div class="gps-scene__loader">Loading live map…</div>
        <div class="gps-scene__caption">
            <span class="gps-scene__live-dot"></span>
            <span><b>Live tracking</b> · Padma Bridge, Bangladesh</span>
        </div>
    </section>

    {{-- ================= RIGHT: login panel ================= --}}
    <main class="gps-panel">
        <div class="gps-card">

            @if (Appearance::assetFileExists('logo'))
                @php
                    // Remove the white background of the uploaded logo ON THE SERVER (once, cached as a PNG
                    // next to the logo), so it works in every browser and also when the image comes from a
                    // different host (the browser blocks the in-page clean-up then).
                    $__logoUrl = Appearance::getAssetFileUrl('logo');
                    try {
                        $__src = Appearance::getAssetFilePath('logo');
                        $__ext = strtolower(pathinfo((string) $__src, PATHINFO_EXTENSION));
                        if ($__src && is_file($__src) && $__ext !== 'svg' && function_exists('imagecreatefromstring')) {
                            $__name = 'login-logo-clean-' . substr(md5($__src . '|' . filemtime($__src) . '|v2'), 0, 12) . '.png';
                            $__dst  = dirname($__src) . DIRECTORY_SEPARATOR . $__name;
                            if (!is_file($__dst)) {
                                $__info = @getimagesize($__src);
                                if ($__info && $__info[0] * $__info[1] <= 30000000) {
                                    $__im = @imagecreatefromstring(file_get_contents($__src));
                                    if ($__im) {
                                        $__w = imagesx($__im); $__h = imagesy($__im);
                                        if ($__w > 1400) {                               // enough for the card, keeps it light
                                            $__nh = (int) round($__h * 1400 / $__w);
                                            $__s = imagecreatetruecolor(1400, $__nh);
                                            imagealphablending($__s, false); imagesavealpha($__s, true);
                                            imagefill($__s, 0, 0, imagecolorallocatealpha($__s, 0, 0, 0, 127));
                                            imagecopyresampled($__s, $__im, 0, 0, 0, 0, 1400, $__nh, $__w, $__h);
                                            imagedestroy($__im); $__im = $__s; $__w = 1400; $__h = $__nh;
                                        } elseif (!imageistruecolor($__im)) {
                                            imagepalettetotruecolor($__im);
                                        }
                                        imagealphablending($__im, false); imagesavealpha($__im, true);
                                        $__t = $__h; $__l = $__w; $__r = -1; $__b = -1;
                                        for ($__y = 0; $__y < $__h; $__y++) {
                                            for ($__x = 0; $__x < $__w; $__x++) {
                                                $__c = imagecolorat($__im, $__x, $__y);
                                                $__a = ($__c >> 24) & 0x7F;                 // 0 opaque .. 127 transparent
                                                $__R = ($__c >> 16) & 0xFF; $__G = ($__c >> 8) & 0xFF; $__B = $__c & 0xFF;
                                                $__m = min($__R, $__G, $__B);
                                                if ($__m > 228 && $__a < 127) {           // white / near white -> see-through (soft edge)
                                                    $__op = (127 - $__a) / 127 * min(1, (255 - $__m) / 27);
                                                    $__a = 127 - (int) round($__op * 127);
                                                    imagesetpixel($__im, $__x, $__y, ($__a << 24) | ($__R << 16) | ($__G << 8) | $__B);
                                                }
                                                if ($__a < 110) {
                                                    if ($__x < $__l) $__l = $__x; if ($__x > $__r) $__r = $__x;
                                                    if ($__y < $__t) $__t = $__y; if ($__y > $__b) $__b = $__y;
                                                }
                                            }
                                        }
                                        if ($__r >= 0) {
                                            $__cw = $__r - $__l + 1; $__ch = $__b - $__t + 1;
                                            $__o = imagecreatetruecolor($__cw, $__ch);
                                            imagealphablending($__o, false); imagesavealpha($__o, true);
                                            imagecopy($__o, $__im, 0, 0, $__l, $__t, $__cw, $__ch);
                                            @imagepng($__o, $__dst, 6);
                                            imagedestroy($__o);
                                        }
                                        imagedestroy($__im);
                                    }
                                }
                            }
                            if (is_file($__dst)) {
                                $__logoUrl = asset(ltrim(str_replace('\\', '/', str_replace(public_path(), '', $__dst)), '/')) . '?v=' . filemtime($__dst);
                            }
                        }
                    } catch (\Throwable $e) {
                        \Log::warning('Login logo clean-up: ' . $e->getMessage());
                    }
                @endphp
                {{-- company logo from Setup (full card width, scales with the screen, no white plate) --}}
                <a class="gps-logo" href="{{ route('home') }}" aria-label="MotoTrack24 home">
                    <img id="gpsLogo" src="{{ $__logoUrl }}" alt="MotoTrack24 - Smart GPS Vehicle Tracking System">
                </a>
                <script>
                /* the uploaded logo has a white background and wide empty margins:
                   make the white see-through and crop the margins so the logo itself fills the card width */
                (function () {
                    var img = document.getElementById('gpsLogo');
                    if (!img) return;
                    function clean() {
                        try {
                            if (img.getAttribute('data-clean')) return;
                            var w = img.naturalWidth, h = img.naturalHeight;
                            if (!w || !h) return;
                            var c = document.createElement('canvas'); c.width = w; c.height = h;
                            var ctx = c.getContext('2d'); ctx.drawImage(img, 0, 0);
                            var id = ctx.getImageData(0, 0, w, h), d = id.data;
                            var top = h, left = w, right = -1, bottom = -1;
                            for (var y = 0; y < h; y++) {
                                for (var x = 0; x < w; x++) {
                                    var i = (y * w + x) * 4;
                                    var m = Math.min(d[i], d[i + 1], d[i + 2]);
                                    if (m > 235) d[i + 3] = Math.min(d[i + 3], Math.round((255 - m) * 12));  // white -> transparent (soft edge)
                                    if (d[i + 3] > 20) {
                                        if (x < left) left = x; if (x > right) right = x;
                                        if (y < top) top = y; if (y > bottom) bottom = y;
                                    }
                                }
                            }
                            if (right < 0) return;
                            ctx.putImageData(id, 0, 0);
                            var cw = right - left + 1, ch = bottom - top + 1;
                            var out = document.createElement('canvas'); out.width = cw; out.height = ch;
                            out.getContext('2d').drawImage(c, left, top, cw, ch, 0, 0, cw, ch);
                            img.setAttribute('data-clean', '1');
                            img.src = out.toDataURL('image/png');
                        } catch (e) {}
                    }
                    if (img.complete) clean(); else img.addEventListener('load', clean);
                })();
                </script>
            @else
            <div class="gps-brand">
                <a class="gps-brand__mark" href="{{ route('home') }}" aria-label="Home">
                    <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0C18.5 15.4 12 21 12 21z"/><circle cx="12" cy="10" r="2.4"/></svg>
                </a>
                <div>
                    <h1 class="gps-brand__name">MotoTrack<span>24</span></h1>
                    <p class="gps-brand__sub">Smart GPS Vehicle Tracking System</p>
                </div>
            </div>
            @endif

            <h2 class="gps-card__title">Sign in to your account</h2>
            <p class="gps-card__lead">Monitor your fleet in real time, anywhere.</p>

            @if (Session::has('success'))
                <div class="gps-alert gps-alert--success" role="status">{!! Session::get('success') !!}</div>
            @endif
            @if (Session::has('message'))
                <div class="gps-alert gps-alert--error" role="alert">{!! Session::get('message') !!}</div>
            @endif
            @if (isset($errors) && $errors->any() && ! $errors->has('email') && ! $errors->has('password'))
                <div class="gps-alert gps-alert--error" role="alert">
                    <ul>
                        @foreach ($errors->all() as $__error)
                            <li>{{ $__error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($emailLogin)
                {!! Form::open(['route' => 'authentication.store', 'class' => 'form', 'id' => 'gpsLoginForm', 'novalidate' => true]) !!}

                <div class="gps-field {{ isset($errors) && $errors->has('email') ? 'has-error' : '' }}">
                    <label for="sign-in-form-email">Email Address</label>
                    <div class="gps-input">
                        <svg class="gps-input__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/></svg>
                        {!! Form::text('email', null, [
                            'class' => 'form-control',
                            'placeholder' => 'you@company.com',
                            'id' => 'sign-in-form-email',
                            'autocomplete' => 'username',
                            'required' => true,
                        ]) !!}
                    </div>
                    <div class="gps-field__error" data-for="email">
                        {{ isset($errors) && $errors->has('email') ? $errors->first('email') : 'Please enter your email address.' }}
                    </div>
                </div>

                <div class="gps-field {{ isset($errors) && $errors->has('password') ? 'has-error' : '' }}">
                    <label for="sign-in-form-password">Password</label>
                    <div class="gps-input">
                        <svg class="gps-input__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4.5" y="10.5" width="15" height="10.5" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg>
                        {!! Form::password('password', [
                            'class' => 'form-control',
                            'placeholder' => '••••••••',
                            'id' => 'sign-in-form-password',
                            'autocomplete' => 'current-password',
                            'required' => true,
                        ]) !!}
                        <button type="button" class="gps-toggle-pass" id="gpsTogglePass" aria-label="Show password" aria-pressed="false">
                            <svg class="icon-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="icon-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="display:none"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.9 10.9 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.9 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                        </button>
                    </div>
                    <div class="gps-field__error" data-for="password">
                        {{ isset($errors) && $errors->has('password') ? $errors->first('password') : 'Please enter your password.' }}
                    </div>
                </div>

                @include('Frontend.Captcha.form')

                <div class="gps-row">
                    @if (config('session.remember_me'))
                        <label class="gps-check">
                            <input type="checkbox" name="remember_me" value="1" id="sign-in-form-remember" checked>
                            {!! trans('validation.attributes.remember_me') !!}
                        </label>
                    @else
                        <span></span>
                    @endif
                    <a class="gps-link" href="{!! route('password_reminder.create') !!}">Forgot Password?</a>
                </div>

                <button class="gps-btn" id="gpsLoginBtn" name="Submit" value="Login" type="submit">
                    <span class="gps-btn__spinner" aria-hidden="true"></span>
                    <span class="gps-btn__label">LOGIN</span>
                </button>

                {!! Form::close() !!}
            @endif

            @if (count($externalLoginMethods))
                <div class="gps-divider">{{ trans('front.external_login') }}</div>
                @foreach ($externalLoginMethods as $method)
                    <div class="form-group">
                        @include('front::Login.partials.azure')
                    </div>
                @endforeach
            @endif

            <div class="gps-card__foot">
                <span>
                    @if (settings('main_settings.allow_users_registration'))
                        New here? <a href="{!! route('registration.create') !!}">Create an account</a>
                    @else
                        Need help? <a href="tel:01818668800">01818668800</a>
                    @endif
                </span>
                <span>&copy; {{ date('Y') }} MotoTrack24</span>
            </div>
        </div>
    </main>
</div>

<script>
    (function () {
        // show / hide password
        var toggle = document.getElementById('gpsTogglePass'),
            pass = document.getElementById('sign-in-form-password');
        if (toggle && pass) {
            toggle.addEventListener('click', function () {
                var show = pass.type === 'password';
                pass.type = show ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
                toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                toggle.querySelector('.icon-show').style.display = show ? 'none' : '';
                toggle.querySelector('.icon-hide').style.display = show ? '' : 'none';
            });
        }

        // light client-side check + loading state (server-side Laravel validation still applies)
        var form = document.getElementById('gpsLoginForm'),
            btn = document.getElementById('gpsLoginBtn');
        if (!form || !btn) return;

        function field(input) { return input.closest('.gps-field'); }

        ['sign-in-form-email', 'sign-in-form-password'].forEach(function (id) {
            var input = document.getElementById(id);
            if (input) input.addEventListener('input', function () { field(input).classList.remove('has-error'); });
        });

        form.addEventListener('submit', function (e) {
            var ok = true;
            ['sign-in-form-email', 'sign-in-form-password'].forEach(function (id) {
                var input = document.getElementById(id);
                if (input && !input.value.trim()) {
                    field(input).classList.add('has-error');
                    ok = false;
                }
            });
            if (!ok) {
                e.preventDefault();
                return;
            }
            btn.classList.add('is-loading');
            btn.querySelector('.gps-btn__label').textContent = 'SIGNING IN…';
            // disable after the submit event so the button value is still posted
            setTimeout(function () { btn.disabled = true; }, 0);
        });

        // restore the button when the page is shown from the back/forward cache
        window.addEventListener('pageshow', function () {
            btn.classList.remove('is-loading');
            btn.disabled = false;
            btn.querySelector('.gps-btn__label').textContent = 'LOGIN';
        });
    })();
</script>

<script type="module" src="{{ asset($__gpsAssets . '/js/main.js') }}?v={{ $__jsVersion }}"></script>
</body>
</html>
