@extends('admin::Layouts.default')

@php
    $monthNames = ['01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June','07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'];
    // MotoTrack: the point timestamps are real Unix times and the page prints them as UTC, so it needs
    // "shown time - UTC" in seconds. When the server runs on Bangladesh time the stored times are already local:
    // the offset is the server's own (+6 h) and the user's offset is not added again (same rule as the Alert
    // Report). On a UTC server the user's offset is used.
    $pbLocal    = date_default_timezone_get() !== 'UTC';
    $pbNow      = time();
    $pbToday    = $pbLocal ? date('Y-m-d', $pbNow) : \Formatter::time()->convert(date('Y-m-d H:i:s', $pbNow), 'Y-m-d');
    $pbTzOffset = $pbLocal
        ? (int) date('Z', $pbNow)
        : strtotime(\Formatter::time()->convert(date('Y-m-d H:i:s', $pbNow), 'Y-m-d H:i:s')) - $pbNow;
    $thisYear   = (int) substr($pbToday, 0, 4);
    $years      = range($thisYear - 4, $thisYear + 1);

    // 12:00 AM ... 11:30 PM every 30 min, plus 11:59 PM
    $times = [];
    for ($m = 0; $m < 24 * 60; $m += 30) {
        $times[sprintf('%02d:%02d', intdiv($m, 60), $m % 60)] = date('h:i A', mktime(intdiv($m, 60), $m % 60));
    }
    $times['23:59'] = '11:59 PM';
@endphp

@section('styles')
<style>
    #pb{
        --pb-red:var(--mt-red, #e11d2e); --pb-red-dark:var(--mt-red-dark, #b8141f);
        --pb-red-soft:var(--mt-red-soft, #fdecee); --pb-red-soft2:var(--mt-red-soft2, #fff5f6);
        --pb-ink:var(--mt-ink, #1f2937); --pb-muted:var(--mt-muted, #6b7280); --pb-line:#e8ebf0;
        --pb-green:#16a34a; --pb-amber:#f59e0b; --pb-orange:#f97316; --pb-grey:#9ca3af;
        color:var(--pb-ink); padding-bottom:16px;
    }
    #pb .pb-card{ background:#fff; border:1px solid var(--pb-line); border-radius:14px; padding:14px 16px;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 10px 28px -18px rgba(15,23,42,.18); margin-bottom:14px; }
    #pb .pb-label{ display:block; font-size:12px; font-weight:700; color:var(--pb-ink); margin:0 0 5px; }

    /* ---- filters ---- */
    #pb .pb-top{ display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
    #pb .pb-qbtn{ height:38px; min-width:110px; padding:0 16px; border:1px solid var(--pb-line); border-radius:9px; background:#fff; color:var(--pb-ink);
        font-weight:600; font-size:13px; display:inline-flex; align-items:center; justify-content:center; gap:8px; cursor:pointer; }
    #pb .pb-qbtn i{ color:var(--pb-red); }
    #pb .pb-qbtn:hover{ border-color:var(--pb-red); color:var(--pb-red); }
    #pb .pb-qbtn.active{ background:var(--pb-red); border-color:var(--pb-red); color:#fff; box-shadow:0 6px 14px rgba(225,29,46,.28); }
    #pb .pb-qbtn.active i{ color:#fff; }
    #pb .pb-actions{ display:flex; gap:8px; margin-left:auto; flex-wrap:wrap; }
    #pb .pb-abtn{ height:38px; padding:0 14px; border-radius:9px; font-weight:700; font-size:12.5px; display:inline-flex; align-items:center; gap:7px; cursor:pointer; border:1px solid var(--pb-line); background:#fff; color:var(--pb-ink); }
    #pb .pb-abtn:hover{ border-color:var(--pb-red); color:var(--pb-red); }
    #pb .pb-abtn .fa-file-pdf-o{ color:var(--pb-red); } #pb .pb-abtn .fa-file-excel-o{ color:var(--pb-green); }
    #pb .pb-abtn[disabled]{ opacity:.45; cursor:not-allowed; }

    #pb .pb-input{ display:flex; align-items:stretch; border:1px solid var(--pb-line); border-radius:9px; background:#fff; overflow:hidden; height:40px; }
    #pb .pb-input > i{ width:40px; display:flex; align-items:center; justify-content:center; color:var(--pb-red); border-right:1px solid var(--pb-line); background:var(--pb-red-soft2); flex-shrink:0; }
    #pb .pb-input select,
    #pb .pb-input input{ border:none; outline:none; box-shadow:none; flex:1; min-width:0; padding:0 10px; font-size:13px; background:#fff; color:var(--pb-ink); height:100%; }
    #pb .pb-input:focus-within{ border-color:var(--pb-red); box-shadow:0 0 0 3px rgba(225,29,46,.12); }

    /* MotoTrack: vehicle search */
    #pb .pb-dev-wrap{ position:relative; min-width:0; }
    #pb .pb-dev-list{ display:none; position:absolute; left:0; right:0; top:calc(100% + 4px); z-index:1200; max-height:340px; overflow-y:auto; background:#fff; border:1px solid var(--pb-line); border-radius:10px; box-shadow:0 14px 32px -12px rgba(15,23,42,.35); padding:4px; }
    #pb .pb-dev-list.open{ display:block; }
    #pb .pb-dev-item{ padding:8px 10px; border-radius:7px; cursor:pointer; line-height:1.3; }
    #pb .pb-dev-item b{ display:block; font-size:13px; color:var(--pb-ink); font-weight:600; }
    #pb .pb-dev-item small{ display:block; font-size:11.5px; color:#7b8494; }
    #pb .pb-dev-item mark{ background:#ffe4e6; color:inherit; padding:0 1px; border-radius:3px; }
    #pb .pb-dev-item.active, #pb .pb-dev-item:hover{ background:#fff1f2; }
    #pb .pb-dev-item.sel b{ color:var(--pb-red); }
    #pb .pb-dev-empty{ padding:12px; text-align:center; color:#7b8494; font-size:12.5px; }
    #pb .pb-vrow{ display:grid; grid-template-columns:90px minmax(0, 1fr) auto auto; gap:12px; align-items:center; margin-top:12px; }
    #pb .pb-row{ display:grid; grid-template-columns:90px repeat(4, minmax(0, 1fr)); gap:12px; align-items:end; margin-top:10px; }
    #pb .pb-row-label{ font-weight:800; font-size:14px; padding-bottom:10px; }
    #pb .pb-go{ height:42px; padding:0 22px; border:none; border-radius:9px; background:var(--pb-red); color:#fff; font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:10px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); cursor:pointer; white-space:nowrap; }
    #pb .pb-go:hover{ background:var(--pb-red-dark); }
    #pb .pb-go[disabled]{ opacity:.6; cursor:wait; }
    #pb .pb-reset{ height:42px; padding:0 18px; border:1px solid var(--pb-line); border-radius:9px; background:#fff; color:var(--pb-ink); font-weight:700; font-size:14px;
        display:inline-flex; align-items:center; gap:8px; white-space:nowrap; text-decoration:none; }
    #pb .pb-reset:hover{ border-color:var(--pb-red); color:var(--pb-red); text-decoration:none; }

    /* ---- stat cards ---- */
    #pb .pb-stats{ display:grid; grid-template-columns:repeat(7, minmax(0, 1fr)); gap:10px; margin-bottom:14px; }
    #pb .pb-stats.pb-stats--nogap{ grid-template-columns:repeat(6, minmax(0, 1fr)); }
    #pb .pb-stat{ background:#fff; border:1px solid var(--pb-line); border-radius:12px; padding:12px; display:flex; align-items:center; gap:10px; min-width:0; }
    #pb .pb-stat-ico{ width:42px; height:42px; border-radius:50%; flex-shrink:0; display:flex; align-items:center; justify-content:center; color:#fff; font-size:18px; }
    #pb .pb-stat > div:last-child{ min-width:0; }
    #pb .pb-stat small{ display:block; font-size:11.5px; line-height:1.25; color:var(--pb-muted); white-space:normal; overflow-wrap:break-word; }
    #pb .pb-stat b{ display:block; font-size:19px; font-weight:800; line-height:1.2; white-space:nowrap; }
    #pb .pb-stat em{ display:block; font-style:normal; font-size:10.5px; color:var(--pb-muted); }

    /* ---- main grid ---- */
    #pb .pb-grid{ display:grid; grid-template-columns:minmax(0, 1fr) 340px; gap:14px; align-items:start; }

    /* map */
    #pb .pb-map-card{ padding:0; overflow:hidden; }
    #pb .pb-map-wrap{ position:relative; }
    #pb #pbMap{ height:430px; background:#eef2f7; }
    #pb .pb-map-card:fullscreen #pbMap{ height:calc(100vh - 60px); }
    #pb .pb-map-top{ position:absolute; top:10px; left:10px; right:10px; z-index:500; display:flex; gap:8px; align-items:center; flex-wrap:wrap; pointer-events:none; }
    #pb .pb-map-top > *{ pointer-events:auto; }
    #pb .pb-seg{ display:inline-flex; background:#fff; border-radius:9px; padding:3px; box-shadow:0 4px 14px -6px rgba(15,23,42,.35); }
    #pb .pb-seg button{ border:none; background:transparent; padding:6px 14px; border-radius:7px; font-size:12.5px; font-weight:700; color:var(--pb-ink); cursor:pointer; }
    #pb .pb-seg button.active{ background:var(--pb-red); color:#fff; }
    #pb .pb-legend{ display:inline-flex; gap:12px; align-items:center; background:#fff; border-radius:9px; padding:7px 12px; font-size:12px; font-weight:600; box-shadow:0 4px 14px -6px rgba(15,23,42,.35); }
    #pb .pb-legend span:before{ content:""; display:inline-block; width:9px; height:9px; border-radius:50%; margin-right:5px; background:currentColor; }
    #pb .pb-legend .l-moving{ color:var(--pb-green); } #pb .pb-legend .l-idle{ color:var(--pb-amber); }
    #pb .pb-legend .l-parked{ color:var(--pb-orange); } #pb .pb-legend .l-offline{ color:var(--pb-grey); }
    #pb .pb-legend span{ color:inherit; }
    #pb .pb-legend .l-now{ color:var(--pb-ink); border-left:1px solid var(--pb-line); padding-left:12px; }
    #pb .pb-legend .l-now:before{ display:none; }
    #pb .pb-legend .l-now b{ margin-left:4px; }
    #pb .pb-follow{ margin-left:auto; display:inline-flex; align-items:center; gap:8px; background:#fff; border-radius:9px; padding:7px 12px; font-size:12.5px; font-weight:700; box-shadow:0 4px 14px -6px rgba(15,23,42,.35); }
    #pb .pb-fit{ position:absolute; right:10px; bottom:14px; z-index:500; background:#fff; border:none; border-radius:8px; padding:7px 10px; font-size:12px; font-weight:700; box-shadow:0 4px 14px -6px rgba(15,23,42,.35); cursor:pointer; }
    #pb .pb-fit:hover{ color:var(--pb-red); }
    #pb .pb-empty{ position:absolute; inset:0; z-index:400; display:flex; align-items:center; justify-content:center; pointer-events:none; }
    #pb .pb-empty div{ background:rgba(255,255,255,.95); padding:12px 18px; border-radius:12px; border:1px solid var(--pb-line); color:var(--pb-muted); font-weight:600; }
    #pb .pb-banner{ display:none; align-items:center; gap:10px; padding:9px 14px; background:var(--pb-red-soft2); color:var(--pb-red); font-size:13px; font-weight:600; border-top:1px solid #fecdd3; }
    #pb .pb-banner .x{ margin-left:auto; cursor:pointer; background:none; border:none; color:var(--pb-red); font-size:16px; }

    /* switch */
    #pb .pb-switch{ position:relative; width:40px; height:22px; display:inline-block; margin:0; }
    #pb .pb-switch input{ opacity:0; width:0; height:0; }
    #pb .pb-switch span{ position:absolute; inset:0; background:#d1d5db; border-radius:22px; transition:.2s; cursor:pointer; }
    #pb .pb-switch span:before{ content:""; position:absolute; width:16px; height:16px; left:3px; top:3px; background:#fff; border-radius:50%; transition:.2s; }
    #pb .pb-switch input:checked + span{ background:var(--pb-red); }
    #pb .pb-switch input:checked + span:before{ transform:translateX(18px); }

    /* controls */
    #pb .pb-ctl-top{ display:flex; align-items:center; gap:14px; flex-wrap:wrap; }
    #pb .pb-ctl-top .t{ font-size:15px; font-weight:800; }
    #pb .pb-jump{ display:flex; align-items:center; gap:8px; }
    #pb .pb-jump input{ height:36px; border:1px solid var(--pb-line); border-radius:8px; padding:0 8px; font-size:13px; }
    #pb .pb-jump button{ height:36px; padding:0 16px; border:none; border-radius:8px; background:var(--pb-red); color:#fff; font-weight:700; cursor:pointer; }
    #pb .pb-ev-legend{ margin-left:auto; display:flex; gap:12px; font-size:12px; font-weight:600; }
    #pb .pb-ev-legend span:before{ content:""; display:inline-block; width:9px; height:9px; border-radius:50%; margin-right:5px; vertical-align:middle; }
    #pb .pb-ev-legend .e-drive:before{ background:var(--pb-red); } #pb .pb-ev-legend .e-park:before{ background:var(--pb-orange); }
    #pb .pb-ev-legend .e-idle:before{ background:#fcd34d; } #pb .pb-ev-legend .e-gap:before{ background:var(--pb-grey); }

    #pb .pb-scale-label{ font-size:12px; font-weight:800; color:var(--pb-red); letter-spacing:.4px; margin:14px 0 6px; }
    #pb .pb-scale{ position:relative; height:44px; }
    #pb .pb-scale-bar{ position:absolute; left:0; right:0; top:20px; height:8px; border-radius:6px; background:#eef0f4; overflow:hidden; }
    #pb .pb-scale-bar i{ position:absolute; top:0; bottom:0; }
    #pb .pb-scale-bar i.s-drive{ background:var(--pb-red); }
    #pb .pb-scale-bar i.s-park{ background:var(--pb-orange); }
    #pb .pb-scale-bar i.s-stop{ background:#fcd34d; }
    #pb .pb-scale-bar i.s-gap{ background:repeating-linear-gradient(45deg, #9ca3af 0 4px, #e5e7eb 4px 8px); }
    #pb .pb-scale input[type=range]{ position:absolute; left:0; right:0; top:14px; width:100%; margin:0; background:transparent; -webkit-appearance:none; appearance:none; height:20px; }
    #pb .pb-scale input[type=range]::-webkit-slider-runnable-track{ background:transparent; height:20px; }
    #pb .pb-scale input[type=range]::-moz-range-track{ background:transparent; }
    #pb .pb-scale input[type=range]::-webkit-slider-thumb{ -webkit-appearance:none; width:18px; height:18px; border-radius:50%; background:#fff; border:4px solid var(--pb-red); margin-top:1px; box-shadow:0 2px 6px rgba(0,0,0,.3); cursor:pointer; }
    #pb .pb-scale input[type=range]::-moz-range-thumb{ width:12px; height:12px; border-radius:50%; background:#fff; border:4px solid var(--pb-red); cursor:pointer; }
    #pb .pb-bubble{ position:absolute; top:-6px; transform:translateX(-50%); background:var(--pb-red); color:#fff; font-size:11px; font-weight:700; padding:2px 8px; border-radius:6px; white-space:nowrap; pointer-events:none; }
    #pb .pb-ticks{ position:relative; height:18px; font-size:11px; color:var(--pb-muted); }
    #pb .pb-ticks span{ position:absolute; transform:translateX(-50%); white-space:nowrap; }
    #pb .pb-ticks span:first-child{ transform:none; }
    #pb .pb-ticks span:last-child{ transform:translateX(-100%); }

    #pb .pb-player{ display:flex; align-items:center; gap:14px; flex-wrap:wrap; margin-top:12px; }
    #pb .pb-pbtn{ width:62px; height:44px; border:1px solid var(--pb-line); border-radius:10px; background:#fff; color:var(--pb-ink); display:inline-flex; flex-direction:column; align-items:center; justify-content:center; cursor:pointer; font-size:15px; line-height:1.1; }
    #pb .pb-pbtn small{ font-size:10px; color:var(--pb-muted); }
    #pb .pb-pbtn:hover{ border-color:var(--pb-red); color:var(--pb-red); }
    #pb .pb-play{ width:56px; height:56px; border-radius:50%; border:none; background:var(--pb-red); color:#fff; font-size:22px; box-shadow:0 8px 18px -6px rgba(225,29,46,.6); cursor:pointer; }
    #pb .pb-play:hover{ background:var(--pb-red-dark); }
    #pb .pb-play .fa-play{ margin-left:4px; }
    #pb .pb-clock{ font-size:26px; font-weight:800; min-width:150px; text-align:center; }
    #pb .pb-clock small{ display:block; font-size:11px; font-weight:600; color:var(--pb-muted); }
    #pb .pb-rate{ display:flex; align-items:center; gap:8px; font-weight:700; }
    #pb .pb-rate select{ height:36px; border:1px solid var(--pb-line); border-radius:8px; padding:0 8px; font-weight:700; }
    #pb .pb-fs{ margin-left:auto; }
    #pb .pb-player button[disabled]{ opacity:.45; cursor:not-allowed; }

    #pb .pb-keys{ display:flex; flex-wrap:wrap; gap:14px; align-items:center; font-size:12px; color:var(--pb-muted); margin-top:12px; padding-top:10px; border-top:1px solid var(--pb-line); }
    #pb .pb-keys kbd{ background:#f3f4f6; color:var(--pb-ink); border:1px solid #e5e7eb; border-bottom-width:2px; border-radius:5px; padding:2px 7px; font-size:11px; font-weight:700; box-shadow:none; margin-right:4px; }

    /* speed history */
    #pb .pb-sh-head{ display:flex; align-items:center; gap:16px; flex-wrap:wrap; margin-bottom:8px; }
    #pb .pb-sh-head .t{ font-size:16px; font-weight:800; }
    #pb .pb-sh-head .v{ font-size:20px; font-weight:800; color:var(--pb-red); }
    #pb .pb-sh-head .d{ font-size:12.5px; color:var(--pb-muted); }
    #pb .pb-sh-head .pb-seg{ margin-left:auto; box-shadow:none; border:1px solid var(--pb-line); }
    #pb .pb-chart{ position:relative; height:220px; }
    #pb .pb-log{ display:none; max-height:260px; overflow:auto; }
    #pb .pb-log table{ width:100%; border-collapse:collapse; font-size:12.5px; }
    #pb .pb-log th{ position:sticky; top:0; background:var(--pb-red-soft2); padding:7px 10px; text-align:left; }
    #pb .pb-log td{ padding:6px 10px; border-bottom:1px solid var(--pb-line); }
    #pb .pb-log tr.cur td{ background:var(--pb-red-soft2); font-weight:700; }
    #pb .pb-sh-note{ font-size:11.5px; color:var(--pb-muted); margin-top:6px; }
    #pb .pb-sh-note i{ color:var(--pb-red); margin-right:4px; }

    /* timeline */
    #pb .pb-tl-card{ position:sticky; top:12px; }
    #pb .pb-tl-card h4{ margin:0 0 10px; font-size:17px; font-weight:800; }
    #pb .pb-tl-tabs{ display:flex; gap:6px; margin-bottom:10px; }
    #pb .pb-tl-tabs button{ border:1px solid var(--pb-line); background:#fff; border-radius:8px; padding:5px 12px; font-size:12.5px; font-weight:700; cursor:pointer; }
    #pb .pb-tl-tabs button.active{ background:var(--pb-red); border-color:var(--pb-red); color:#fff; }
    #pb .pb-tl{ max-height:640px; overflow-y:auto; padding-right:4px; }
    #pb .pb-ev{ display:grid; grid-template-columns:62px 16px 32px minmax(0, 1fr); gap:8px; align-items:start; padding:6px 4px; border-radius:8px; cursor:pointer; position:relative; }
    #pb .pb-ev:hover{ background:var(--pb-red-soft2); }
    #pb .pb-ev .tm{ font-size:11.5px; color:var(--pb-muted); padding-top:2px; }
    #pb .pb-ev .dot{ width:10px; height:10px; border-radius:50%; margin-top:5px; position:relative; z-index:1; }
    #pb .pb-ev:not(:last-child) .dot:after{ content:""; position:absolute; left:4px; top:10px; width:2px; height:48px; background:#e5e7eb; z-index:-1; }
    #pb .pb-ev .ic{ width:28px; height:28px; border-radius:50%; display:flex; align-items:center; justify-content:center; color:#fff; font-size:13px; font-weight:800; }
    #pb .pb-ev .tx b{ display:block; font-size:13px; }
    #pb .pb-ev .tx span{ display:block; font-size:12px; color:var(--pb-muted); line-height:1.35; }
    #pb .pb-ev .tx span.hl{ color:var(--pb-red); }
    #pb .pb-tl-note{ font-size:11px; color:var(--pb-muted); margin-top:8px; }
    #pb .pb-tl-empty{ color:var(--pb-muted); font-size:13px; padding:20px 0; text-align:center; }
    #pb .pb-empty div{ pointer-events:auto; text-align:center; }
    #pb .pb-empty .pb-lastbtn{ display:inline-block; margin-top:8px; border:none; border-radius:8px; background:var(--pb-red); color:#fff; font-weight:700; padding:6px 14px; cursor:pointer; }
    #pb .pb-video-btn{ background:var(--pb-red); color:#fff; border-color:var(--pb-red); }
    #pb .pb-video-btn:hover{ background:var(--pb-red-dark); color:#fff; }
    #pb .pb-vid-card h4{ margin:0 0 10px; font-size:16px; font-weight:800; }
    #pb .pb-vid-card h4 i{ color:var(--pb-red); margin-right:6px; }
    #pb .pb-vid-grid{ display:grid; grid-template-columns:1.3fr 1fr 1fr; gap:8px; }
    #pb .pb-vid-grid select{ width:100%; height:36px; border:1px solid var(--pb-line); border-radius:8px; padding:0 8px; font-size:13px; }
    #pb .pb-vid-progress{ margin-top:12px; }
    #pb .pb-vid-row{ display:flex; justify-content:space-between; font-size:12.5px; margin-bottom:5px; }
    #pb .pb-vid-bar{ height:8px; border-radius:6px; background:#eef0f4; overflow:hidden; }
    #pb .pb-vid-bar i{ display:block; height:100%; width:0; background:var(--pb-red); transition:width .2s; }
    #pb .pb-vid-actions{ display:flex; gap:8px; margin-top:12px; }
    #pb .pb-vid-actions .pb-go, #pb .pb-vid-actions .pb-reset{ height:38px; font-size:13px; }
    #pb.pb-recording .pb-map-card{ outline:3px solid var(--pb-red); }
    /* the "Incomplete GPS data" strip sits inside the map card, so keep it out of the recorded video */
    #pb.pb-recording .pb-banner{ display:none !important; }

    /* map markers */
    .pb-car{ width:34px; height:34px; }
    .pb-car .pb-car-in{ width:34px; height:34px; transition:transform .15s linear; }
    .pb-car svg{ width:34px; height:34px; filter:drop-shadow(0 2px 3px rgba(0,0,0,.35)); }
    .pb-mk{ width:26px; height:26px; border-radius:50%; border:3px solid #fff; box-shadow:0 2px 6px rgba(0,0,0,.4); color:#fff; font-weight:800; font-size:12px; display:flex; align-items:center; justify-content:center; }
    .pb-popup .leaflet-popup-content-wrapper{ border-radius:12px; padding:0; box-shadow:0 10px 30px -8px rgba(15,23,42,.35); }
    .pb-popup .leaflet-popup-content{ margin:0; width:260px !important; }
    .pb-pop{ padding:12px 14px; font-size:12.5px; color:#1f2937; }
    .pb-pop-h{ display:flex; align-items:center; gap:8px; font-size:13.5px; font-weight:800; margin:0 0 8px; padding-bottom:8px; border-bottom:1px solid #eef0f3; }
    .pb-pop-h i{ width:22px; height:22px; border-radius:50%; color:#fff; font-size:11px; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }
    .pb-pop-addr{ display:flex; gap:6px; line-height:1.45; color:#475569; margin-bottom:8px; }
    .pb-pop-addr .fa{ color:#e11d2e; margin-top:2px; }
    .pb-pop-row{ display:flex; justify-content:space-between; gap:10px; padding:3px 0; line-height:1.4; }
    .pb-pop-row span{ color:#64748b; }
    .pb-pop-row b{ font-weight:700; color:#0f172a; text-align:right; }
    .pb-pop a{ display:inline-flex; align-items:center; gap:6px; margin-top:10px; padding:6px 12px; border-radius:8px; background:#fdecee; color:#e11d2e; font-weight:700; cursor:pointer; text-decoration:none; }
    .pb-pop a:hover{ background:#e11d2e; color:#fff; text-decoration:none; }

    @media (max-width:1399px){ #pb .pb-stats{ grid-template-columns:repeat(4, minmax(0, 1fr)); } }
    @media (max-width:1199px){ #pb .pb-grid{ grid-template-columns:1fr; } #pb .pb-tl-card{ position:static; } }
    @media (max-width:767px){
        #pb .pb-stats{ grid-template-columns:1fr 1fr; }
        #pb .pb-row{ grid-template-columns:1fr 1fr; } #pb .pb-row-label{ grid-column:1 / -1; padding-bottom:0; }
        #pb .pb-vrow{ grid-template-columns:1fr; }
        #pb .pb-actions{ margin-left:0; }
    }
    @media print{ #pb .pb-player, #pb .pb-keys{ display:none; } }
</style>
@stop

@section('content')
<div id="pb">
    {{-- ================= FILTERS ================= --}}
    <div class="pb-card">
        <div class="pb-top">
            <button type="button" class="pb-qbtn active" data-range="today"><i class="fa fa-calendar"></i> Today</button>
            <button type="button" class="pb-qbtn" data-range="yesterday"><i class="fa fa-calendar"></i> Yesterday</button>
            <button type="button" class="pb-qbtn" data-range="last7"><i class="fa fa-calendar"></i> Last 7 Days</button>
            <button type="button" class="pb-qbtn" data-range="custom"><i class="fa fa-calendar"></i> Custom</button>

            <div class="pb-actions">
                <button type="button" class="pb-abtn pb-video-btn" id="pbVideoBtn" disabled><i class="fa fa-video-camera"></i> Download Video</button>
                <button type="button" class="pb-abtn" id="pbPrint" disabled><i class="fa fa-print"></i> Print</button>
                <button type="button" class="pb-abtn" id="pbPdf" disabled><i class="fa fa-file-pdf-o"></i> Download PDF</button>
                <button type="button" class="pb-abtn" id="pbCsv" disabled><i class="fa fa-file-excel-o"></i> Export CSV</button>
            </div>
        </div>

        <div class="pb-vrow">
            <div class="pb-row-label" style="padding:0;">Vehicle</div>
            {{-- MotoTrack: type to find a vehicle by name, plate number, IMEI or SIM number --}}
            <div class="pb-dev-wrap">
                <div class="pb-input"><i class="fa fa-car"></i>
                    <input type="text" id="pbDeviceSearch" placeholder="Search vehicle: name, plate number, IMEI or SIM" autocomplete="off" spellcheck="false">
                    <select id="pbDevice" style="display:none">
                        <option value="">— Select vehicle —</option>
                        @foreach ($devices as $device)
                            @php
                                $pbLast = optional($device->traccar)->time;
                                $pbLast = ($pbLast && substr($pbLast, 0, 4) !== '0000') ? \Formatter::time()->convert($pbLast, 'Y-m-d H:i:s') : '';
                            @endphp
                            <option value="{{ $device->id }}" data-last="{{ $pbLast }}"
                                    data-plate="{{ $device->plate_number }}" data-imei="{{ $device->imei }}" data-sim="{{ $device->sim_number }}"
                                    {{ $selected == $device->id ? 'selected' : '' }}>{{ $device->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="pb-dev-list" id="pbDeviceList"></div>
            </div>
            <button type="button" class="pb-go" id="pbLoad"><i class="fa fa-play"></i> Show Playback</button>
            <a href="{{ route('playback.index') }}" class="pb-reset"><i class="fa fa-refresh"></i> Reset</a>
        </div>

        @foreach (['from' => 'From', 'to' => 'To'] as $p => $label)
            <div class="pb-row" data-prefix="{{ $p }}">
                <div class="pb-row-label">{{ $label }}</div>
                <div>
                    <label class="pb-label">Date</label>
                    <div class="pb-input"><i class="fa fa-calendar"></i>
                        <select class="pb-d">
                            @for ($dd = 1; $dd <= 31; $dd++)
                                <option value="{{ sprintf('%02d', $dd) }}">{{ sprintf('%02d', $dd) }}</option>
                            @endfor
                        </select>
                    </div>
                </div>
                <div>
                    <label class="pb-label">Month</label>
                    <div class="pb-input"><i class="fa fa-calendar"></i>
                        <select class="pb-m">
                            @foreach ($monthNames as $mv => $mn)
                                <option value="{{ $mv }}">{{ $mn }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="pb-label">Year</label>
                    <div class="pb-input"><i class="fa fa-calendar"></i>
                        <select class="pb-y">
                            @foreach ($years as $y)
                                <option value="{{ $y }}">{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="pb-label">{{ $p == 'from' ? 'Start Time' : 'End Time' }}</label>
                    <div class="pb-input"><i class="fa fa-clock-o"></i>
                        <input type="time" class="pb-t" value="{{ $p == 'from' ? '00:00' : '23:59' }}" required>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- MotoTrack: a plain customer (not admin, not manager) does not see GPS-gap / unavailable-data UI --}}
    @php($pbHideGaps = !Auth::user()->isAdmin() && !Auth::user()->isManager())

    {{-- ================= STATS ================= --}}
    <div class="pb-stats {{ $pbHideGaps ? 'pb-stats--nogap' : '' }}">
        <div class="pb-stat"><div class="pb-stat-ico" style="background:var(--pb-red)"><i class="fa fa-road"></i></div>
            <div><small>Total KM</small><b id="stDist">--</b><em id="stDistNote">{{ $pbHideGaps ? 'Total distance' : 'Includes GPS gaps' }}</em></div></div>
        <div class="pb-stat"><div class="pb-stat-ico" style="background:var(--pb-green)"><i class="fa fa-clock-o"></i></div>
            <div><small>Driving Time</small><b id="stDrive">--</b></div></div>
        <div class="pb-stat"><div class="pb-stat-ico" style="background:var(--pb-amber)"><i class="fa fa-pause"></i></div>
            <div><small>Stopped Time</small><b id="stStop">--</b><em>All stops incl. parking</em></div></div>
        <div class="pb-stat"><div class="pb-stat-ico" style="background:var(--pb-orange)"><b style="font-size:18px;color:#fff;">P</b></div>
            <div><small>Total Parking Time</small><b id="stPark">--</b><em>Stops of 5 min or more</em></div></div>
        @if (!$pbHideGaps)
        <div class="pb-stat"><div class="pb-stat-ico" style="background:var(--pb-grey)"><i class="fa fa-question"></i></div>
            <div><small>Unknown Time</small><b id="stGap">--</b><em>No GPS data</em></div></div>
        @endif
        <div class="pb-stat"><div class="pb-stat-ico" style="background:#2f7bd1"><i class="fa fa-tachometer"></i></div>
            <div><small>Average Speed</small><b id="stAvg">--</b><em>While driving</em></div></div>
        <div class="pb-stat"><div class="pb-stat-ico" style="background:#7c3aed"><i class="fa fa-dashboard"></i></div>
            <div><small>Max Recorded Speed</small><b id="stMax">--</b></div></div>
    </div>

    <div class="pb-grid">
        <div>
            {{-- ================= MAP ================= --}}
            <div class="pb-card pb-map-card" id="pbMapCard">
                <div class="pb-map-wrap">
                    <div id="pbMap"></div>
                    <div class="pb-map-top">
                        <div class="pb-seg" id="pbLayer">
                            <button type="button" class="active" data-layer="google">Google</button>
                            <button type="button" data-layer="map">OpenStreetMap</button>
                            <button type="button" data-layer="hybrid">Google Hybrid</button>
                            <button type="button" data-layer="sat">Satellite</button>
                        </div>
                        <div class="pb-legend">
                            <span class="l-moving">Moving</span><span class="l-idle">Idle</span><span class="l-parked">Parked</span><span class="l-offline">Offline</span>
                            <span class="l-now"><i class="fa fa-car"></i><b id="pbNowStatus">-</b></span>
                        </div>
                        <label class="pb-follow">Follow Vehicle
                            <span class="pb-switch"><input type="checkbox" id="pbFollow" checked><span></span></span>
                        </label>
                    </div>
                    <button type="button" class="pb-fit" id="pbFit"><i class="fa fa-arrows-alt"></i> Fit Route</button>
                    <div class="pb-empty" id="pbEmpty"><div>Select a vehicle and time range, then click “Show Playback”.</div></div>
                </div>
                <div class="pb-banner" id="pbBanner">
                    <i class="fa fa-exclamation-circle"></i> <span id="pbBannerText"></span>
                    <button type="button" class="x" id="pbBannerClose">&times;</button>
                </div>
            </div>

            {{-- ================= CONTROLS ================= --}}
            <div class="pb-card">
                <div class="pb-ctl-top">
                    <span class="t">Skip Stops</span>
                    <span class="pb-switch"><input type="checkbox" id="pbSkip" checked><span></span></span>
                    <div class="pb-jump">
                        <span style="font-size:12.5px;color:var(--pb-muted);">Jump to Time</span>
                        <input type="time" id="pbJumpTime" step="60">
                        <button type="button" id="pbJumpGo">Go</button>
                    </div>
                    <div class="pb-ev-legend"><span class="e-drive">Driving</span><span class="e-idle">Stop</span><span class="e-park">Parked</span>@if (!$pbHideGaps)<span class="e-gap">No GPS</span>@endif</div>
                </div>

                <div class="pb-scale-label">TIME SCALE</div>
                <div class="pb-scale">
                    <div class="pb-scale-bar" id="pbScaleBar"></div>
                    <div class="pb-bubble" id="pbBubble" style="left:0; display:none;">--</div>
                    <input type="range" id="pbSlider" min="0" max="1000" value="0" step="1" disabled>
                </div>
                <div class="pb-ticks" id="pbTicks"></div>

                <div class="pb-player">
                    <button type="button" class="pb-pbtn" id="pbBack" title="Back 1 minute" disabled><i class="fa fa-step-backward"></i><small>-1 min</small></button>
                    <button type="button" class="pb-play" id="pbPlay" title="Play / Pause (Space)" disabled><i class="fa fa-play" id="pbPlayIcon"></i></button>
                    <button type="button" class="pb-pbtn" id="pbFwd" title="Forward 1 minute" disabled><i class="fa fa-step-forward"></i><small>+1 min</small></button>
                    <div class="pb-clock"><span id="pbClock">--:--</span><small id="pbClockDate">&nbsp;</small></div>
                    <div class="pb-rate">Speed
                        <select id="pbRate">
                            <option value="0.5">0.5x</option>
                            <option value="1">1x</option>
                            <option value="2">2x</option>
                            <option value="4" selected>4x</option>
                            <option value="8">8x</option>
                            <option value="16">16x</option>
                        </select>
                    </div>
                    <button type="button" class="pb-pbtn pb-fs" id="pbFs" title="Fullscreen map (F)"><i class="fa fa-expand"></i><small>Fullscreen</small></button>
                </div>

                <div class="pb-keys">
                    <i class="fa fa-keyboard-o" style="font-size:16px;color:var(--pb-ink);"></i> Keyboard shortcuts:
                    <span><kbd>Space</kbd>Play / Pause</span>
                    <span><kbd>&larr;</kbd><kbd>&rarr;</kbd>Seek 1 min</span>
                    <span><kbd>+</kbd><kbd>&minus;</kbd>Speed</span>
                    <span><kbd>F</kbd>Fullscreen</span>
                </div>
            </div>

            {{-- ================= SPEED HISTORY ================= --}}
            <div class="pb-card">
                <div class="pb-sh-head">
                    <span class="t">Speed History</span>
                    <span class="v" id="pbShSpeed">--</span>
                    <span class="d" id="pbShTime"></span>
                    <div class="pb-seg" id="pbShTabs">
                        <button type="button" class="active" data-view="graph"><i class="fa fa-line-chart"></i> Graph</button>
                        <button type="button" data-view="log"><i class="fa fa-list"></i> Data Log</button>
                    </div>
                </div>
                <div class="pb-chart" id="pbChartWrap"><canvas id="pbChart"></canvas></div>
                <div class="pb-log" id="pbLog">
                    <table>
                        <thead><tr><th>Time</th><th>Speed</th><th>Latitude</th><th>Longitude</th><th>Ignition</th></tr></thead>
                        <tbody id="pbLogBody"></tbody>
                    </table>
                </div>
                <div class="pb-sh-note"><i class="fa fa-info-circle"></i> Click a point on the graph (or a row in the Data Log) to jump to that time.</div>
            </div>
        </div>

        {{-- ================= JOURNEY TIMELINE ================= --}}
        <div class="pb-card pb-tl-card">
            <h4>Journey Timeline</h4>
            <div class="pb-tl-tabs" id="pbTlTabs">
                <button type="button" class="active" data-f="all">All</button>
                <button type="button" data-f="stops">Stops</button>
                @if (!$pbHideGaps)<button type="button" data-f="gaps">GPS Gaps</button>@endif
            </div>
            <div class="pb-tl" id="pbTimeline"><div class="pb-tl-empty">No journey loaded yet.</div></div>
            @if (!$pbHideGaps)<div class="pb-tl-note">* Total KM includes the straight line across a GPS gap when its two ends are 0.2 km or more apart.</div>@endif
        </div>

        {{-- ================= VIDEO EXPORT ================= --}}
        <div class="pb-card pb-vid-card" id="pbVideoCard">
            <h4><i class="fa fa-video-camera"></i> Video Export</h4>
            <div class="pb-vid-grid">
                <div>
                    <label class="pb-label">Range</label>
                    <select id="pbVidRange"><option value="full">Full route</option><option value="current">From current time</option></select>
                </div>
                <div>
                    <label class="pb-label">Quality</label>
                    <select id="pbVidQuality"><option value="4000000">720p</option><option value="8000000" selected>1080p</option></select>
                </div>
                <div>
                    <label class="pb-label">Speed</label>
                    <select id="pbVidSpeed"><option value="2">2x</option><option value="4" selected>4x</option><option value="8">8x</option><option value="16">16x</option></select>
                </div>
            </div>
            <div class="pb-vid-progress" id="pbVidProgress" style="display:none;">
                <div class="pb-vid-row"><span id="pbVidStatus">Recording…</span><b id="pbVidPct">0%</b></div>
                <div class="pb-vid-bar"><i id="pbVidBar"></i></div>
            </div>
            <div class="pb-vid-actions">
                <button type="button" class="pb-go" id="pbVidStart" disabled><i class="fa fa-circle"></i> Record &amp; Download</button>
                <button type="button" class="pb-reset" id="pbVidCancel" style="display:none;">Cancel</button>
            </div>
            <div class="pb-tl-note">Your browser will ask what to share — choose <b>this tab</b>. The map is played and saved as a video (.webm). Works in Chrome / Edge.</div>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function ($) {
    var DATA_URL    = @json(route('playback.data'));
    var ADDRESS_URL = @json(route('address.get'));
    var SPEED_UNIT  = @json($speedUnit);
    var TODAY       = @json($pbToday);
    var TZ_OFFSET   = @json($pbTzOffset);   // shown time - UTC, in seconds

    var MOVE_SPEED = 3;       // above this speed the vehicle is moving
    var GAP_SEC    = 300;     // no data for longer than this = GPS gap (unknown)
    var PARK_SEC   = 300;     // a stop this long or longer = parked
    var MAX_KMH     = 150;    // a step faster than this is a GPS jump: its distance is ignored (same in the Trip report)
    var GAP_MOVE_KM = 0.2;    // a GPS gap whose ends are this far apart counts its straight-line distance (same as the Trip report)
    var MIN_TRIP_KM = 0.25;   // MotoTrack: a "drive" shorter than this between stops is GPS drift while parked, not a journey
    var BASE_RATE  = 20;      // route seconds per real second at 1x
    var PB_HIDE_GAPS = {{ $pbHideGaps ? 'true' : 'false' }};   // MotoTrack: hide GPS-gap / unavailable-data UI from customers

    var map, baseLayers = {}, routeLine, doneLine, gapLines = [], carMarker, markers = [];
    var P = [], SEGS = [], PARKS = [], EVENTS = [], ADDR = {}, tzOffset = 0, deviceName = '';
    var PREV = null;   // MotoTrack: the last point before the period (its step to the first point counts, as in the reports)
    var SERVER_DIST = null;   // MotoTrack: the period's km from the server, measured over EVERY point (same as the reports)
    var t = 0, tStart = 0, tEnd = 0, playing = false, lastFrame = null, rafId = null;
    var heading = 0, doneIdx = -1, lastDoneUpdate = 0, chart = null, chartIdx = [], chartCur = -1, lastChartDraw = 0;

    // ---------- helpers ----------
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function parseYmd(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

    function local(ts) { return new Date((ts + tzOffset) * 1000); }   // read with getUTC*
    function hm(ts) { var d = local(ts); return pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()); }
    function hms(ts) { var d = local(ts); return hm(ts) + ':' + pad(d.getUTCSeconds()); }
    function ampm(ts) { var d = local(ts), h = d.getUTCHours(); return pad(h % 12 || 12) + ':' + pad(d.getUTCMinutes()) + ' ' + (h < 12 ? 'AM' : 'PM'); }
    function dmy(ts) { var d = local(ts); return d.getUTCDate() + ' ' + ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][d.getUTCMonth()] + ' ' + d.getUTCFullYear(); }
    function dur(sec) {
        sec = Math.max(0, Math.round(sec));
        var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60);
        if (h) return h + 'h ' + pad(m) + 'm';
        if (m) return m + 'm';
        return sec + 's';
    }
    function km(v) { return (Math.round(v * 10) / 10).toFixed(1) + ' km'; }
    function hav(a, b) {
        var R = 6371, r = Math.PI / 180, dLat = (b.lat - a.lat) * r, dLng = (b.lng - a.lng) * r;
        var x = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return 2 * R * Math.atan2(Math.sqrt(x), Math.sqrt(1 - x));
    }
    function bearing(a, b) {
        var r = Math.PI / 180, y = Math.sin((b.lng - a.lng) * r) * Math.cos(b.lat * r);
        var x = Math.cos(a.lat * r) * Math.sin(b.lat * r) - Math.sin(a.lat * r) * Math.cos(b.lat * r) * Math.cos((b.lng - a.lng) * r);
        return (Math.atan2(y, x) / r + 360) % 360;
    }
    function notice(msg) { if (window.toastr && toastr.warning) toastr.warning(msg); else window.alert(msg); }

    // ---------- date fields ----------
    function setRow(prefix, d, time) {
        var $r = $('.pb-row[data-prefix=' + prefix + ']');
        $r.find('.pb-d').val(pad(d.getDate()));
        $r.find('.pb-m').val(pad(d.getMonth() + 1));
        var $y = $r.find('.pb-y');
        if (!$y.find('option[value=' + d.getFullYear() + ']').length) $y.append('<option value="' + d.getFullYear() + '">' + d.getFullYear() + '</option>');
        $y.val(d.getFullYear());
        if (time) $r.find('.pb-t').val(time);
    }
    function getRow(prefix) {
        var $r = $('.pb-row[data-prefix=' + prefix + ']');
        var y = +$r.find('.pb-y').val(), m = +$r.find('.pb-m').val(), d = +$r.find('.pb-d').val();
        d = Math.min(d, new Date(y, m, 0).getDate());
        return { date: y + '-' + pad(m) + '-' + pad(d), time: $r.find('.pb-t').val() };
    }
    function setRange(range) {
        var today = parseYmd(TODAY), from = new Date(today), to = new Date(today);
        if (range === 'yesterday') { from.setDate(today.getDate() - 1); to.setDate(today.getDate() - 1); }
        if (range === 'last7') { from.setDate(today.getDate() - 6); }
        setRow('from', from, '00:00');
        setRow('to', to, '23:59');
    }

    // ---------- map ----------
    function initMap() {
        map = L.map('pbMap', { zoomControl: true }).setView([23.8103, 90.4125], 11);
        map.zoomControl.setPosition('bottomleft');
        baseLayers.map = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' });
        // unofficial Google tiles (same URLs as the main map's "Google ... B" layers): Google can block them
        baseLayers.google = L.tileLayer('https://{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', { maxZoom: 19, subdomains: ['mt0', 'mt1', 'mt2', 'mt3'], attribution: '&copy; Google' }).addTo(map);
        baseLayers.hybrid = L.tileLayer('https://{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', { maxZoom: 19, subdomains: ['mt0', 'mt1', 'mt2', 'mt3'], attribution: '&copy; Google' });
        baseLayers.sat = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Tiles &copy; Esri' });
        $(window).on('resize', function () { setTimeout(function () { map.invalidateSize(); }, 260); });
    }

    function carIcon() {
        return L.divIcon({ className: 'pb-car', iconSize: [34, 34], iconAnchor: [17, 17],
            html: '<div class="pb-car-in"><svg viewBox="0 0 34 34"><circle cx="17" cy="17" r="15" fill="#e11d2e" stroke="#fff" stroke-width="2.5"/><path d="M17 7 L24 24 L17 20 L10 24 Z" fill="#fff"/></svg></div>' });
    }
    function mkIcon(color, text) {
        return L.divIcon({ className: '', iconSize: [26, 26], iconAnchor: [13, 13], html: '<div class="pb-mk" style="background:' + color + '">' + (text || '') + '</div>' });
    }

    function clearMap() {
        // stop playing without drawing: the old journey may be only half built
        playing = false;
        if (rafId) cancelAnimationFrame(rafId); rafId = null;
        $('#pbPlayIcon').removeClass('fa-pause').addClass('fa-play');
        [routeLine, doneLine, carMarker].concat(gapLines, markers).forEach(function (l) { if (l) map.removeLayer(l); });
        routeLine = doneLine = carMarker = null; gapLines = []; markers = [];
        P = []; SEGS = []; PARKS = []; EVENTS = []; ADDR = {}; doneIdx = -1; addrRun++; PREV = null; SERVER_DIST = null;
        if (chart) { chart.destroy(); chart = null; }
        $('#pbSlider, #pbPlay, #pbBack, #pbFwd, #pbPrint, #pbPdf, #pbCsv, #pbVideoBtn, #pbVidStart').prop('disabled', true);
        $('#pbScaleBar, #pbTicks, #pbLogBody').empty();
        $('#pbTimeline').html('<div class="pb-tl-empty">No journey loaded yet.</div>');
        $('#pbBanner').hide(); $('#pbBubble').hide();
        $('#stDist,#stDrive,#stStop,#stPark,#stGap,#stAvg,#stMax').text('--');
        $('#pbClock').text('--:--'); $('#pbClockDate').html('&nbsp;'); $('#pbNowStatus').text('-');
        $('#pbShSpeed').text('--'); $('#pbShTime').text('');
    }

    // ---------- load ----------
    function localToTs(dateStr, timeStr, sec) {   // local date/time -> server timestamp
        var p = dateStr.split('-'), q = timeStr.split(':');
        return Date.UTC(+p[0], +p[1] - 1, +p[2], +q[0], +q[1], sec || 0) / 1000 - TZ_OFFSET;
    }

    function load() {
        var deviceId = $('#pbDevice').val();
        if (!deviceId) { notice('Please select a vehicle.'); return; }

        var from = getRow('from'), to = getRow('to');
        clearMap();
        $('#pbLoad').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Loading…');
        $('#pbEmpty').show().find('div').text('Loading route…');

        $.ajax({ url: DATA_URL, dataType: 'json', headers: { Accept: 'application/json' },
                 data: { device_id: deviceId, from_date: from.date, from_time: from.time, to_date: to.date, to_time: to.time, limit: 20000 } })
            .done(function (res) { build(res, from, to); })
            .fail(function (xhr) {
                var msg = 'Could not load playback.', r = xhr.responseJSON;
                if (r && r.errors) { var k = Object.keys(r.errors)[0]; msg = [].concat(r.errors[k])[0]; }
                else if (r && r.message) msg = r.message;
                $('#pbEmpty').show().find('div').text(msg);
            })
            .always(function () { $('#pbLoad').prop('disabled', false).html('<i class="fa fa-play"></i> Show Playback'); });
    }

    function build(res, from, to) {
        deviceName = res.device ? res.device.name : '';
        var fromTs = localToTs(from.date, from.time, 0), toTs = localToTs(to.date, to.time, 59);
        PREV = null;
        // a long period comes as every n-th point only, so the total km is taken from the server (all points)
        SERVER_DIST = (res.distance && isFinite(parseFloat(res.distance.km))) ? { km: parseFloat(res.distance.km), gap: parseFloat(res.distance.gap_km) || 0 } : null;
        if (res.previous && res.previous.timestamp && !isNaN(parseFloat(res.previous.lat)) && !isNaN(parseFloat(res.previous.lng))) {
            PREV = { ts: +res.previous.timestamp, lat: parseFloat(res.previous.lat), lng: parseFloat(res.previous.lng), speed: +res.previous.speed || 0 };
        }
        tzOffset = TZ_OFFSET;

        P = [];
        (res.points || []).forEach(function (p) {
            var lat = parseFloat(p.lat), lng = parseFloat(p.lng);
            if (isNaN(lat) || isNaN(lng) || !p.timestamp) return;
            var raw = String(p.raw_time || '');
            // safety check: only the selected start .. end, both included
            if (+p.timestamp < fromTs || +p.timestamp > toTs) return;
            P.push({ ts: +p.timestamp, lat: lat, lng: lng, speed: +p.speed || 0, ign: p.ignition, raw: raw });
        });

        // MotoTrack: drop isolated out-and-back fake GPS teleports (e.g. parked/stale jumps >= 1 km that snap back)
        if (P.length >= 3) {
            var cleanP = [];
            for (var pi = 0; pi < P.length; pi++) {
                var curP = P[pi];
                if (pi > 0 && pi + 1 < P.length && cleanP.length > 0) {
                    var prevP = cleanP[cleanP.length - 1], nextP = P[pi + 1];
                    var ab = hav(prevP, curP), bc = hav(curP, nextP), ac = hav(prevP, nextP);
                    var dtTotal = nextP.ts - prevP.ts;
                    var dtBc = Math.max(1, nextP.ts - curP.ts);
                    var bcKmh = bc / (dtBc / 3600);
                    if (ab >= 1.0 && bc >= 1.0 && (ac <= 0.3 || ac < (ab + bc) * 0.05) && (curP.speed <= MOVE_SPEED || bcKmh > MAX_KMH) && dtTotal <= 7200) {
                        continue;
                    }
                }
                cleanP.push(curP);
            }
            P = cleanP;
        }

        if (P.length < 2) {
            if (P.length) {
                $('#pbEmpty').show().find('div').text('Only one position in this period — nothing to play.');
            } else {
                var last = $('#pbDevice option:selected').data('last');
                $('#pbEmpty').show().find('div').html('No positions found for this period.' +
                    (last ? '<br><small>Last data from this vehicle: ' + esc(last) + '</small><br><button type="button" class="pb-lastbtn" data-day="' + esc(String(last).slice(0, 10)) + '">Show that day</button>' : ''));
            }
            if (P.length) map.setView([P[0].lat, P[0].lng], 15);
            return;
        }
        $('#pbEmpty').hide();

        // local time offset from the server's formatted time

        tStart = P[0].ts; tEnd = P[P.length - 1].ts;
        analyse();
        drawRoute();
        drawScale();
        drawTimeline();
        drawChart();
        drawLog();

        if (res.truncated) notice('Showing the first ' + res.limit + ' of ' + res.total + ' positions. Choose a shorter period to see the rest.');

        $('#pbSlider, #pbPlay, #pbBack, #pbFwd, #pbPrint, #pbPdf, #pbCsv, #pbVideoBtn, #pbVidStart').prop('disabled', false);
        $('#pbBubble').show();
        seek(tStart);   // show the history only; playback starts when the user presses Play
    }

    // ---------- analysis: segments, stats, events ----------
    function analyse() {
        var raw = [], dist = 0, gapDist = 0, drive = 0, stop = 0, park = 0, gap = 0, max = 0;

        for (var i = 1; i < P.length; i++) {
            var a = P[i - 1], b = P[i], dt = b.ts - a.ts, type;
            max = Math.max(max, a.speed, b.speed);
            if (dt > GAP_SEC) type = 'gap';
            else if (a.speed > MOVE_SPEED || b.speed > MOVE_SPEED) type = 'drive';
            else type = 'stop';
            // MotoTrack: the data comes back at the same place. With the ignition off before it, that is parking
            // (parked trackers stop sending GPS positions); otherwise it stays a gap, shown with its address.
            var near = type === 'gap' && hav(a, b) < GAP_MOVE_KM;
            if (near && a.ign === false) { type = 'park'; near = false; }
            var d = type === 'drive' ? hav(a, b) : 0;
            if (type === 'gap') { d = hav(a, b); if (d < GAP_MOVE_KM) d = 0; }   // moved while GPS was missing
            if (dt > 0 && hav(a, b) / (dt / 3600) > MAX_KMH) d = 0;              // GPS jump, not real movement
            var last = raw[raw.length - 1];
            if (last && last.type === type && last.near === near) { last.to = b.ts; last.i1 = i; last.dist += d; }
            else raw.push({ type: type, near: near, from: a.ts, to: b.ts, i0: i - 1, i1: i, dist: d });
        }

        // long stops = parked
        raw.forEach(function (s) { if (s.type === 'stop' && s.to - s.from >= PARK_SEC) s.type = 'park'; });

        // merge neighbours that ended up with the same type
        SEGS = [];
        raw.forEach(function (s) {
            var last = SEGS[SEGS.length - 1];
            if (last && last.type === s.type && last.near === s.near) { last.to = s.to; last.i1 = s.i1; last.dist += s.dist; }
            else SEGS.push($.extend({}, s));
        });

        // MotoTrack: the segments add raw straight lines (GPS zig-zag included), the server total is filtered.
        // Scale the segments down to the server total so the timeline trips agree with "Total KM", and drift
        // inside a yard (under MIN_TRIP_KM after scaling) is parking, not a trip.
        var rawSum = 0;
        SEGS.forEach(function (s) { if (s.type === 'drive' || s.type === 'gap') rawSum += s.dist; });
        if (SERVER_DIST && rawSum > SERVER_DIST.km) {
            var scale = SERVER_DIST.km / rawSum;
            SEGS.forEach(function (s) { s.dist *= scale; });
        }

        SEGS.forEach(function (s) {
            var len = s.to - s.from;
            if (s.type === 'drive') { drive += len; dist += s.dist; }
            else if (s.type === 'stop') stop += len;
            else if (s.type === 'park') park += len;
            else { gap += len; gapDist += s.dist; }
        });

        // MotoTrack: the first point is measured from the last point before the period, the same as the reports
        // and the app (Tobuli\Services\TrackDistance): a drive while the tracker was offline counts on the day it came back
        if (PREV && P.length && PREV.ts < P[0].ts) {
            var pa = PREV, pb = P[0], pdt = pb.ts - pa.ts, ph = hav(pa, pb);
            if (!(pdt > 0 && ph / (pdt / 3600) > MAX_KMH)) {
                if (pdt > GAP_SEC) { if (ph >= GAP_MOVE_KM) gapDist += ph; }
                else if (pa.speed > MOVE_SPEED || pb.speed > MOVE_SPEED) dist += ph;
            }
        }

        // MotoTrack: the server's km (every point, the same number as the reports and the app) when it sent one
        if (SERVER_DIST) { dist = Math.max(0, SERVER_DIST.km - SERVER_DIST.gap); gapDist = SERVER_DIST.gap; }

        $('#stDist').text(km(dist + gapDist));
        $('#stDist').closest('.pb-stat').attr('title', 'Driving: ' + km(dist) + (PB_HIDE_GAPS ? '' : ' | GPS gaps: ' + km(gapDist)));
        $('#stDistNote').text(PB_HIDE_GAPS ? 'Total distance' : (gapDist > 0 ? 'Incl. ' + km(gapDist) + ' in GPS gaps' : 'Includes GPS gaps'));
        $('#stDrive').text(dur(drive));
        $('#stStop').text(dur(stop + park));
        $('#stPark').text(dur(park));
        $('#stGap').text(dur(gap));
        $('#stAvg').text(drive > 0 ? (Math.round(dist / (drive / 3600) * 10) / 10) + ' ' + SPEED_UNIT : '--');
        $('#stMax').text(Math.round(max) + ' ' + SPEED_UNIT);

        if (gap > 0 && !PB_HIDE_GAPS) {
            $('#pbBannerText').text('Incomplete GPS data: ' + dur(gap) + ' unknown. Total KM includes ' + km(gapDist) + ' measured straight across the gaps; speed uses recorded data only.');
            $('#pbBanner').css('display', 'flex');
        }

        // ---- events for the timeline ----
        // MotoTrack: a parked tracker keeps sending points a few minutes apart, so one long parking comes out as
        // many park / short-stop pieces (and GPS drift can look like a tiny drive). Each piece used to add a false
        // "Journey resumed" with 0.0 km. Here the pieces are first joined into real parking and real driving.
        EVENTS = [];
        var BLOCKS = [];
        SEGS.forEach(function (s) {
            var still = s.type === 'stop' || s.type === 'park' || (s.type === 'gap' && s.near) ||
                        (s.type === 'drive' && s.dist < MIN_TRIP_KM);
            var last = BLOCKS[BLOCKS.length - 1];
            if (last && last.still === still) { last.to = s.to; last.i1 = s.i1; last.segs.push(s); }
            else BLOCKS.push({ still: still, from: s.from, to: s.to, i0: s.i0, i1: s.i1, segs: [s] });
        });
        // a still block is parking when it is long enough (or holds a parking); a short one is a halt inside a drive
        BLOCKS.forEach(function (b) {
            b.park = b.still && (b.to - b.from >= PARK_SEC || b.segs.some(function (s) { return s.type === 'park'; }));
        });
        var JB = [];   // driving blocks merged with the short halts between them
        BLOCKS.forEach(function (b) {
            var last = JB[JB.length - 1];
            if (last && !last.park && !b.park) { last.to = b.to; last.i1 = b.i1; last.segs = last.segs.concat(b.segs); }
            else JB.push({ park: b.park, from: b.from, to: b.to, i0: b.i0, i1: b.i1, segs: b.segs.slice() });
        });
        PARKS = JB.filter(function (b) { return b.park; });

        var since = 0, firstPark = true, started = false;
        function gapEvents(b) {
            if (PB_HIDE_GAPS) return;
            b.segs.forEach(function (s) {
                if (s.type !== 'gap') return;
                EVENTS.push({ kind: 'gap', ts: s.from, to: s.to, i: s.i0, near: s.near,
                              title: s.near ? 'No GPS data' : 'GPS data unavailable',
                              extra: hm(s.from) + ' – ' + hm(s.to) + (s.near ? ' · Same place before and after' : ' · Route unknown') });
            });
        }
        JB.forEach(function (b, idx) {
            if (b.park) {
                var len = dur(b.to - b.from);
                if (!started) {
                    // parked from the start of the period until the first drive (or the whole period)
                    EVENTS.push({ kind: 'park', ts: b.from, to: b.to, i: b.i0, title: 'Parked • ' + len,
                                  extra: idx === JB.length - 1 ? 'No driving in this period' : '' });
                } else if (idx === JB.length - 1) {
                    // the last drive ended here and the vehicle is still parked
                    EVENTS.push({ kind: 'end', ts: b.from, i: b.i0, title: 'Trip completed',
                                  extra: (firstPark ? 'Total: ' : 'Since last parking: ') + km(since) + ' · Parked ' + len });
                } else {
                    EVENTS.push({ kind: 'park', ts: b.from, to: b.to, i: b.i0, title: 'Parked • ' + len,
                                  extra: (firstPark ? 'From trip start: ' : 'Since last parking: ') + km(since) });
                    firstPark = false; since = 0;
                }
                gapEvents(b);
                return;
            }
            // the departure time is the first moving point, not the last parked point before it
            var k0 = b.i0;
            while (k0 < b.i1 && P[k0].speed <= MOVE_SPEED) k0++;
            if (P[k0].speed <= MOVE_SPEED) k0 = b.i0;
            EVENTS.push({ kind: started ? 'resume' : 'start', ts: P[k0].ts, i: k0, title: started ? 'Journey resumed' : 'Trip started' });
            started = true;
            b.segs.forEach(function (s) { if ((s.type === 'drive' && s.dist >= MIN_TRIP_KM) || s.type === 'gap') since += s.dist; });
            gapEvents(b);
            if (idx === JB.length - 1) {
                EVENTS.push({ kind: 'end', ts: tEnd, i: P.length - 1, title: 'Trip completed', extra: (firstPark ? 'Total: ' : 'Since last parking: ') + km(since) });
            }
        });
        EVENTS.sort(function (a, b) { return a.ts - b.ts; });
    }

    // ---------- route on the map ----------
    // MotoTrack: break route / travelled polylines on GPS gaps (> GAP_SEC) or impossible GPS jumps (> MAX_KMH)
    // so Playback never draws fake straight red lines across the map.
    function isLineBreak(a, b) {
        if (!a || !b) return false;
        var dt = b.ts - a.ts;
        if (dt > GAP_SEC) return true;
        var d = hav(a, b);
        if (dt <= 0) return d > 0.05;
        return (d / (dt / 3600)) > MAX_KMH;
    }

    function drawRoute() {
        var parts = [[]], i;
        for (i = 0; i < P.length; i++) {
            if (i > 0 && isLineBreak(P[i - 1], P[i])) parts.push([]);
            parts[parts.length - 1].push([P[i].lat, P[i].lng]);
        }
        routeLine = L.polyline(parts, { color: '#f3a4ab', weight: 5, opacity: .9 }).addTo(map);
        doneLine  = L.polyline([], { color: '#e11d2e', weight: 5, opacity: .95 }).addTo(map);

        SEGS.forEach(function (s) {
            if (PB_HIDE_GAPS || s.type !== 'gap') return;
            gapLines.push(L.polyline([[P[s.i0].lat, P[s.i0].lng], [P[s.i1].lat, P[s.i1].lng]], { color: '#6b7280', weight: 4, dashArray: '6 8', opacity: .9 })
                .bindTooltip((s.near ? 'No GPS data' : 'Route unknown') + '<br>' + hm(s.from) + ' – ' + hm(s.to)).addTo(map));
        });

        // history markers: start, parked, idle, stopped, end — each with its details
        function addPoint(kind, i, from, to) {
            var cfg = {
                start: ['#16a34a', '<i class="fa fa-flag"></i>', 'Trip Start'],
                end:   ['#e11d2e', '<i class="fa fa-flag-checkered"></i>', 'Trip End'],
                park:  ['#f97316', 'P', 'Parked'],
                idle:  ['#eab308', '<i class="fa fa-hourglass-half"></i>', 'Idle (engine on)'],
                stop:  ['#f59e0b', '<i class="fa fa-pause"></i>', 'Stopped']
            }[kind];
            var p = P[i];
            var m = L.marker([p.lat, p.lng], { icon: mkIcon(cfg[0], cfg[1]), title: cfg[2],
                zIndexOffset: kind === 'start' || kind === 'end' ? 600 : (kind === 'park' ? 500 : 400) }).addTo(map);
            m.bindPopup(function () {
                var ev = null;
                EVENTS.forEach(function (x) { if (x.i === i && x.address) ev = x; });
                if (!ev && ADDR[i]) ev = { address: ADDR[i] };
                var rows = [];
                if (kind === 'start') rows.push(['Start time', dmy(from) + ', ' + ampm(from)]);
                else if (kind === 'end') rows.push(['End time', dmy(from) + ', ' + ampm(from)]);
                else {
                    rows.push(['Arrival', ampm(from)]);
                    rows.push(['Departure', ampm(to)]);
                    rows.push(['Duration', dur(to - from)]);
                }
                rows.push(['Speed', (kind === 'start' || kind === 'end' ? Math.round(p.speed) : 0) + ' ' + SPEED_UNIT]);
                if (p.ign === true || p.ign === false) rows.push(['Ignition', p.ign ? 'On' : 'Off']);
                return '<div class="pb-pop">' +
                    '<div class="pb-pop-h"><i style="background:' + cfg[0] + '">' + cfg[1] + '</i>' + esc(cfg[2]) + '</div>' +
                    '<div class="pb-pop-addr"><i class="fa fa-map-marker"></i><span class="pb-addr" data-i="' + i + '">' +
                        esc(ev ? ev.address : (p.lat.toFixed(5) + ', ' + p.lng.toFixed(5))) + '</span></div>' +
                    rows.map(function (r) { return '<div class="pb-pop-row"><span>' + r[0] + '</span><b>' + esc(r[1]) + '</b></div>'; }).join('') +
                    '<a class="pb-play-from" data-ts="' + from + '"><i class="fa fa-play"></i> Play from here</a>' +
                    '</div>';
            }, { className: 'pb-popup', maxWidth: 280, minWidth: 260 });
            // idle / stopped points are not in the address queue: look the address up when opened
            m.on('popupopen', function () {
                var known = ADDR[i] !== undefined;
                EVENTS.forEach(function (x) { if (x.i === i && x.address) known = true; });
                if (known) return;
                ADDR[i] = '';
                $.ajax({ url: ADDRESS_URL, data: { lat: p.lat, lon: p.lng }, dataType: 'text' }).done(function (txt) {
                    var a = String(txt || '').trim().replace(/^"|"$/g, '');
                    if (a && a.charAt(0) !== '{' && a.charAt(0) !== '<') { ADDR[i] = a; $('.pb-addr[data-i="' + i + '"]').text(a); }
                });
            });
            markers.push(m);
        }

        addPoint('start', 0, P[0].ts, P[0].ts);
        SEGS.forEach(function (s) {
            if (s.type === 'park') { addPoint('park', s.i0, s.from, s.to); return; }
            if (s.type !== 'stop' || s.to - s.from < 60) return;   // ignore very short halts (traffic etc.)
            var on = 0, off = 0;
            for (var k = s.i0; k <= s.i1; k++) { if (P[k].ign === true) on++; else if (P[k].ign === false) off++; }
            addPoint(on > off ? 'idle' : 'stop', s.i0, s.from, s.to);
        });
        addPoint('end', P.length - 1, tEnd, tEnd);

        carMarker = L.marker([P[0].lat, P[0].lng], { icon: carIcon(), zIndexOffset: 1000 }).addTo(map);
        fitRoute();
    }

    function fitRoute() { if (routeLine) map.fitBounds(routeLine.getBounds(), { padding: [50, 50] }); }

    // ---------- time scale ----------
    function pct(ts) { return tEnd > tStart ? (ts - tStart) / (tEnd - tStart) * 100 : 0; }

    function drawScale() {
        var $bar = $('#pbScaleBar').empty();
        SEGS.forEach(function (s) {
            $('<i>').addClass('s-' + s.type).css({ left: pct(s.from) + '%', width: Math.max(0.2, pct(s.to) - pct(s.from)) + '%' })
                .attr('title', ({ drive: 'Driving', stop: 'Stop', park: 'Parked', gap: 'No GPS data' })[s.type] + ' ' + hm(s.from) + ' – ' + hm(s.to))
                .appendTo($bar);
        });

        var span = tEnd - tStart, steps = [900, 1800, 3600, 7200, 10800, 21600, 43200, 86400], step = 86400;
        for (var k = 0; k < steps.length; k++) { if (span / steps[k] <= 7) { step = steps[k]; break; } }
        var multi = span > 86400;
        var $t = $('#pbTicks').empty();
        $('<span>').css('left', '0%').text(multi ? dmy(tStart).slice(0, 6) + ' ' + hm(tStart) : hm(tStart)).appendTo($t);
        var first = Math.ceil((tStart + tzOffset) / step) * step - tzOffset;
        for (var x = first; x < tEnd - step * 0.4; x += step) {
            if (x - tStart < step * 0.4) continue;
            $('<span>').css('left', pct(x) + '%').text(multi && step >= 86400 ? dmy(x).slice(0, 6) : hm(x)).appendTo($t);
        }
        $('<span>').css('left', '100%').text(hm(tEnd)).appendTo($t);
    }

    // ---------- timeline ----------
    var ICON = {
        start:  ['#16a34a', '<i class="fa fa-car"></i>'],
        resume: ['#2f7bd1', '<i class="fa fa-car"></i>'],
        park:   ['#f97316', 'P'],
        gap:    ['#9ca3af', '<i class="fa fa-question"></i>'],
        end:    ['#e11d2e', '<i class="fa fa-flag-checkered"></i>']
    };

    function drawTimeline() {
        var filter = $('#pbTlTabs .active').data('f');
        var multi = tEnd - tStart > 86400;
        var html = EVENTS.filter(function (e) {
            if (filter === 'stops') return e.kind === 'park' || e.kind === 'start' || e.kind === 'end';
            if (filter === 'gaps') return e.kind === 'gap';
            return true;
        }).map(function (e) {
            var ic = ICON[e.kind];
            var place = e.kind === 'gap' && !e.near ? '' : '<span class="pb-addr" data-i="' + e.i + '">' + esc(e.address || (P[e.i].lat.toFixed(5) + ', ' + P[e.i].lng.toFixed(5))) + '</span>';
            return '<div class="pb-ev" data-ts="' + e.ts + '">' +
                '<div class="tm">' + (multi ? dmy(e.ts).slice(0, 6) + '<br>' : '') + ampm(e.ts) + '</div>' +
                '<div><div class="dot" style="background:' + ic[0] + '"></div></div>' +
                '<div class="ic" style="background:' + ic[0] + '">' + ic[1] + '</div>' +
                '<div class="tx"><b>' + esc(e.title) + '</b>' + place + (e.extra ? '<span class="hl">' + esc(e.extra) + '</span>' : '') + '</div></div>';
        }).join('');
        $('#pbTimeline').html(html || '<div class="pb-tl-empty">Nothing to show.</div>');
    }

    // addresses for every timeline entry that shows a place: one request after another, and one per place only
    // (a vehicle comes back to the same places, so they are looked up once)
    var ADDR_MAX = 100;                 // lookups per journey
    var addrCache = {}, addrRun = 0;    // addrRun: a newer journey stops the older lookups
    function loadAddresses() {
        var run = ++addrRun, places = {}, todo = [], asked = 0;
        EVENTS.forEach(function (e) {
            if (e.kind === 'gap' && !e.near) return;
            var p = P[e.i], key = p.lat.toFixed(4) + ',' + p.lng.toFixed(4);   // about 11 m
            if (!places[key]) { places[key] = { key: key, lat: p.lat, lng: p.lng, events: [] }; todo.push(places[key]); }
            places[key].events.push(e);
        });
        function show(place, a) {
            place.events.forEach(function (x) { x.address = a; $('.pb-addr[data-i="' + x.i + '"]').text(a); });
        }
        (function next() {
            if (run !== addrRun) return;
            var place = todo.shift();
            if (!place) return;
            if (addrCache[place.key]) { show(place, addrCache[place.key]); next(); return; }
            if (asked >= ADDR_MAX) { next(); return; }
            asked++;
            $.ajax({ url: ADDRESS_URL, data: { lat: place.lat, lon: place.lng }, dataType: 'text' })
                .done(function (txt) {
                    var a = String(txt || '').trim().replace(/^"|"$/g, '');
                    if (run === addrRun && a && a.charAt(0) !== '{' && a.charAt(0) !== '<') {
                        addrCache[place.key] = a;
                        show(place, a);
                    }
                })
                .always(next);
        })();
    }

    // ---------- speed chart ----------
    var cursorPlugin = {
        id: 'pbCursor',
        afterDatasetsDraw: function (c) {
            if (chartCur < 0) return;
            var meta = c.getDatasetMeta(0), el = meta.data[chartCur];
            if (!el) return;
            var ctx = c.ctx, x = el.x, area = c.chartArea;
            ctx.save();
            ctx.strokeStyle = '#e11d2e'; ctx.lineWidth = 2;
            ctx.beginPath(); ctx.moveTo(x, area.top); ctx.lineTo(x, area.bottom); ctx.stroke();
            ctx.fillStyle = '#e11d2e'; ctx.beginPath(); ctx.arc(x, el.y, 5, 0, Math.PI * 2); ctx.fill();
            ctx.restore();
        }
    };

    function drawChart() {
        var step = Math.max(1, Math.ceil(P.length / 2000)), labels = [], data = [];
        chartIdx = [];
        for (var i = 0; i < P.length; i += step) {
            if (i > 0 && P[i].ts - P[i - step].ts > GAP_SEC) { labels.push(''); data.push(null); chartIdx.push(i); }
            labels.push(hm(P[i].ts)); data.push(P[i].speed); chartIdx.push(i);
        }

        function make() {
            chart = new Chart(document.getElementById('pbChart').getContext('2d'), {
                type: 'line',
                data: { labels: labels, datasets: [{ data: data, borderColor: '#e11d2e', backgroundColor: 'rgba(225,29,46,.08)', fill: true, borderWidth: 1.6, pointRadius: 0, tension: .25, spanGaps: false }] },
                options: {
                    responsive: true, maintainAspectRatio: false, animation: false,
                    interaction: { intersect: false, mode: 'index' },
                    plugins: { legend: { display: false },
                               tooltip: { callbacks: { label: function (c) { return c.parsed.y + ' ' + SPEED_UNIT; } } } },
                    scales: {
                        x: { ticks: { maxTicksLimit: 12, font: { size: 11 } }, grid: { color: '#f1f3f6' } },
                        y: { beginAtZero: true, title: { display: true, text: 'Speed (' + SPEED_UNIT + ')' }, grid: { color: '#f1f3f6' } }
                    },
                    onClick: function (evt, els, c) {
                        var pts = c.getElementsAtEventForMode(evt, 'index', { intersect: false }, false);
                        if (pts.length) { var i = chartIdx[pts[0].index]; if (P[i]) seek(P[i].ts); }
                    }
                },
                plugins: [cursorPlugin]
            });
        }

        if (typeof Chart === 'undefined') {
            var sc = document.createElement('script');
            sc.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js';
            sc.onload = make;
            document.head.appendChild(sc);
        } else make();
    }

    function drawLog() {
        var rows = [], limit = Math.min(P.length, 3000);
        for (var i = 0; i < limit; i++) {
            var p = P[i];
            rows.push('<tr data-i="' + i + '"><td>' + (tEnd - tStart > 86400 ? dmy(p.ts).slice(0, 6) + ' ' : '') + hms(p.ts) + '</td><td>' + p.speed + ' ' + esc(SPEED_UNIT) +
                '</td><td>' + p.lat.toFixed(6) + '</td><td>' + p.lng.toFixed(6) + '</td><td>' + (p.ign === true ? 'On' : (p.ign === false ? 'Off' : '-')) + '</td></tr>');
        }
        if (P.length > limit) rows.push('<tr><td colspan="5" style="color:#6b7280;">First ' + limit + ' of ' + P.length + ' points shown — use Export CSV for all.</td></tr>');
        $('#pbLogBody').html(rows.join(''));
    }

    // ---------- playback ----------
    function idxAt(ts) {
        var lo = 0, hi = P.length - 1;
        if (ts <= P[0].ts) return 0;
        if (ts >= P[hi].ts) return hi;
        while (lo < hi - 1) { var mid = (lo + hi) >> 1; if (P[mid].ts <= ts) lo = mid; else hi = mid; }
        return lo;
    }
    function segAt(ts) {
        for (var k = 0; k < SEGS.length; k++) if (ts >= SEGS[k].from && ts < SEGS[k].to) return SEGS[k];
        return SEGS[SEGS.length - 1];
    }
    var STATUS = { drive: 'Moving', stop: 'Idle', park: 'Parked', gap: 'Offline' };

    // MotoTrack: true only when a journey has been fully drawn (car marker and route exist). A period with one point,
    // or a load that stopped halfway, leaves P filled without a car marker: drawing then crashed and blocked the next load.
    function canDraw() {
        return !!(carMarker && doneLine && P.length >= 2);
    }

    function render() {
        if (!canDraw()) return;
        var i = idxAt(t), a = P[i], b = P[Math.min(i + 1, P.length - 1)], pos;
        var span = b.ts - a.ts;
        var brokenStep = isLineBreak(a, b);
        if (span > 0 && !brokenStep) {
            var f = (t - a.ts) / span;
            pos = [a.lat + (b.lat - a.lat) * f, a.lng + (b.lng - a.lng) * f];
        } else pos = [a.lat, a.lng];

        if (!brokenStep && (a.lat !== b.lat || a.lng !== b.lng)) heading = bearing(a, b);
        carMarker.setLatLng(pos);
        var el = (carMarker.getElement && carMarker.getElement()) || carMarker._icon;
        if (el) { var inner = el.querySelector('.pb-car-in'); if (inner) inner.style.transform = 'rotate(' + heading + 'deg)'; }

        // travelled line (throttled) — split at gaps & jumps just like routeLine so no red straight line is drawn
        var now = Date.now();
        if (i !== doneIdx && (now - lastDoneUpdate > 120 || !playing)) {
            var doneParts = [[]];
            for (var k = 0; k <= i; k++) {
                if (k > 0 && isLineBreak(P[k - 1], P[k])) doneParts.push([]);
                doneParts[doneParts.length - 1].push([P[k].lat, P[k].lng]);
            }
            if (!brokenStep) {
                doneParts[doneParts.length - 1].push(pos);
            }
            doneLine.setLatLngs(doneParts);
            doneIdx = i; lastDoneUpdate = now;
        }

        if ($('#pbFollow').is(':checked') && !map.getBounds().pad(-0.25).contains(pos)) map.panTo(pos, { animate: true, duration: .4 });

        var seg = segAt(t), speedNow = (span > GAP_SEC || !seg || seg.type !== 'drive') ? a.speed : Math.round(a.speed + (b.speed - a.speed) * Math.max(0, Math.min(1, (t - a.ts) / (span || 1))));
        $('#pbNowStatus').text(seg ? STATUS[seg.type] : '-');
        $('#pbClock').text(ampm(Math.floor(t)));
        $('#pbClockDate').text(dmy(t));
        $('#pbShSpeed').text(speedNow + ' ' + SPEED_UNIT);
        $('#pbShTime').text(dmy(t) + ' · ' + hms(Math.floor(t)));

        var pc = pct(t);
        $('#pbSlider').val(Math.round(pc * 10));
        $('#pbBubble').css('left', pc + '%').text(hm(t));

        // chart cursor (throttled)
        if (chart && (now - lastChartDraw > 200 || !playing)) {
            var ci = 0;
            for (var c = 0; c < chartIdx.length; c++) { if (chartIdx[c] <= i) ci = c; else break; }
            if (ci !== chartCur) { chartCur = ci; chart.draw(); }
            lastChartDraw = now;
        }

        // data log highlight (when visible)
        if ($('#pbLog').is(':visible') && !playing) {
            $('#pbLogBody tr.cur').removeClass('cur');
            var $r = $('#pbLogBody tr[data-i="' + i + '"]').addClass('cur');
            if ($r.length) $r[0].scrollIntoView({ block: 'nearest' });
        }
    }

    function seek(ts) {
        t = Math.max(tStart, Math.min(tEnd, ts));
        doneIdx = -1;
        render();
    }

    function frame(now) {
        if (!playing) return;
        if (lastFrame == null) lastFrame = now;
        var dt = (now - lastFrame) / 1000; lastFrame = now;
        t += dt * BASE_RATE * parseFloat($('#pbRate').val());

        if ($('#pbSkip').is(':checked')) {
            var s = segAt(t);
            if (s && (s.type === 'park' || s.type === 'gap') && t < s.to) { t = s.to; doneIdx = -1; }
            // MotoTrack: also skip a whole parking, including the short stops it is made of
            PARKS.forEach(function (b) { if (t >= b.from && t < b.to) { t = b.to; doneIdx = -1; } });
        }

        if (t >= tEnd) { t = tEnd; render(); pause(); if (onPlaybackEnd) onPlaybackEnd(); return; }
        if (rec) updateVideoProgress();
        render();
        rafId = requestAnimationFrame(frame);
    }

    function play() {
        if (!canDraw() || playing) return;
        if (t >= tEnd) seek(tStart);
        playing = true; lastFrame = null;
        $('#pbPlayIcon').removeClass('fa-play').addClass('fa-pause');
        rafId = requestAnimationFrame(frame);
    }
    function pause() {
        playing = false;
        if (rafId) cancelAnimationFrame(rafId); rafId = null;
        $('#pbPlayIcon').removeClass('fa-pause').addClass('fa-play');
        render();   // draws nothing when no journey is drawn (see canDraw)
    }
    function changeRate(dir) {
        var $r = $('#pbRate'), opts = $r.find('option'), i = opts.index($r.find('option:selected'));
        i = Math.max(0, Math.min(opts.length - 1, i + dir));
        $r.val(opts.eq(i).val());
    }
    function toggleFs() {
        var el = document.getElementById('pbMapCard');
        if (document.fullscreenElement) document.exitFullscreen();
        else if (el.requestFullscreen) el.requestFullscreen();
        setTimeout(function () { map.invalidateSize(); }, 300);
    }

    // ---------- video export (screen capture of this tab, cropped to the map) ----------
    var rec = null, onPlaybackEnd = null;

    function updateVideoProgress() {
        if (!rec) return;
        var p = Math.max(0, Math.min(100, Math.round((t - rec.from) / Math.max(1, tEnd - rec.from) * 100)));
        $('#pbVidPct').text(p + '%'); $('#pbVidBar').css('width', p + '%');
    }

    function finishVideo(save) {
        if (!rec) return;
        var r = rec; rec = null; onPlaybackEnd = null;
        $('#pb').removeClass('pb-recording');
        if (r.prevRate) $('#pbRate').val(r.prevRate);
        $('#pbSkip').prop('checked', r.prevSkip);
        r.recorder._save = save;
        if (!save) pause();
        try { if (r.recorder.state !== 'inactive') r.recorder.stop(); } catch (e) {}
        r.stream.getTracks().forEach(function (tr) { tr.stop(); });
        $('#pbVidCancel').hide(); $('#pbVidStart, #pbVideoBtn').prop('disabled', false);
        $('#pbVidStatus').text(save ? 'Saving video…' : 'Cancelled');
        if (!save) setTimeout(function () { $('#pbVidProgress').hide(); }, 1500);
    }

    // Crop the captured tab to one element. Resolves true only when the crop is really applied,
    // so the recording can never silently fall back to the whole screen.
    function cropToElement(track, el) {
        var regionCrop = function () {
            if (window.CropTarget && CropTarget.fromElement && track.cropTo) {
                return CropTarget.fromElement(el)
                    .then(function (ct) { return track.cropTo(ct); })
                    .then(function () { return true; }, function () { return false; });
            }
            return Promise.resolve(false);
        };

        // Region Capture (Chrome / Edge 104+) first; Element Capture (Chrome / Edge 132+) as the fallback
        return regionCrop().then(function (ok) {
            if (ok) return true;
            if (window.RestrictionTarget && RestrictionTarget.fromElement && track.restrictTo) {
                return RestrictionTarget.fromElement(el)
                    .then(function (rt) { return track.restrictTo(rt); })
                    .then(function () { return true; }, function () { return false; });
            }
            return false;
        });
    }

    function startVideo() {
        if (!P.length || rec) return;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia || typeof MediaRecorder === 'undefined') {
            notice('Video recording is not supported in this browser. Please use Chrome or Edge.');
            return;
        }
        pause();
        var bitrate = +$('#pbVidQuality').val(), speed = $('#pbVidSpeed').val();
        var height = bitrate >= 8000000 ? 1080 : 720;

        // only the map card (.pb-card.pb-map-card) is recorded, so it has to be on screen
        var card = document.getElementById('pbMapCard');
        if (card.scrollIntoView) card.scrollIntoView({ block: 'nearest' });

        navigator.mediaDevices.getDisplayMedia({
            video: { frameRate: 30, height: { ideal: height }, displaySurface: 'browser' }, audio: false,
            preferCurrentTab: true, selfBrowserSurface: 'include', monitorTypeSurfaces: 'exclude', surfaceSwitching: 'exclude'
        }).then(function (stream) {
            var track = stream.getVideoTracks()[0];
            var stopStream = function () { stream.getTracks().forEach(function (tr) { tr.stop(); }); };
            var surface = track.getSettings ? track.getSettings().displaySurface : null;

            // an element can only be cropped out of a browser tab, never out of a window or the entire screen
            if (surface && surface !== 'browser') {
                stopStream();
                notice('Please choose "This tab" (not a window or the entire screen) so that only the map is recorded.');
                return;
            }

            cropToElement(track, card).then(function (cropped) {
                if (!cropped) {
                    stopStream();
                    notice('Only the map can be recorded from this tab. Please choose "This tab" in the sharing dialog and use the latest Chrome or Edge.');
                    return;
                }

                var mime = ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'].filter(function (m) { return MediaRecorder.isTypeSupported(m); })[0] || '';
                var recorder = new MediaRecorder(stream, mime ? { mimeType: mime, videoBitsPerSecond: bitrate } : { videoBitsPerSecond: bitrate });
                var chunks = [];
                rec = { recorder: recorder, stream: stream, from: $('#pbVidRange').val() === 'current' ? t : tStart,
                        prevRate: $('#pbRate').val(), prevSkip: $('#pbSkip').is(':checked'), save: true };

                recorder.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
                recorder.onstop = function () {
                    if (!chunks.length) return;
                    var blob = new Blob(chunks, { type: 'video/webm' });
                    if (this._save === false) return;
                    var url = URL.createObjectURL(blob), a = document.createElement('a');
                    a.href = url; a.download = 'playback_' + (deviceName || 'vehicle').replace(/[^\w\-]+/g, '_') + '_' + getRow('from').date + '.webm';
                    document.body.appendChild(a); a.click(); document.body.removeChild(a);
                    setTimeout(function () { URL.revokeObjectURL(url); }, 5000);
                    $('#pbVidStatus').text('Video downloaded'); $('#pbVidPct').text('100%'); $('#pbVidBar').css('width', '100%');
                };
                track.addEventListener('ended', function () { finishVideo(true); });   // user pressed "Stop sharing"

                $('#pb').addClass('pb-recording');
                $('#pbVidProgress').show(); $('#pbVidStatus').text('Recording…'); $('#pbVidPct').text('0%'); $('#pbVidBar').css('width', '0');
                $('#pbVidCancel').show(); $('#pbVidStart, #pbVideoBtn').prop('disabled', true);
                $('#pbRate').val(speed); $('#pbSkip').prop('checked', true);
                $('#pbFollow').prop('checked', true);

                onPlaybackEnd = function () { setTimeout(function () { finishVideo(true); }, 800); };
                seek(rec.from);
                recorder.start(1000);
                setTimeout(play, 600);
            });
        }).catch(function () { notice('Screen sharing was cancelled — no video recorded.'); });
    }

    // ---------- print / pdf / csv ----------
    function printReport() {
        var oldFrame = document.getElementById('pbPadPrintFrame');
        if (oldFrame && oldFrame.parentNode) oldFrame.parentNode.removeChild(oldFrame);

        var iframe = document.createElement('iframe');
        iframe.id = 'pbPadPrintFrame';
        iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;pointer-events:none;';
        document.body.appendChild(iframe);

        var frameWin = iframe.contentWindow;
        var frameDoc = frameWin.document;
        var padUrl = @json(is_file(public_path('images/report-pad.png')) ? asset('images/report-pad.png') : '');
        var from = getRow('from'), to = getRow('to');
        var stats = [['Total KM', '#stDist'], ['Driving Time', '#stDrive'], ['Stopped Time', '#stStop'], ['Total Parking Time', '#stPark'],
                     ['Unknown Time', '#stGap'], ['Average Speed', '#stAvg'], ['Max Recorded Speed', '#stMax']]
            .map(function (s) { return '<td><small>' + s[0] + '</small><br><b>' + esc($(s[1]).text()) + '</b></td>'; }).join('');
        var tl = EVENTS.map(function (e) {
            return '<tr><td>' + dmy(e.ts) + ' ' + ampm(e.ts) + '</td><td>' + esc(e.title) + '</td><td>' +
                (e.kind === 'gap' && !e.near ? '' : esc(e.address || (P[e.i].lat.toFixed(5) + ', ' + P[e.i].lng.toFixed(5)))) + '</td><td>' + esc(e.extra || '') + '</td></tr>';
        }).join('');

        var css =
            '@page { size: A4 portrait; margin: 0; }' +
            '* { box-sizing: border-box !important; }' +
            'html, body { margin: 0 !important; padding: 0 !important; width: 210mm; background: #fff !important; ' +
                '-webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; ' +
                'font-family: Arial, Helvetica, sans-serif !important; color: #1e293b !important; }' +
            '.mt-pad-bg { position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; object-fit: fill; z-index: 0; pointer-events: none; }' +
            'table.mt-pad-frame { position: relative; z-index: 1; width: 100% !important; border-collapse: collapse !important; border: 0 !important; background: transparent !important; }' +
            'table.mt-pad-frame > thead > tr > td, table.mt-pad-frame > tfoot > tr > td, table.mt-pad-frame > tbody > tr > td { border: 0 !important; padding: 0 !important; background: transparent !important; }' +
            '.mt-pad-top-space { height: 46mm; }' +
            '.mt-pad-bot-space { height: 26mm; }' +
            '.mt-pad-inner-wrap { padding: 0 14mm !important; width: 100% !important; }' +
            '.mt-pad-inner-wrap h2 { margin: 0 0 4px !important; color: #0f172a !important; font-size: 16px !important; font-weight: 800 !important; line-height: 1.3 !important; }' +
            '.mt-pad-inner-wrap .meta { color: #475569 !important; font-size: 11px !important; margin: 0 0 12px !important; padding-bottom: 8px !important; border-bottom: 2px solid #e11d2e !important; }' +
            '.mt-pad-inner-wrap table.pb-stats-tbl { width: 100% !important; border-collapse: collapse !important; margin-bottom: 12px !important; background: rgba(248,250,252,0.92) !important; }' +
            '.mt-pad-inner-wrap table.pb-stats-tbl td { border: 1px solid #cbd5e1 !important; padding: 6px 6px !important; text-align: center !important; vertical-align: middle !important; }' +
            '.mt-pad-inner-wrap table.pb-stats-tbl small { color: #64748b !important; font-size: 9.5px !important; display: block; }' +
            '.mt-pad-inner-wrap table.pb-stats-tbl b { color: #0f172a !important; font-size: 11.5px !important; }' +
            '.mt-pad-inner-wrap table.pb-tl-tbl { width: 100% !important; border-collapse: collapse !important; background: rgba(255,255,255,0.92) !important; }' +
            '.mt-pad-inner-wrap table.pb-tl-tbl thead { display: table-header-group; }' +
            '.mt-pad-inner-wrap table.pb-tl-tbl tr { page-break-inside: avoid; }' +
            '.mt-pad-inner-wrap table.pb-tl-tbl th { background: #e11d2e !important; color: #ffffff !important; border: 1px solid #c81927 !important; padding: 7px 8px !important; font-size: 11px !important; font-weight: 700 !important; text-align: left !important; white-space: nowrap; }' +
            '.mt-pad-inner-wrap table.pb-tl-tbl td { border: 1px solid #cbd5e1 !important; padding: 6px 8px !important; font-size: 10.5px !important; color: #1e293b !important; text-align: left !important; vertical-align: top !important; }' +
            '.mt-pad-inner-wrap table.pb-tl-tbl tbody tr:nth-child(even) td { background: rgba(248,250,252,0.88) !important; }';

        var bgHtml = padUrl ? '<img class="mt-pad-bg" id="pbPadPrintImg" src="' + padUrl + '" alt="">' : '';
        var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Playback Report - ' + esc(deviceName) + '</title><style>' + css + '</style></head><body>' +
            bgHtml +
            '<table class="mt-pad-frame">' +
                '<thead><tr><td><div class="mt-pad-top-space"></div></td></tr></thead>' +
                '<tfoot><tr><td><div class="mt-pad-bot-space"></div></td></tr></tfoot>' +
                '<tbody><tr><td><div class="mt-pad-inner-wrap">' +
                    '<h2>Playback Report</h2>' +
                    '<div class="meta">' + esc(deviceName) + ' &middot; ' + from.date + ' ' + from.time + ' to ' + to.date + ' ' + to.time + '</div>' +
                    '<table class="pb-stats-tbl"><tr>' + stats + '</tr></table>' +
                    '<table class="pb-tl-tbl"><thead><tr><th>Time</th><th>Event</th><th>Location</th><th>Details</th></tr></thead><tbody>' + tl + '</tbody></table>' +
                '</div></td></tr></tbody>' +
            '</table></body></html>';

        frameDoc.open();
        frameDoc.write(html);
        frameDoc.close();

        var printed = false;
        function goPrint() {
            if (printed) return;
            printed = true;
            setTimeout(function () {
                try { frameWin.focus(); frameWin.print(); } catch (e) {}
            }, 80);
        }

        var img = frameDoc.getElementById('pbPadPrintImg');
        if (img && !img.complete) {
            img.addEventListener('load', goPrint);
            img.addEventListener('error', goPrint);
            setTimeout(goPrint, 1500);
        } else {
            goPrint();
        }
    }

    function exportCsv() {
        var lines = ['"Time","Speed (' + SPEED_UNIT + ')","Latitude","Longitude","Ignition"'];
        P.forEach(function (p) {
            lines.push('"' + (p.raw || (dmy(p.ts) + ' ' + hms(p.ts))) + '",' + p.speed + ',' + p.lat + ',' + p.lng + ',"' + (p.ign === true ? 'On' : (p.ign === false ? 'Off' : '')) + '"');
        });
        var blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        var url = URL.createObjectURL(blob), a = document.createElement('a');
        a.href = url; a.download = 'playback_' + (deviceName || 'vehicle').replace(/[^\w\-]+/g, '_') + '_' + getRow('from').date + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a); URL.revokeObjectURL(url);
    }

    // ---------- events ----------
    $(function () {
        setRange('today');
        initMap();

        $('.pb-qbtn').on('click', function () {
            var r = $(this).data('range');
            $('.pb-qbtn').removeClass('active'); $(this).addClass('active');
            if (r === 'custom') return;
            setRange(r);
            if ($('#pbDevice').val()) load();
        });
        $('.pb-row select, .pb-row .pb-t').on('change', function () {
            $('.pb-qbtn').removeClass('active'); $('.pb-qbtn[data-range=custom]').addClass('active');
        });

        $('#pbLoad').on('click', load);
        $('#pbPlay').on('click', function () { playing ? pause() : play(); });
        $('#pbBack').on('click', function () { seek(t - 60); });
        $('#pbFwd').on('click', function () { seek(t + 60); });
        $('#pbFs').on('click', toggleFs);
        $('#pbFit').on('click', fitRoute);
        $('#pbSlider').on('input change', function () { if (P.length) seek(tStart + (tEnd - tStart) * this.value / 1000); });

        $('#pbJumpGo').on('click', function () {
            var v = $('#pbJumpTime').val();
            if (!v || !P.length) return;
            var d = local(Math.floor(t)), target = Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate(), +v.slice(0, 2), +v.slice(3, 5)) / 1000 - tzOffset;
            if (target < tStart || target > tEnd) { notice('That time is outside the loaded journey.'); return; }
            seek(target);
        });

        $('#pbLayer button').on('click', function () {
            var l = $(this).data('layer');
            $('#pbLayer button').removeClass('active'); $(this).addClass('active');
            $.each(baseLayers, function (k, layer) { map.removeLayer(layer); });
            baseLayers[l].addTo(map);
        });

        $('#pbBannerClose').on('click', function () { $('#pbBanner').hide(); });

        $('#pbTlTabs button').on('click', function () {
            $('#pbTlTabs button').removeClass('active'); $(this).addClass('active');
            if (P.length) drawTimeline();
        });
        $('#pbTimeline').on('click', '.pb-ev', function () { seek(+$(this).data('ts')); });
        $(document).on('click', '.pb-play-from', function () { map.closePopup(); seek(+$(this).data('ts')); play(); });

        $('#pbShTabs button').on('click', function () {
            var v = $(this).data('view');
            $('#pbShTabs button').removeClass('active'); $(this).addClass('active');
            $('#pbChartWrap').toggle(v === 'graph'); $('#pbLog').toggle(v === 'log');
            if (P.length) render();
        });
        $('#pbLogBody').on('click', 'tr[data-i]', function () { seek(P[+$(this).data('i')].ts); });

        $('#pbPrint, #pbPdf').on('click', printReport);
        $('#pbVidStart').on('click', startVideo);
        $('#pbVideoBtn').on('click', function () {
            $('html, body').animate({ scrollTop: $('#pbVideoCard').offset().top - 20 }, 300);
            startVideo();
        });
        $('#pbVidCancel').on('click', function () { finishVideo(false); });
        $('#pbEmpty').on('click', '.pb-lastbtn', function () {
            var d = parseYmd($(this).data('day'));
            setRow('from', d, '00:00'); setRow('to', d, '23:59');
            $('.pb-qbtn').removeClass('active'); $('.pb-qbtn[data-range=custom]').addClass('active');
            load();
        });
        $('#pbCsv').on('click', exportCsv);

        $(document).on('keydown', function (e) {
            if ($(e.target).is('input, select, textarea') || !P.length) return;
            if (e.key === ' ' || e.code === 'Space') { e.preventDefault(); playing ? pause() : play(); }
            else if (e.key === 'ArrowLeft') { e.preventDefault(); seek(t - 60); }
            else if (e.key === 'ArrowRight') { e.preventDefault(); seek(t + 60); }
            else if (e.key === '+' || e.key === '=') changeRate(1);
            else if (e.key === '-' || e.key === '_') changeRate(-1);
            else if (e.key === 'f' || e.key === 'F') toggleFs();
        });
        document.addEventListener('fullscreenchange', function () { setTimeout(function () { map.invalidateSize(); }, 200); });

        // addresses once the journey is drawn
        var _build = build;
        build = function () { _build.apply(this, arguments); if (P.length > 1) loadAddresses(); };

        if ($('#pbDevice').val()) load();
    });
})(jQuery);
</script>
<script>
    // MotoTrack: vehicle search for Playback - name, plate number, IMEI or SIM number
    (function () {
        var $input = $('#pbDeviceSearch'), $select = $('#pbDevice'), $list = $('#pbDeviceList');
        if (!$input.length) return;

        var items = $select.find('option').filter(function () { return this.value; }).map(function () {
            var o = $(this);
            var it = {id: this.value, name: $.trim(o.text()), plate: o.data('plate') || '', imei: String(o.data('imei') || ''), sim: String(o.data('sim') || '')};
            it.hay = (it.name + ' ' + it.plate + ' ' + it.imei + ' ' + it.sim).toLowerCase();
            it.hayDigits = (it.plate + ' ' + it.imei + ' ' + it.sim).replace(/\D+/g, ' ');
            return it;
        }).get();

        var active = -1, shown = [];

        function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }
        function hl(text, q) {
            text = String(text || '');
            if (!q) return esc(text);
            var i = text.toLowerCase().indexOf(q);
            return i < 0 ? esc(text) : esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
        }

        function selectedName() {
            var o = $select.find('option:selected');
            return o.val() ? $.trim(o.text()) : '';
        }

        function render() {
            var q = $.trim($input.val()).toLowerCase();
            var words = q.split(/\s+/).filter(Boolean);
            var digits = q.replace(/\D+/g, '');
            if (digits.indexOf('880') === 0 && digits.length > 5) digits = '0' + digits.slice(3); // +880 17.. -> 017..
            if (q === selectedName().toLowerCase()) { words = []; digits = ''; q = ''; }

            shown = items.filter(function (it) {
                if (!words.length) return true;
                var all = words.every(function (w) { return it.hay.indexOf(w) !== -1; });
                return all || (digits.length >= 4 && it.hayDigits.indexOf(digits) !== -1);
            }).slice(0, 100);

            var cur = $select.val();
            var html = shown.map(function (it, i) {
                var sub = [];
                if (it.plate && it.plate !== it.name) sub.push('Plate: ' + hl(it.plate, q));
                if (it.imei) sub.push('IMEI: ' + hl(it.imei, q));
                if (it.sim) sub.push('SIM: ' + hl(it.sim, q));
                return '<div class="pb-dev-item' + (i === active ? ' active' : '') + (it.id === cur ? ' sel' : '') + '" data-i="' + i + '">'
                    + '<b>' + hl(it.name, q) + '</b><small>' + sub.join(' &middot; ') + '</small></div>';
            }).join('');

            $list.html(html || '<div class="pb-dev-empty">No vehicle matches "' + esc($input.val()) + '"</div>').addClass('open');
        }

        function choose(it) {
            if (!it) return;
            $select.val(it.id).trigger('change');
            $input.val(it.name);
            close();
        }

        function close() {
            $list.removeClass('open');
            active = -1;
            // typed text that is not a vehicle: show the chosen vehicle again
            if ($.trim($input.val()).toLowerCase() !== selectedName().toLowerCase()) $input.val(selectedName());
        }

        $input.val(selectedName());

        $input.on('focus', function () { active = -1; render(); this.select(); })
              .on('input', function () { active = 0; render(); })
              .on('keydown', function (e) {
                  if (!$list.hasClass('open') && (e.key === 'ArrowDown' || e.key === 'Enter')) { render(); return; }
                  if (e.key === 'ArrowDown') { active = Math.min(shown.length - 1, active + 1); render(); e.preventDefault(); }
                  else if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); render(); e.preventDefault(); }
                  else if (e.key === 'Enter') { e.preventDefault(); choose(shown[active >= 0 ? active : 0]); }
                  else if (e.key === 'Escape') { close(); this.blur(); }
                  var $a = $list.find('.pb-dev-item.active');
                  if ($a.length) $a[0].scrollIntoView({block: 'nearest'});
              });

        $list.on('mousedown', '.pb-dev-item', function (e) {
            e.preventDefault();
            choose(shown[+$(this).data('i')]);
        });

        $(document).on('mousedown', function (e) {
            if (!$(e.target).closest('.pb-dev-wrap').length) close();
        });

        // another script changed the vehicle (e.g. link with ?device_id=)
        $select.on('change', function () { if (!$list.hasClass('open')) $input.val(selectedName()); });
    })();
</script>

@stop
