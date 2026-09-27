{{-- Decorative watermark at the bottom of the left sidebar (red / white theme). Purely visual. --}}
<div class="mt-rail-watermark" aria-hidden="true">
    {{-- faded map tile with a location pin --}}
    <svg class="mt-wm-art" viewBox="0 0 150 110" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <linearGradient id="mtWmTile" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#fdecee"/>
                <stop offset="1" stop-color="#ffffff"/>
            </linearGradient>
        </defs>
        <g opacity=".55">
            <path d="M6 74 L70 50 L144 72 L80 100 Z" fill="url(#mtWmTile)" stroke="#f6c9cd" stroke-width="1"/>
            <g fill="none" stroke="#f3b9bf" stroke-width="1.1" stroke-linecap="round">
                <path d="M30 65 L104 88"/>
                <path d="M52 57 C 70 66, 86 64, 120 80"/>
                <path d="M22 80 L96 56"/>
                <path d="M70 50 L80 100"/>
                <path d="M100 60 C 96 70, 104 78, 100 92"/>
            </g>
        </g>
        <ellipse cx="72" cy="70" rx="13" ry="4" fill="#e11d2e" opacity=".12"/>
        <path d="M72 14c-11 0-20 9-20 20 0 15 20 36 20 36s20-21 20-36c0-11-9-20-20-20z"
              fill="#fff" stroke="#ef6b76" stroke-width="2.4"/>
        <circle cx="72" cy="34" r="7" fill="none" stroke="#ef6b76" stroke-width="2.4"/>
    </svg>

    <div class="mt-wm-script">Better Service<span>Guaranteed</span></div>
    <svg class="mt-wm-swoosh" viewBox="0 0 132 22" xmlns="http://www.w3.org/2000/svg">
        <path d="M3 19 C 30 12, 70 5, 129 2 C 80 8, 40 14, 8 21 Z" fill="#e11d2e"/>
    </svg>

    <div class="mt-wm-brand">Mototrack VTS Solutions</div>

    {{-- soft red wave along the bottom edge --}}
    <svg class="mt-wm-wave" viewBox="0 0 260 64" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <linearGradient id="mtWmWaveA" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#fbd5d9"/>
                <stop offset="1" stop-color="#f8b4bb"/>
            </linearGradient>
            <linearGradient id="mtWmWaveB" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#e11d2e"/>
                <stop offset=".5" stop-color="#ef4b58"/>
                <stop offset="1" stop-color="#f9c3c8"/>
            </linearGradient>
        </defs>
        <path d="M0 30 C 70 44, 150 30, 260 4 L260 64 L0 64 Z" fill="url(#mtWmWaveA)" opacity=".7"/>
        <path d="M0 46 C 80 58, 170 40, 260 20 L260 64 L0 64 Z" fill="url(#mtWmWaveB)"/>
    </svg>
</div>
