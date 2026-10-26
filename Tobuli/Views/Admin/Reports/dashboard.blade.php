@extends('admin::Layouts.default')

@section('styles')
    <style>
        /* The theme CSS re-points "FontAwesome" to the old 4.4 font files, so icons added after 4.4
           (e.g. fa-pause-circle) render blank. Use the 4.7 font (already loaded by the layout) on this page. */
        @font-face{
            font-family:'FontAwesome47';
            src:url('https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/fonts/fontawesome-webfont.woff2?v=4.7.0') format('woff2'),
                url('https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/fonts/fontawesome-webfont.woff?v=4.7.0') format('woff'),
                url('https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/fonts/fontawesome-webfont.ttf?v=4.7.0') format('truetype');
            font-weight:normal; font-style:normal;
        }
        #dashboard_overview .fa{ font-family:'FontAwesome47'; }
        #dashboard_overview .fa-pause-circle:before{ content:"\f28b"; }

        #dashboard_overview{
            --d-accent:#2563eb; --d-accent2:#06b6d4;
            --d-text:#0f172a; --d-muted:#64748b; --d-border:#e6ebf2; --d-soft:#f5f8fc;
            --d-radius:16px;
            --d-shadow:0 1px 2px rgba(15,23,42,.04),0 10px 30px -14px rgba(15,23,42,.14);
            color:var(--d-text);
            font-feature-settings:"tnum" 1;
            padding-bottom:10px;
        }

        /* ---------- hero ---------- */
        #dashboard_overview .dash-hero{
            position:relative; overflow:hidden;
            display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;
            padding:36px 32px; min-height:140px; margin-bottom:22px; border-radius:20px; color:#fff;
            background:linear-gradient(120deg,#1e3a8a 0%,#2563eb 45%,#06b6d4 100%);
            background-size:200% 200%;
            box-shadow:0 20px 40px -20px rgba(37,99,235,.65);
            animation:dRise .6s cubic-bezier(.2,.8,.2,1) both, dGradient 12s ease infinite;
        }
        #dashboard_overview .dash-hero::before,
        #dashboard_overview .dash-hero::after{
            content:""; position:absolute; border-radius:50%; background:rgba(255,255,255,.10);
        }
        #dashboard_overview .dash-hero::before{ width:260px; height:260px; right:-60px; top:-120px; animation:dFloat 9s ease-in-out infinite; }
        #dashboard_overview .dash-hero::after{ width:160px; height:160px; right:180px; bottom:-100px; animation:dFloat 11s ease-in-out infinite reverse; }
        #dashboard_overview .dash-hero h2{ margin:0; font-size:24px; font-weight:800; letter-spacing:-.02em; position:relative; }
        #dashboard_overview .dash-hero p{ margin:4px 0 0; opacity:.85; font-size:13px; position:relative; }
        #dashboard_overview .dash-hero .hero-right{ display:flex; align-items:center; gap:10px; position:relative; flex-wrap:wrap; }
        #dashboard_overview .hero-chip{
            display:inline-flex; align-items:center; gap:8px; padding:8px 14px; border-radius:999px;
            background:rgba(255,255,255,.16); border:1px solid rgba(255,255,255,.25);
            -webkit-backdrop-filter:blur(6px); backdrop-filter:blur(6px);
            font-size:12.5px; font-weight:600;
        }
        #dashboard_overview .live-dot{ position:relative; width:8px; height:8px; border-radius:50%; background:#4ade80; }
        #dashboard_overview .live-dot::after{ content:""; position:absolute; inset:0; border-radius:50%; background:#4ade80; animation:dPing 1.6s cubic-bezier(0,0,.2,1) infinite; }

        /* ---------- stat cards ---------- */
        #dashboard_overview .dash-cards{
            display:grid; gap:16px; margin-bottom:22px;
            grid-template-columns:repeat(auto-fit,minmax(165px,1fr));
        }
        #dashboard_overview .dash-card{
            --c:#2563eb;
            position:relative; overflow:hidden;
            padding:18px 18px 16px; border-radius:var(--d-radius);
            background:#fff; border:1px solid var(--d-border); box-shadow:var(--d-shadow);
            color:var(--d-text); text-align:left;
            animation:dRise .6s cubic-bezier(.2,.8,.2,1) both;
            transition:transform .3s cubic-bezier(.2,.8,.2,1), box-shadow .3s ease, border-color .3s ease;
        }
        #dashboard_overview .dash-card::after{
            content:""; position:absolute; right:-34px; top:-34px; width:120px; height:120px; border-radius:50%;
            background:var(--c); opacity:.07; transition:transform .5s ease, opacity .3s ease;
        }
        #dashboard_overview a.dash-card,
        #dashboard_overview a.dash-card:hover,
        #dashboard_overview a.dash-card:focus{ display:block; color:var(--d-text); text-decoration:none; cursor:pointer; }
        #dashboard_overview a.dash-card:focus-visible{ outline:2px solid var(--c); outline-offset:2px; }
        #dashboard_overview .dash-card:hover{
            transform:translateY(-5px);
            border-color:color-mix(in srgb,var(--c) 40%,#fff);
            box-shadow:0 18px 36px -16px color-mix(in srgb,var(--c) 75%,transparent);
        }
        #dashboard_overview .dash-card:hover::after{ transform:scale(1.6); opacity:.13; }
        #dashboard_overview .dash-card:nth-child(1){ animation-delay:.05s }
        #dashboard_overview .dash-card:nth-child(2){ animation-delay:.10s }
        #dashboard_overview .dash-card:nth-child(3){ animation-delay:.15s }
        #dashboard_overview .dash-card:nth-child(4){ animation-delay:.20s }
        #dashboard_overview .dash-card:nth-child(5){ animation-delay:.25s }
        #dashboard_overview .dash-card:nth-child(6){ animation-delay:.30s }
        #dashboard_overview .dash-card:nth-child(7){ animation-delay:.35s }

        #dashboard_overview .card-top{ display:flex; align-items:center; justify-content:space-between; gap:10px; position:relative; z-index:1; }
        #dashboard_overview .card-icon{
            width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center;
            font-size:18px; color:#fff;
            background:linear-gradient(135deg,var(--c),color-mix(in srgb,var(--c) 70%,#000));
            box-shadow:0 8px 18px -8px var(--c);
            transition:transform .35s cubic-bezier(.3,1.6,.5,1);
        }
        #dashboard_overview .dash-card:hover .card-icon{ transform:scale(1.1) rotate(-8deg); }
        #dashboard_overview .card-pct{
            font-size:11px; font-weight:700; padding:3px 8px; border-radius:999px;
            color:var(--c); background:color-mix(in srgb,var(--c) 12%,#fff);
        }
        #dashboard_overview .dash-card .card-label{
            position:relative; z-index:1; margin:14px 0 2px;
            font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--d-muted);
        }
        #dashboard_overview .dash-card .card-value{
            position:relative; z-index:1; font-size:32px; font-weight:800; line-height:1.1; letter-spacing:-.02em;
        }
        #dashboard_overview .dash-card .card-sub{ position:relative; z-index:1; font-size:11.5px; color:var(--d-muted); margin-top:2px; }
        #dashboard_overview .card-bar{
            position:relative; z-index:1; height:5px; border-radius:999px; margin-top:12px;
            background:color-mix(in srgb,var(--c) 12%,#eef2f7); overflow:hidden;
        }
        #dashboard_overview .card-bar > span{
            display:block; height:100%; width:0; border-radius:inherit;
            background:linear-gradient(90deg,color-mix(in srgb,var(--c) 70%,#fff),var(--c));
            transition:width 1.2s cubic-bezier(.2,.8,.2,1);
        }
        #dashboard_overview .card-total{ --c:#2563eb; }
        #dashboard_overview .card-active{ --c:#16a34a; }
        #dashboard_overview .card-inactive{ --c:#64748b; }
        #dashboard_overview .card-expired{ --c:#dc2626; }
        #dashboard_overview .card-expiring{ --c:#f59e0b; }
        #dashboard_overview .card-online{ --c:#10b981; }
        #dashboard_overview .card-offline{ --c:#ef4444; }
        #dashboard_overview .card-powercut{ --c:#f97316; }
        /* admin: devices by region */
        #dashboard_overview .rg-table td.num, #dashboard_overview .rg-table th.num{ text-align:center; }
        #dashboard_overview .rg-pill{ display:inline-block; min-width:38px; padding:3px 10px; border-radius:999px; font-weight:700; font-size:12px;
            color:var(--p); background:color-mix(in srgb,var(--p) 12%,#fff); }
        #dashboard_overview .rg-pill.is-zero{ color:#94a3b8; background:#f1f5f9; }
        #dashboard_overview .rg-act{ --p:#16a34a; } #dashboard_overview .rg-ina{ --p:#64748b; }
        #dashboard_overview .rg-exp{ --p:#dc2626; } #dashboard_overview .rg-off{ --p:#ef4444; } #dashboard_overview .rg-onl{ --p:#0891b2; }
        #dashboard_overview .rg-name{ display:flex; align-items:center; gap:10px; font-weight:650; color:var(--d-text); }
        #dashboard_overview .rg-name i{ width:28px; height:28px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center;
            color:var(--d-accent); background:linear-gradient(135deg,rgba(37,99,235,.12),rgba(6,182,212,.12)); font-size:13px; }
        #dashboard_overview .rg-table tfoot td{ font-weight:800; background:#f8fafc; border-top:1px solid var(--d-border); }
        #dashboard_overview .dash-cards.is-admin{ grid-template-columns:repeat(auto-fit,minmax(145px,1fr)); }

        /* admin: power cut map */
        #dashboard_overview .pc-wrap{ position:relative; }
        #dashboard_overview #powerCutMap{ height:440px; border-radius:12px; border:1px solid var(--d-border); z-index:0; }
        #dashboard_overview .pc-empty{
            position:absolute; inset:0; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:6px;
            background:rgba(255,255,255,.78); border-radius:12px; z-index:500; text-align:center; color:var(--d-muted); font-weight:600;
        }
        #dashboard_overview .pc-empty i{ font-size:30px; color:#16a34a; }
        #dashboard_overview .pc-pin{
            width:30px; height:30px; border-radius:50% 50% 50% 0; transform:rotate(-45deg);
            background:linear-gradient(135deg,#fb923c,#ea580c); border:2px solid #fff; box-shadow:0 4px 10px rgba(234,88,12,.55);
            display:flex; align-items:center; justify-content:center;
        }
        #dashboard_overview .pc-pin i{ transform:rotate(45deg); color:#fff; font-size:13px; }
        /* ---------- power cut popup card ---------- */
        .pc-popup .leaflet-popup-content-wrapper{ padding:0; border-radius:14px; overflow:hidden; box-shadow:0 14px 34px rgba(15,23,42,.22); }
        .pc-popup .leaflet-popup-content{ margin:0; width:280px !important; }
        .pc-popup .leaflet-popup-tip{ box-shadow:none; }
        .pc-popup a.leaflet-popup-close-button{ top:10px; right:10px; width:22px; height:22px; line-height:20px; border-radius:50%; color:#fff; background:rgba(255,255,255,.22); font-size:16px; text-align:center; }
        .pc-popup a.leaflet-popup-close-button:hover{ background:rgba(255,255,255,.4); color:#fff; }
        .pc-pop{ font-family:inherit; font-size:12.5px; line-height:1.45; color:#0f172a; }
        .pc-pop .pc-head{ display:flex; align-items:center; gap:10px; padding:12px 40px 12px 14px; background:linear-gradient(135deg,#f97316,#dc2626); color:#fff; }
        .pc-pop .pc-ico{ flex:0 0 32px; width:32px; height:32px; border-radius:10px; background:rgba(255,255,255,.2); display:flex; align-items:center; justify-content:center; font-size:15px; }
        .pc-pop .pc-title{ display:block; font-size:14px; font-weight:700; line-height:1.25; color:#fff; word-break:break-word; }
        .pc-pop .pc-alarm{ display:block; margin-top:2px; font-size:11px; font-weight:600; color:rgba(255,255,255,.9); }
        .pc-pop .pc-body{ padding:10px 14px 4px; }
        .pc-pop .pc-row{ display:flex; justify-content:space-between; align-items:center; gap:12px; padding:6px 0; border-bottom:1px dashed #e2e8f0; }
        .pc-pop .pc-row:last-child{ border-bottom:0; }
        .pc-pop .pc-k{ color:#64748b; white-space:nowrap; }
        .pc-pop .pc-v{ color:#0f172a; font-weight:600; text-align:right; word-break:break-word; }
        .pc-pop .pc-v{ max-width:170px; }
        .pc-pop .pc-head.pc-head-on{ background:linear-gradient(135deg,#22c55e,#15803d); }
        .pc-pop .pc-red{ color:#dc2626; width:14px; } .pc-pop .pc-green{ color:#16a34a; width:14px; }
        .pc-pop .pc-ok{ color:#15803d; }
        .pc-pop .pc-muted{ color:#94a3b8; font-weight:500; }
        .pc-pop .pc-pill{ display:inline-block; padding:2px 9px; border-radius:999px; font-size:11px; font-weight:700; }
        .pc-pop .pc-pill-cut{ color:#b91c1c; background:#fee2e2; }
        #dashboard_overview .pc-pin.pc-pin-on{ background:linear-gradient(135deg,#4ade80,#16a34a); box-shadow:0 4px 10px rgba(22,163,74,.5); }
        .pc-pop .pc-foot{ display:flex; gap:8px; padding:10px 14px 12px; background:#f8fafc; border-top:1px solid #eef2f7; }
        .pc-pop .pc-btn{ flex:1; display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:7px 8px; border-radius:8px; font-size:12px; font-weight:600; text-decoration:none !important; color:#dc2626 !important; background:#fff; border:1px solid #fecaca; }
        .pc-pop .pc-btn:hover{ background:#fef2f2; }
        .pc-pop .status-badge{ display:inline-flex; align-items:center; gap:5px; padding:2px 9px; border-radius:999px; font-size:11px; font-weight:700; text-transform:uppercase; color:var(--b); background:color-mix(in srgb, var(--b) 12%, #fff); }
        .pc-pop .status-badge::before{ content:""; width:7px; height:7px; border-radius:50%; background:var(--b); }
        .pc-pop .badge-online{ --b:#16a34a; } .pc-pop .badge-ack{ --b:#d97706; } .pc-pop .badge-engine{ --b:#2563eb; } .pc-pop .badge-offline{ --b:#64748b; }

        /* ---------- offline vehicles list ---------- */
        .off-modal{ position:fixed; inset:0; z-index:2000; display:none; align-items:center; justify-content:center; padding:16px; }
        .off-modal.is-open{ display:flex; }
        .off-backdrop{ position:absolute; inset:0; background:rgba(15,23,42,.55); }
        .off-dialog{ position:relative; width:100%; max-width:1080px; max-height:85vh; display:flex; flex-direction:column;
            background:#fff; border-radius:16px; box-shadow:0 24px 60px -12px rgba(15,23,42,.45); overflow:hidden; }
        .off-head{ display:flex; align-items:center; justify-content:space-between; padding:16px 20px; border-bottom:1px solid #e2e8f0; }
        .off-head h4{ margin:0; font-size:16px; font-weight:700; color:#0f172a; display:flex; align-items:center; gap:10px; }
        .off-head h4 > i{ color:#ef4444; }
        .off-count{ padding:2px 10px; border-radius:999px; font-size:12px; color:#ef4444; background:#fee2e2; }
        .off-close{ border:0; background:#f1f5f9; width:32px; height:32px; border-radius:50%; font-size:20px; line-height:1; color:#475569; cursor:pointer; }
        .off-close:hover{ background:#e2e8f0; }
        .off-tools{ display:flex; align-items:center; gap:12px; flex:1; justify-content:flex-end; }
        .off-search-wrap{ position:relative; width:100%; max-width:380px; }
        .off-search-wrap i{ position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:13px; }
        .off-search{ width:100%; padding:9px 12px 9px 34px; border:1px solid #e2e8f0; border-radius:10px; font-size:13px; outline:none; }
        .off-head{ gap:16px; flex-wrap:wrap; }
        .off-head h4{ white-space:nowrap; }
        .off-close{ flex-shrink:0; }
        .off-no-match td{ text-align:center; padding:24px; color:#64748b; }
        .off-search:focus{ border-color:#2563eb; }
        .off-body{ overflow:auto; padding:8px 20px 20px; }
        .off-body .dash-table{ width:100%; border-collapse:collapse; font-size:13px; }
        .off-body .dash-table th{ position:sticky; top:0; background:#f8fafc; padding:11px 12px; text-align:left; font-size:11.5px; text-transform:uppercase; letter-spacing:.04em; color:#64748b; white-space:nowrap; }
        .off-body .dash-table td{ padding:11px 12px; border-top:1px solid #f1f5f9; color:#0f172a; vertical-align:middle; }
        .off-body .veh{ display:flex; align-items:center; gap:8px; font-weight:600; }
        .off-body .veh-ico{ width:28px; height:28px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; color:#ef4444; background:#fee2e2; }
        .off-body .plate{ padding:3px 8px; border-radius:6px; font-size:12px; font-weight:600; color:#334155; background:#f1f5f9; border:1px solid #e2e8f0; }
        .off-body .muted{ color:#64748b; white-space:nowrap; }
        .off-body .muted i{ margin-right:5px; opacity:.7; }
        .off-body .off-ago{ color:#ef4444; }
        .off-body .off-loc{ max-width:260px; font-size:12.5px; line-height:1.35; }
        .off-body .off-loc a{ color:#2563eb; text-decoration:none; }
        .off-body .off-loc a:hover{ text-decoration:underline; }
        .off-body .off-loc i{ color:#ef4444; margin-right:5px; }
        .off-body .off-loc small{ display:block; color:#64748b; margin-top:2px; }
        .off-body .no-data{ text-align:center; padding:28px; color:#64748b; }
        .off-body .no-data i{ color:#16a34a; margin-right:6px; }

        /* ---------- panels ---------- */
        #dashboard_overview .dash-panel{
            background:#fff; border:1px solid var(--d-border); border-radius:var(--d-radius);
            padding:20px 22px; margin-bottom:22px; box-shadow:var(--d-shadow);
            animation:dRise .7s cubic-bezier(.2,.8,.2,1) both; animation-delay:.3s;
            transition:box-shadow .3s ease, transform .3s ease;
        }
        #dashboard_overview .dash-panel:hover{ box-shadow:0 2px 4px rgba(15,23,42,.05),0 22px 44px -20px rgba(37,99,235,.28); }
        #dashboard_overview .dash-panel-head{
            display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:14px;
        }
        #dashboard_overview .dash-panel h4{
            display:flex; align-items:center; gap:10px;
            font-size:15px; font-weight:700; color:var(--d-text); margin:0; padding:0; border:0;
        }
        #dashboard_overview .dash-panel h4 > i{
            width:34px; height:34px; border-radius:10px; display:inline-flex; align-items:center; justify-content:center;
            font-size:15px; color:var(--d-accent);
            background:linear-gradient(135deg,rgba(37,99,235,.12),rgba(6,182,212,.12));
        }
        #dashboard_overview .panel-meta{
            font-size:12px; color:var(--d-muted); display:inline-flex; align-items:center; gap:8px;
        }
        #dashboard_overview .panel-meta b{
            font-size:15px; font-weight:800;
            background:linear-gradient(90deg,var(--d-accent),var(--d-accent2));
            -webkit-background-clip:text; background-clip:text; color:transparent;
        }
        #dashboard_overview .dash-row{ display:flex; gap:22px; flex-wrap:wrap; }
        #dashboard_overview .dash-row > .dash-panel{ flex:1; min-width:400px; }
        #dashboard_overview .dash-row > .dash-panel:nth-child(2){ animation-delay:.4s; }
        #dashboard_overview .chart-container{ position:relative; height:280px; }
        #dashboard_overview .table-wrap{ overflow-x:auto; border:1px solid var(--d-border); border-radius:12px; }

        /* ---------- tables ---------- */
        #dashboard_overview .dash-table{ width:100%; border-collapse:collapse; font-size:12.5px; }
        #dashboard_overview .dash-table th{
            background:#f8fafc; padding:11px 12px; text-align:left; white-space:nowrap;
            font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.06em;
            color:var(--d-muted); border-bottom:1px solid var(--d-border);
        }
        #dashboard_overview .dash-table td{
            padding:11px 12px; border-bottom:1px solid #f1f5f9; color:#334155; vertical-align:middle;
            transition:background .2s ease;
        }
        #dashboard_overview .dash-table tbody tr:last-child td{ border-bottom:0; }
        #dashboard_overview .dash-table tbody tr{ animation:dFadeRow .5s ease both; }
        #dashboard_overview .dash-table tbody tr:hover td{ background:#f5f9ff; }
        @for ($i = 1; $i <= 15; $i++)
        #dashboard_overview .dash-table tbody tr:nth-child({{ $i }}){ animation-delay:{{ 0.35 + $i * 0.04 }}s; }
        @endfor

        #dashboard_overview .veh{ display:flex; align-items:center; gap:10px; font-weight:650; color:var(--d-text); white-space:nowrap; }
        #dashboard_overview .veh-ico{
            flex:0 0 auto; width:30px; height:30px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center;
            font-size:13px; color:var(--d-accent); background:linear-gradient(135deg,rgba(37,99,235,.12),rgba(6,182,212,.12));
        }
        #dashboard_overview .plate{
            display:inline-block; padding:3px 8px; border-radius:6px; white-space:nowrap;
            font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; font-size:11.5px; font-weight:600;
            color:#334155; background:#f1f5f9; border:1px solid #e2e8f0;
        }
        #dashboard_overview .muted{ color:var(--d-muted); white-space:nowrap; }
        #dashboard_overview .muted i{ margin-right:5px; opacity:.7; }

        #dashboard_overview .status-badge{
            display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px;
            font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:.04em;
            color:var(--b); background:color-mix(in srgb,var(--b) 13%,#fff);
        }
        #dashboard_overview .status-badge::before{ content:""; width:7px; height:7px; border-radius:50%; background:var(--b); }
        #dashboard_overview .badge-online{ --b:#16a34a; }
        #dashboard_overview .badge-online::before{ animation:dPulse 1.8s ease-in-out infinite; box-shadow:0 0 0 0 rgba(22,163,74,.6); }
        #dashboard_overview .badge-offline{ --b:#64748b; }
        #dashboard_overview .badge-ack{ --b:#d97706; }
        #dashboard_overview .badge-engine{ --b:#2563eb; }

        #dashboard_overview .speed{
            display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border-radius:999px; white-space:nowrap;
            font-size:11.5px; font-weight:700; color:var(--s); background:color-mix(in srgb,var(--s) 12%,#fff);
        }
        #dashboard_overview .speed-stop{ --s:#64748b; }
        #dashboard_overview .speed-move{ --s:#16a34a; }
        #dashboard_overview .speed-fast{ --s:#ea580c; }

        #dashboard_overview .word-break{ word-break:break-word; white-space:normal; }
        #dashboard_overview .nearby{ display:flex; gap:6px; align-items:flex-start; min-width:180px; }
        #dashboard_overview .nearby i{ color:#ef4444; margin-top:2px; }
        #dashboard_overview .no-data{ text-align:center; color:var(--d-muted); padding:30px 12px !important; }
        #dashboard_overview .no-data i{ display:block; font-size:26px; opacity:.4; margin-bottom:6px; }

        /* ---------- keyframes ---------- */
        @keyframes dRise{ from{opacity:0; transform:translateY(18px)} to{opacity:1; transform:none} }
        @keyframes dFadeRow{ from{opacity:0; transform:translateX(-8px)} to{opacity:1; transform:none} }
        @keyframes dPing{ 75%,100%{ transform:scale(2.4); opacity:0 } }
        @keyframes dPulse{ 0%{box-shadow:0 0 0 0 rgba(22,163,74,.55)} 70%{box-shadow:0 0 0 7px rgba(22,163,74,0)} 100%{box-shadow:0 0 0 0 rgba(22,163,74,0)} }
        @keyframes dFloat{ 0%,100%{ transform:translate(0,0) } 50%{ transform:translate(-18px,14px) } }
        @keyframes dGradient{ 0%,100%{ background-position:0% 50% } 50%{ background-position:100% 50% } }

        /* desktop / laptop: every stat card on one line, sized to fit any width */
        @media (min-width:992px){
            #dashboard_overview .dash-cards,
            #dashboard_overview .dash-cards.is-admin{
                grid-template-columns:none; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr);
                gap:clamp(8px,0.9vw,16px);
            }
            #dashboard_overview .dash-card{ padding:clamp(10px,1vw,18px) clamp(9px,0.95vw,18px) clamp(10px,0.9vw,16px); min-width:0; }
            #dashboard_overview .card-top{ gap:4px; }
            #dashboard_overview .card-icon{ width:clamp(28px,2.6vw,42px); height:clamp(28px,2.6vw,42px); border-radius:clamp(8px,0.8vw,12px); font-size:clamp(12px,1.1vw,18px); flex:0 0 auto; }
            #dashboard_overview .card-pct{ font-size:clamp(9px,0.7vw,11px); padding:2px clamp(4px,0.45vw,8px); white-space:nowrap; }
            #dashboard_overview .dash-card .card-label{ margin-top:clamp(8px,0.9vw,14px); font-size:clamp(9px,0.72vw,11.5px); letter-spacing:.03em; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            #dashboard_overview .dash-card .card-value{ font-size:clamp(18px,1.9vw,32px); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            #dashboard_overview .dash-card .card-sub{ font-size:clamp(9px,0.72vw,11.5px); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        }

        /* user dashboard: app sliders in the banner place */
        /* fixed banner height; the whole image is always shown (never cropped), the sides are filled with a soft blurred copy */
        #dashboard_overview .dash-slider{
            position:relative; overflow:hidden; margin-bottom:22px; border-radius:20px;
            display:grid; grid-template-rows:100%; grid-template-columns:100%; height:clamp(200px,24vw,460px); background:#0f172a;
            box-shadow:0 20px 40px -20px rgba(37,99,235,.55);
            animation:dRise .6s cubic-bezier(.2,.8,.2,1) both;
        }
        #dashboard_overview .dash-slide{
            grid-area:1 / 1; position:relative; overflow:hidden; display:flex; align-items:center; justify-content:center;
            opacity:0; visibility:hidden;
            transition:opacity .6s ease, visibility 0s linear .6s;
        }
        #dashboard_overview .dash-slide.is-active{ opacity:1; visibility:visible; transition:opacity .6s ease, visibility 0s; z-index:1; }
        #dashboard_overview .dash-slide .slide-bg{
            position:absolute; inset:-20px; background-size:cover; background-position:center;
            filter:blur(18px) brightness(.75); transform:scale(1.05);
        }
        #dashboard_overview .dash-slide img{ position:relative; width:100%; height:100%; object-fit:contain; display:block; }
        #dashboard_overview .dash-slide .slide-title{
            position:absolute; left:0; right:0; bottom:0; padding:28px 22px 16px; color:#fff;
            font-size:clamp(14px,1.4vw,20px); font-weight:700; text-shadow:0 1px 3px rgba(0,0,0,.4);
            background:linear-gradient(180deg,transparent,rgba(0,0,0,.55));
        }
        #dashboard_overview .slider-nav{
            position:absolute; top:50%; transform:translateY(-50%); z-index:3; width:36px; height:36px; border:0; border-radius:50%;
            background:rgba(255,255,255,.85); color:#0f172a; font-size:16px; line-height:36px; text-align:center; cursor:pointer;
            box-shadow:0 4px 12px rgba(0,0,0,.2); opacity:.85; transition:opacity .2s ease;
        }
        #dashboard_overview .slider-nav:hover{ opacity:1; }
        #dashboard_overview .slider-prev{ left:12px; }
        #dashboard_overview .slider-next{ right:12px; }
        #dashboard_overview .slider-dots{ position:absolute; left:0; right:0; bottom:10px; z-index:3; display:flex; justify-content:center; gap:6px; }
        #dashboard_overview .slider-dots button{ width:8px; height:8px; padding:0; border:0; border-radius:999px; background:rgba(255,255,255,.55); cursor:pointer; transition:width .3s ease, background .3s ease; }
        #dashboard_overview .slider-dots button.is-active{ width:22px; background:#fff; }

        @media (max-width:767px){
            #dashboard_overview .dash-row > .dash-panel{ min-width:100%; }
            #dashboard_overview .dash-hero{ padding:18px; }
            #dashboard_overview .dash-hero h2{ font-size:20px; }
            #dashboard_overview .dash-card .card-value{ font-size:26px; }
        }
        @media (prefers-reduced-motion:reduce){
            #dashboard_overview *, #dashboard_overview *::before, #dashboard_overview *::after{ animation:none !important; transition:none !important; }
        }
    </style>
@stop

@section('content')
    @php
        $__pct = function ($v) use ($total) { return $total > 0 ? min(100, round($v / $total * 100)) : 0; };
        $__monthKm = round(array_sum($chartData), 2);
        $__mapUrl  = route('objects.index');
        $__objUrl  = Auth::user()->can('view', new \Tobuli\Entities\Device()) ? route('admin.objects.index') : null;
        $__link = function (array $query = []) use ($__objUrl, $__mapUrl) {
            if (!$__objUrl) return $__mapUrl;
            return $query ? $__objUrl . '?' . http_build_query($query) : $__objUrl;
        };
    @endphp
    <div id="dashboard_overview">

        @if (empty($isAdminDashboard) && !empty($sliders) && $sliders->isNotEmpty())
        <div class="dash-slider" id="dashSlider" aria-roledescription="carousel">
            @foreach ($sliders as $__i => $__slide)
                @php
                    $__href = trim((string) $__slide->link);
                    $__href = ($__href !== '' && preg_match('~^(https?://|/)~i', $__href) && !preg_match('~^//~', $__href)) ? $__href : null;
                    $__ext = $__href && preg_match('~^https?://~i', $__href);
                @endphp
                @if ($__href)
                <a class="dash-slide{{ $__i === 0 ? ' is-active' : '' }}" href="{{ $__href }}"@if ($__ext) target="_blank" rel="noopener noreferrer"@endif>
                @else
                <div class="dash-slide{{ $__i === 0 ? ' is-active' : '' }}">
                @endif
                    <span class="slide-bg" style="background-image:url('{{ $__slide->getImageUrl() }}')" aria-hidden="true"></span>
                    <img src="{{ $__slide->getImageUrl() }}" alt="{{ $__slide->title }}" @if ($__i > 0) loading="lazy" @endif>
                    @if ($__slide->title)<span class="slide-title">{{ $__slide->title }}</span>@endif
                @if ($__href)
                </a>
                @else
                </div>
                @endif
            @endforeach
            @if ($sliders->count() > 1)
                <button type="button" class="slider-nav slider-prev" data-slide-prev aria-label="Previous"><i class="fa fa-chevron-left"></i></button>
                <button type="button" class="slider-nav slider-next" data-slide-next aria-label="Next"><i class="fa fa-chevron-right"></i></button>
                <div class="slider-dots">
                    @foreach ($sliders as $__i => $__slide)
                        <button type="button" class="{{ $__i === 0 ? 'is-active' : '' }}" data-slide-to="{{ $__i }}" aria-label="Slide {{ $__i + 1 }}"></button>
                    @endforeach
                </div>
            @endif
        </div>
        @else
        <div class="dash-hero">
            <div>
                <h2>Vehicle Overview</h2>
                <p>{{ \Carbon\Carbon::now()->format('l, d F Y') }}</p>
            </div>
            <div class="hero-right">
                <span class="hero-chip"><span class="live-dot"></span> {{ $online }} online now</span>
                <span class="hero-chip"><i class="fa fa-road"></i> {{ $__monthKm }} km this month</span>
            </div>
        </div>
        @endif

        <div class="dash-cards{{ !empty($isAdminDashboard) ? ' is-admin' : '' }}">
            <a class="dash-card card-total" href="{{ $__link() }}" title="View all vehicles">
                <div class="card-top"><span class="card-icon"><i class="fa fa-car"></i></span></div>
                <div class="card-label">Total Vehicles</div>
                <div class="card-value" data-count>{{ $total }}</div>
                <div class="card-bar"><span data-w="100"></span></div>
            </a>
            <a class="dash-card card-active" href="{{ $__link(['filter_active' => 1]) }}" title="View activated vehicles">
                <div class="card-top"><span class="card-icon"><i class="fa fa-check-circle"></i></span><span class="card-pct">{{ $__pct($activated) }}%</span></div>
                <div class="card-label">Activated</div>
                <div class="card-value" data-count>{{ $activated }}</div>
                <div class="card-bar"><span data-w="{{ $__pct($activated) }}"></span></div>
            </a>
            <a class="dash-card card-inactive" href="{{ $__link(['filter_active' => 0]) }}" title="View inactivated vehicles">
                <div class="card-top"><span class="card-icon"><i class="fa fa-pause-circle"></i></span><span class="card-pct">{{ $__pct($inactivated) }}%</span></div>
                <div class="card-label">Inactivated</div>
                <div class="card-value" data-count>{{ $inactivated }}</div>
                <div class="card-bar"><span data-w="{{ $__pct($inactivated) }}"></span></div>
            </a>
            <a class="dash-card card-expired" href="{{ $__link(['filter_status' => 'expired']) }}" title="View expired vehicles">
                <div class="card-top"><span class="card-icon"><i class="fa fa-ban"></i></span><span class="card-pct">{{ $__pct($expired) }}%</span></div>
                <div class="card-label">Expired</div>
                <div class="card-value" data-count>{{ $expired }}</div>
                <div class="card-bar"><span data-w="{{ $__pct($expired) }}"></span></div>
            </a>
            <a class="dash-card card-expiring" href="{{ $__link(['filter_status' => 'active', 'filter_expiry_from' => date('Y-m-d'), 'filter_expiry_to' => date('Y-m-d', strtotime('+7 days'))]) }}" title="View vehicles expiring within 7 days">
                <div class="card-top"><span class="card-icon"><i class="fa fa-hourglass-half"></i></span><span class="card-pct">{{ $__pct($expiringSoon) }}%</span></div>
                <div class="card-label">Expiring Soon</div>
                <div class="card-value" data-count>{{ $expiringSoon }}</div>
                <div class="card-sub">within 7 days</div>
            </a>
            <a class="dash-card card-online" href="{{ $__mapUrl }}" title="Open live map">
                <div class="card-top"><span class="card-icon"><i class="fa fa-signal"></i></span><span class="card-pct">{{ $__pct($online) }}%</span></div>
                <div class="card-label">Online</div>
                <div class="card-value" data-count>{{ $online }}</div>
                <div class="card-bar"><span data-w="{{ $__pct($online) }}"></span></div>
            </a>
            <a class="dash-card card-offline" href="#offlineList" data-offline-open title="Show offline vehicles">
                <div class="card-top"><span class="card-icon"><i class="fa fa-power-off"></i></span><span class="card-pct">{{ $__pct($offline) }}%</span></div>
                <div class="card-label">Offline</div>
                <div class="card-value" data-count>{{ $offline }}</div>
                <div class="card-bar"><span data-w="{{ $__pct($offline) }}"></span></div>
            </a>
            @if (!empty($isAdminDashboard))
                @php $__pcNow = $powerCutActive ?? $powerCutCount; @endphp
                <a class="dash-card card-powercut" href="#powerCutPanel" title="Vehicles whose main power is cut right now">
                    <div class="card-top"><span class="card-icon"><i class="fa fa-bolt"></i></span><span class="card-pct">{{ $__pct($__pcNow) }}%</span></div>
                    <div class="card-label">Power Cut</div>
                    <div class="card-value" data-count>{{ $__pcNow }}</div>
                    <div class="card-sub">right now</div>
                </a>
            @endif
        </div>

        @if (!empty($isAdminDashboard))
        <div class="dash-panel" id="powerCutPanel">
            <div class="dash-panel-head">
                <h4><i class="fa fa-bolt"></i> Power Cut Locations (last 24 hours)</h4>
                <span class="panel-meta">Still cut <b>{{ $powerCutActive ?? $powerCutCount }}</b></span>
            </div>
            <div class="pc-wrap">
                <div id="powerCutMap"></div>
                @if (!$powerCutCount)
                    <div class="pc-empty"><i class="fa fa-check-circle"></i>No power cuts in the last 24 hours</div>
                @endif
            </div>
        </div>
        @else
        <div class="dash-panel">
            <div class="dash-panel-head">
                <h4><i class="fa fa-line-chart"></i> Distance Overview ({{ \Carbon\Carbon::now()->format('M Y') }})</h4>
                <span class="panel-meta">Total <b>{{ $__monthKm }} km</b></span>
            </div>
            <div class="chart-container">
                <canvas id="distanceChart"></canvas>
            </div>
        </div>
        @endif
        @if (!empty($regionStats))
        @php
            $__rgTotal = ['total' => 0, 'activated' => 0, 'inactive' => 0, 'expired' => 0, 'offline' => 0, 'online' => 0];
            foreach ($regionStats as $__r) { foreach ($__rgTotal as $__k => $__v) { $__rgTotal[$__k] += $__r[$__k]; } }
            $__pill = function ($value, $class) {
                return '<span class="rg-pill ' . $class . ($value ? '' : ' is-zero') . '">' . (int) $value . '</span>';
            };
        @endphp
        <div class="dash-panel" id="regionPanel">
            <div class="dash-panel-head">
                <h4><i class="fa fa-map-o"></i> Devices by Region</h4>
                <span class="panel-meta">Regions <b>{{ count($regionStats) }}</b></span>
            </div>
            <div class="table-wrap">
                <table class="dash-table rg-table">
                    <thead>
                    <tr>
                        <th>Region</th>
                        <th class="num">Total</th>
                        <th class="num">Activated</th>
                        <th class="num">Inactive</th>
                        <th class="num">Expired</th>
                        <th class="num">Offline</th>
                        <th class="num">Online</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($regionStats as $row)
                        <tr>
                            <td><div class="rg-name"><i class="fa fa-map-marker"></i>{{ $row['region'] }}</div></td>
                            <td class="num"><b>{{ $row['total'] }}</b></td>
                            <td class="num">{!! $__pill($row['activated'], 'rg-act') !!}</td>
                            <td class="num">{!! $__pill($row['inactive'], 'rg-ina') !!}</td>
                            <td class="num">{!! $__pill($row['expired'], 'rg-exp') !!}</td>
                            <td class="num">{!! $__pill($row['offline'], 'rg-off') !!}</td>
                            <td class="num">{!! $__pill($row['online'], 'rg-onl') !!}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        <td>Total</td>
                        <td class="num">{{ $__rgTotal['total'] }}</td>
                        <td class="num">{{ $__rgTotal['activated'] }}</td>
                        <td class="num">{{ $__rgTotal['inactive'] }}</td>
                        <td class="num">{{ $__rgTotal['expired'] }}</td>
                        <td class="num">{{ $__rgTotal['offline'] }}</td>
                        <td class="num">{{ $__rgTotal['online'] }}</td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        @endif

        <div class="dash-row">
            <div class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa fa-map-pin"></i> Last Locations</h4>
                </div>
                <div class="table-wrap">
                    <table class="dash-table">
                        <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Plate</th>
                            <th>Status</th>
                            <th>Last Time</th>
                            <th>Nearby</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($lastLocations as $loc)
                            @php
                                $badgeClass = 'badge-offline';
                                if ($loc['status'] === 'online') $badgeClass = 'badge-online';
                                elseif ($loc['status'] === 'ack') $badgeClass = 'badge-ack';
                                elseif ($loc['status'] === 'engine') $badgeClass = 'badge-engine';
                            @endphp
                            <tr>
                                <td><div class="veh"><span class="veh-ico"><i class="fa fa-car"></i></span>{{ $loc['device'] }}</div></td>
                                <td><span class="plate">{{ $loc['plate'] }}</span></td>
                                <td><span class="status-badge {{ $badgeClass }}">{{ $loc['status'] }}</span></td>
                                <td class="muted"><i class="fa fa-clock-o"></i>{{ $loc['last_time'] }}</td>
                                <td class="word-break"><div class="nearby"><i class="fa fa-map-marker"></i><span>{{ $loc['nearby'] }}</span></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="no-data"><i class="fa fa-map-o"></i>No data</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="dash-panel">
                <div class="dash-panel-head">
                    <h4><i class="fa fa-clock-o"></i> Recent Activity</h4>
                </div>
                <div class="table-wrap">
                    <table class="dash-table">
                        <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Plate</th>
                            <th>Last Seen</th>
                            <th>Speed</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($recentPositions as $pos)
                            @php
                                $__spd = round($pos['speed'], 1);
                                $__spdClass = $__spd <= 0 ? 'speed-stop' : ($__spd > 60 ? 'speed-fast' : 'speed-move');
                            @endphp
                            <tr>
                                <td><div class="veh"><span class="veh-ico"><i class="fa fa-car"></i></span>{{ $pos['device'] }}</div></td>
                                <td><span class="plate">{{ $pos['plate'] }}</span></td>
                                <td class="muted"><i class="fa fa-clock-o"></i>{{ $pos['last_time'] }}</td>
                                <td><span class="speed {{ $__spdClass }}"><i class="fa fa-tachometer"></i>{{ $__spd }} km/h</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="no-data"><i class="fa fa-history"></i>No data</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Offline vehicles list (opened from the Offline card) --}}
        <div class="off-modal" id="offlineList" aria-hidden="true">
            <div class="off-backdrop" data-offline-close></div>
            <div class="off-dialog" role="dialog" aria-labelledby="offlineListTitle">
                <div class="off-head">
                    <h4 id="offlineListTitle"><i class="fa fa-power-off"></i> Offline Vehicles <span class="off-count">{{ count($offlineDevices) }}</span></h4>
                    <div class="off-tools">
                        <div class="off-search-wrap">
                            <i class="fa fa-search"></i>
                            <input type="text" class="off-search" placeholder="Search IMEI, customer phone, plate number..." data-offline-search autocomplete="off">
                        </div>
                        <button type="button" class="off-close" data-offline-close aria-label="Close">&times;</button>
                    </div>
                </div>
                <div class="off-body">
                    <table class="dash-table">
                        <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Plate</th>
                            <th>IMEI</th>
                            <th>Last Seen</th>
                            <th>Offline Location</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($offlineDevices as $od)
                            <tr data-search="{{ strtolower($od['device'] . ' ' . $od['plate'] . ' ' . $od['imei'] . ' ' . ($od['customer'] ?? '') . ' ' . ($od['address'] ?? '')) }}">
                                <td><div class="veh"><span class="veh-ico"><i class="fa fa-car"></i></span>{{ $od['device'] }}</div></td>
                                <td><span class="plate">{{ $od['plate'] }}</span></td>
                                <td class="muted">{{ $od['imei'] }}</td>
                                <td class="muted"><i class="fa fa-clock-o"></i>{{ $od['last_seen'] }}@if ($od['ago'] !== '-') <small class="off-ago">({{ $od['ago'] }})</small>@endif</td>
                                <td class="off-loc">
                                    @if (!empty($od['lat']) && !empty($od['lng']))
                                        <a href="https://www.google.com/maps?q={{ $od['lat'] }},{{ $od['lng'] }}" target="_blank" rel="noopener" title="Open in Google Maps"><i class="fa fa-map-marker"></i>{{ $od['address'] ?: number_format($od['lat'], 5) . ', ' . number_format($od['lng'], 5) }}</a>
                                        @if (!empty($od['address']))<small>{{ number_format($od['lat'], 5) }}, {{ number_format($od['lng'], 5) }}</small>@endif
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="no-data"><i class="fa fa-check-circle"></i>All vehicles are online</td></tr>
                        @endforelse
                        <tr class="off-no-match" style="display:none"><td colspan="5">No vehicle matches your search</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
@stop

@section('javascript')
    <script>
        (function () {
            var box = document.getElementById('dashSlider');
            if (!box) return;
            var slides = box.querySelectorAll('.dash-slide');
            var dots = box.querySelectorAll('[data-slide-to]');
            if (slides.length < 2) return;
            var cur = 0, timer = null;
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            function go(i) {
                cur = (i + slides.length) % slides.length;
                for (var k = 0; k < slides.length; k++) {
                    slides[k].classList.toggle('is-active', k === cur);
                    if (dots[k]) dots[k].classList.toggle('is-active', k === cur);
                }
            }
            function stop() { clearInterval(timer); timer = null; }
            function start() { stop(); if (!reduce) timer = setInterval(function () { go(cur + 1); }, 5000); }
            box.querySelector('[data-slide-prev]').addEventListener('click', function () { go(cur - 1); start(); });
            box.querySelector('[data-slide-next]').addEventListener('click', function () { go(cur + 1); start(); });
            for (var d = 0; d < dots.length; d++) {
                dots[d].addEventListener('click', function () { go(parseInt(this.getAttribute('data-slide-to'), 10) || 0); start(); });
            }
            box.addEventListener('mouseenter', stop);
            box.addEventListener('mouseleave', start);
            document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });
            start();
        })();
    </script>
    <script>
        (function () {
            var modal = document.getElementById('offlineList');
            if (!modal) return;
            document.body.appendChild(modal); // keep it above the page layout
            function open(e) { if (e) e.preventDefault(); modal.classList.add('is-open'); modal.setAttribute('aria-hidden', 'false'); }
            function close() { modal.classList.remove('is-open'); modal.setAttribute('aria-hidden', 'true'); }
            document.querySelectorAll('[data-offline-open]').forEach(function (a) { a.addEventListener('click', open); });
            modal.querySelectorAll('[data-offline-close]').forEach(function (b) { b.addEventListener('click', close); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
            var q = modal.querySelector('[data-offline-search]');
            if (q) q.addEventListener('input', function () {
                var t = q.value.toLowerCase().replace(/\s+/g, ' ').trim(), shown = 0;
                modal.querySelectorAll('tbody tr[data-search]').forEach(function (tr) {
                    var hay = tr.getAttribute('data-search') + ' ' + tr.textContent.toLowerCase();
                    var ok = !t || hay.indexOf(t) > -1 || hay.replace(/[\s\-+]/g, '').indexOf(t.replace(/[\s\-+]/g, '')) > -1;
                    tr.style.display = ok ? '' : 'none';
                    if (ok) shown++;
                });
                var nm = modal.querySelector('.off-no-match');
                if (nm) nm.style.display = (t && !shown && modal.querySelector('tbody tr[data-search]')) ? '' : 'none';
            });
        })();
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    @if (!empty($isAdminDashboard))
    <script>
        (function () {
            var el = document.getElementById('powerCutMap');
            if (!el) return;

            var points = {!! json_encode($powerCuts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};

            function esc(t) {
                return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
                    return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
                });
            }

            // Leaflet is bundled with the app; load it from the CDN only if it is missing
            function withLeaflet(cb) {
                if (window.L && L.map && L.tileLayer) return cb();
                var css = document.createElement('link');
                css.rel = 'stylesheet';
                css.href = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css';
                document.head.appendChild(css);
                var js = document.createElement('script');
                js.src = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js';
                js.onload = cb;
                document.head.appendChild(js);
            }

            withLeaflet(function () {
                var map = L.map(el, {scrollWheelZoom: false}).setView([23.8103, 90.4125], 7);

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap'
                }).addTo(map);

                var icon = L.divIcon({
                    className: '',
                    html: '<div class="pc-pin"><i class="fa fa-bolt"></i></div>',
                    iconSize: [30, 30],
                    iconAnchor: [15, 30],
                    popupAnchor: [0, -28]
                });

                var iconOn = L.divIcon({
                    className: '',
                    html: '<div class="pc-pin pc-pin-on"><i class="fa fa-plug"></i></div>',
                    iconSize: [30, 30],
                    iconAnchor: [15, 30],
                    popupAnchor: [0, -28]
                });

                var bounds = [];

                function statusBadge(st) {
                    var cls = 'badge-offline';
                    if (st === 'online') cls = 'badge-online';
                    else if (st === 'ack') cls = 'badge-ack';
                    else if (st === 'engine') cls = 'badge-engine';
                    return '<span class="status-badge ' + cls + '">' + esc(st || 'offline') + '</span>';
                }

                points.forEach(function (p) {
                    var ll = p.lat.toFixed(5) + ', ' + p.lng.toFixed(5);
                    function row(k, v) { return '<div class="pc-row"><span class="pc-k">' + k + '</span><span class="pc-v">' + v + '</span></div>'; }
                    var html = '<div class="pc-pop">'
                        + '<div class="pc-head' + (p.restored ? ' pc-head-on' : '') + '"><span class="pc-ico"><i class="fa ' + (p.restored ? 'fa-plug' : 'fa-bolt') + '"></i></span><div>'
                        +   '<b class="pc-title">' + esc(p.device) + '</b>'
                        +   '<span class="pc-alarm">' + esc(p.message || 'Power cut') + (p.restored ? ' &middot; Power restored' : '') + '</span>'
                        + '</div></div>'
                        + '<div class="pc-body">'
                        +   (p.plate && p.plate !== p.device ? row('Plate', esc(p.plate)) : '')
                        +   row('IMEI', esc(p.imei))
                        // MotoTrack: restored -> only the power restore date / time; still cut -> the power cut time
                        +   (p.restored
                                ? row('<i class="fa fa-plug" style="color:#16a34a"></i> Power restored', esc(p.restored_at || '-'))
                                : row('<i class="fa fa-power-off pc-red"></i> Power cut', esc(p.time)))
                        +   row('Address', p.address ? esc(p.address) : '<span class="pc-muted">Not available</span>')
                        +   row('Location', ll)
                        + '</div>'
                        + '<div class="pc-foot">'
                        +   '<a class="pc-btn" target="_blank" rel="noopener" href="https://www.google.com/maps?q=' + p.lat + ',' + p.lng + '"><i class="fa fa-map-marker"></i> Google Maps</a>'
                        + '</div>'
                        + '</div>';

                    L.marker([p.lat, p.lng], {icon: p.restored ? iconOn : icon, title: p.device}).addTo(map).bindPopup(html, {className: 'pc-popup', maxWidth: 300, minWidth: 280});
                    bounds.push([p.lat, p.lng]);
                });

                function fitToMarkers() {
                    if (bounds.length === 1) {
                        map.setView(bounds[0], 14);
                    } else if (bounds.length > 1) {
                        map.fitBounds(bounds, {padding: [40, 40], maxZoom: 15});
                    }
                }
                fitToMarkers();

                // Mouse-wheel over the map: scroll up zooms in on the power-cut
                // marker nearest the cursor; scroll down zooms out.
                var wheelBusy = false;
                el.addEventListener('wheel', function (e) {
                    e.preventDefault();
                    if (wheelBusy) return;
                    wheelBusy = true;
                    setTimeout(function () { wheelBusy = false; }, 350);

                    var z = map.getZoom();
                    if (e.deltaY > 0) {
                        map.setZoom(Math.max(z - 1, map.getMinZoom()), {animate: true});
                        return;
                    }

                    var target = null;
                    if (bounds.length) {
                        var mouse = map.mouseEventToContainerPoint(e), best = Infinity;
                        bounds.forEach(function (b) {
                            var d = map.latLngToContainerPoint(b).distanceTo(mouse);
                            if (d < best) { best = d; target = b; }
                        });
                    }
                    var nz = Math.min(z + 1, 18);
                    if (target) {
                        map.setView(target, nz, {animate: true});
                    } else {
                        map.setZoomAround(map.mouseEventToContainerPoint(e), nz, {animate: true});
                    }
                }, {passive: false});

                setTimeout(function () { map.invalidateSize(); fitToMarkers(); }, 300);
            });
        })();
    </script>
    @endif
    <script>
        (function () {
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // Count-up numbers (visual only; final value is always the server value)
            var nums = document.querySelectorAll('#dashboard_overview [data-count]');
            Array.prototype.forEach.call(nums, function (el) {
                var text = el.textContent.trim(), target = parseFloat(text);
                if (reduce || isNaN(target) || String(target) !== text || !window.requestAnimationFrame) return;
                var start = null, dur = 1100;
                el.textContent = '0';
                function step(ts) {
                    if (!start) start = ts;
                    var p = Math.min((ts - start) / dur, 1), e = 1 - Math.pow(1 - p, 3);
                    el.textContent = Math.round(target * e);
                    if (p < 1) requestAnimationFrame(step); else el.textContent = text;
                }
                requestAnimationFrame(step);
            });

            // Progress bars grow in
            setTimeout(function () {
                var bars = document.querySelectorAll('#dashboard_overview .card-bar > span');
                Array.prototype.forEach.call(bars, function (b) { b.style.width = (b.getAttribute('data-w') || 0) + '%'; });
            }, 250);
        })();

        var ctx = document.getElementById('distanceChart');
        if (ctx) {
            var c2d = ctx.getContext('2d');
            var grad = c2d.createLinearGradient(0, 0, 0, 280);
            grad.addColorStop(0, 'rgba(37,99,235,0.95)');
            grad.addColorStop(1, 'rgba(6,182,212,0.55)');
            var gradHover = c2d.createLinearGradient(0, 0, 0, 280);
            gradHover.addColorStop(0, 'rgba(30,64,175,1)');
            gradHover.addColorStop(1, 'rgba(8,145,178,0.85)');

            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: {!! json_encode($chartLabels) !!},
                    datasets: [{
                        label: 'Distance (KM)',
                        data: {!! json_encode($chartData) !!},
                        backgroundColor: grad,
                        hoverBackgroundColor: gradHover,
                        borderWidth: 0,
                        borderRadius: 8,
                        borderSkipped: false,
                        maxBarThickness: 26
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: {
                        duration: 900,
                        easing: 'easeOutQuart',
                        delay: function (c) { return c.type === 'data' && c.mode === 'default' ? c.dataIndex * 25 : 0; }
                    },
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: 'rgba(15,23,42,0.92)',
                            padding: 10,
                            cornerRadius: 10,
                            displayColors: false,
                            titleFont: { weight: '600' },
                            callbacks: {
                                title: function (items) { return 'Day ' + items[0].label; },
                                label: function (item) { return item.formattedValue + ' km'; }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            border: { display: false },
                            grid: { color: '#eef2f7' },
                            ticks: { font: { size: 11 }, color: '#64748b', padding: 8 }
                        },
                        x: {
                            border: { display: false },
                            grid: { display: false },
                            ticks: { font: { size: 10 }, color: '#64748b' }
                        }
                    }
                }
            });
        }
    </script>
@stop
