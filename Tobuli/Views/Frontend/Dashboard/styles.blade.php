{{-- MotoTrack dashboard theme — design only, scoped to #dashboard. Change the accent colors below to re-brand. --}}
<style>
    #dashboard {
        --dash-accent: #2563eb;
        --dash-accent-2: #06b6d4;
        --dash-bg: #f3f6fb;
        --dash-card: #ffffff;
        --dash-border: #e6ebf2;
        --dash-text: #0f172a;
        --dash-muted: #64748b;
        --dash-soft: #f5f8fc;
        --dash-radius: 16px;
        --dash-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 8px 24px -12px rgba(15, 23, 42, .12);
        --dash-shadow-hover: 0 2px 4px rgba(15, 23, 42, .05), 0 18px 40px -16px rgba(37, 99, 235, .28);
        color: var(--dash-text);
        font-feature-settings: "tnum" 1;
    }

    /* ---------- Page / modal shell ---------- */
    #dashboard .modal-content,
    div#dashboard {
        background:
            radial-gradient(1200px 500px at 0% -10%, rgba(37, 99, 235, .08), transparent 60%),
            radial-gradient(900px 420px at 100% 0%, rgba(6, 182, 212, .08), transparent 60%),
            var(--dash-bg);
    }
    #dashboard .modal-content {
        border: 0;
        border-radius: 18px;
        overflow: hidden;
        box-shadow: 0 30px 80px -20px rgba(15, 23, 42, .35);
        animation: dashModalIn .45s cubic-bezier(.2, .8, .2, 1) both;
    }
    #dashboard .modal-header {
        background: rgba(255, 255, 255, .75);
        -webkit-backdrop-filter: blur(10px);
        backdrop-filter: blur(10px);
        border-bottom: 1px solid var(--dash-border);
        padding: 16px 10px;
        position: sticky;
        top: 0;
        z-index: 5;
    }
    #dashboard .modal-title {
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 20px;
        font-weight: 700;
        letter-spacing: -.01em;
        color: var(--dash-text);
    }
    #dashboard .modal-title::before {
        content: "";
        width: 10px;
        height: 28px;
        border-radius: 6px;
        background: linear-gradient(180deg, var(--dash-accent), var(--dash-accent-2));
        box-shadow: 0 6px 16px -4px rgba(37, 99, 235, .6);
    }
    #dashboard .modal-header .close {
        width: 36px;
        height: 36px;
        margin-top: -4px;
        border-radius: 50%;
        opacity: .6;
        font-size: 26px;
        line-height: 34px;
        text-shadow: none;
        transition: all .2s ease;
    }
    #dashboard .modal-header .close:hover {
        opacity: 1;
        background: #eef2f7;
        transform: rotate(90deg);
    }
    #dashboard .modal-body {
        padding-top: 22px;
    }

    /* ---------- Block cards ---------- */
    #dashboard .dashboard-block {
        margin-bottom: 22px;
        animation: dashRise .6s cubic-bezier(.2, .8, .2, 1) both;
    }
    #dashboard .dashboard-block:nth-child(1) { animation-delay: .04s; }
    #dashboard .dashboard-block:nth-child(2) { animation-delay: .10s; }
    #dashboard .dashboard-block:nth-child(3) { animation-delay: .16s; }
    #dashboard .dashboard-block:nth-child(4) { animation-delay: .22s; }
    #dashboard .dashboard-block:nth-child(5) { animation-delay: .28s; }
    #dashboard .dashboard-block:nth-child(6) { animation-delay: .34s; }
    #dashboard .dashboard-block:nth-child(n+7) { animation-delay: .40s; }

    #dashboard .dashboard-block > .panel.panel-default {
        position: relative;
        margin-bottom: 0;
        background: var(--dash-card);
        border: 1px solid var(--dash-border);
        border-radius: var(--dash-radius);
        box-shadow: var(--dash-shadow);
        overflow: visible;
        transition: transform .3s ease, box-shadow .3s ease, border-color .3s ease;
    }
    #dashboard .dashboard-block > .panel.panel-default::before {
        content: "";
        position: absolute;
        left: 18px;
        right: 18px;
        top: -1px;
        height: 3px;
        border-radius: 0 0 4px 4px;
        background: linear-gradient(90deg, var(--dash-accent), var(--dash-accent-2));
        opacity: 0;
        transition: opacity .3s ease;
    }
    #dashboard .dashboard-block > .panel.panel-default:hover {
        transform: translateY(-3px);
        box-shadow: var(--dash-shadow-hover);
        border-color: #d8e2f0;
    }
    #dashboard .dashboard-block > .panel.panel-default:hover::before {
        opacity: 1;
    }

    #dashboard .dashboard-block > .panel > .panel-heading {
        background: transparent;
        border: 0;
        padding: 16px 18px 6px;
    }
    #dashboard .dashboard-block > .panel > .panel-heading > .panel-title {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }
    #dashboard .dashboard-block > .panel > .panel-heading > .panel-title::after { display: none; }
    #dashboard .dashboard-block > .panel > .panel-heading .pull-left > a {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        font-size: 15px;
        font-weight: 650;
        color: var(--dash-text);
        transition: color .2s ease;
    }
    #dashboard .dashboard-block > .panel > .panel-heading .pull-left > a:hover {
        color: var(--dash-accent);
    }
    #dashboard .dashboard-block > .panel > .panel-heading .pull-left > a > i.icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: linear-gradient(135deg, rgba(37, 99, 235, .12), rgba(6, 182, 212, .12));
        color: var(--dash-accent);
        margin: 0;
        transition: transform .3s cubic-bezier(.3, 1.6, .5, 1);
    }
    #dashboard .dashboard-block > .panel:hover > .panel-heading .pull-left > a > i.icon {
        transform: scale(1.08) rotate(-6deg);
    }

    /* options (gear) button */
    #dashboard .panel-title .btn.icon.options,
    #dashboard .panel-title .btn.icon.filter {
        width: 32px;
        height: 32px;
        padding: 0;
        line-height: 32px;
        text-align: center;
        border-radius: 10px;
        border: 1px solid transparent;
        background: transparent;
        color: var(--dash-muted);
        box-shadow: none;
        transition: all .2s ease;
    }
    #dashboard .panel-title .btn.icon.options:hover,
    #dashboard .panel-title .open > .btn.icon.options,
    #dashboard .panel-title .btn.icon.filter:hover,
    #dashboard .panel-title .open > .btn.icon.filter {
        background: var(--dash-soft);
        border-color: var(--dash-border);
        color: var(--dash-accent);
    }
    #dashboard .panel-title .btn.icon.options:hover { transform: rotate(45deg); }

    #dashboard .dropdown-menu {
        border: 1px solid var(--dash-border);
        border-radius: 14px;
        padding: 12px 4px;
        box-shadow: 0 20px 45px -15px rgba(15, 23, 42, .25);
        animation: dashPop .18s ease-out both;
        transform-origin: top right;
    }
    #dashboard .options-dropdown h5 { color: var(--dash-text); }
    #dashboard .options-dropdown hr { border-color: var(--dash-border); }
    #dashboard .options-dropdown .radio label,
    #dashboard .options-dropdown .form-group label { color: var(--dash-muted); }
    #dashboard .options-dropdown input[type="color"] {
        width: 34px; height: 26px; padding: 0; border: 1px solid var(--dash-border);
        border-radius: 8px; vertical-align: middle; margin-right: 6px; cursor: pointer;
    }

    #dashboard .dashboard-block .panel-body.dashboard-content {
        padding: 10px 18px 18px;
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 transparent;
    }
    /* fade-in content (not the auto-refreshing overview, so it doesn't flicker every 10s) */
    #dashboard .dashboard-block:not(#block_device_overview) .dashboard-content > * {
        animation: dashFade .45s ease both;
    }

    /* ---------- Key / value lists ---------- */
    #dashboard .dash-list {
        margin: 0;
        border-collapse: separate;
        border-spacing: 0 6px;
        background: transparent;
    }
    #dashboard .dash-list > tbody > tr > td {
        border: 0;
        padding: 10px 12px;
        vertical-align: middle;
        background: var(--dash-soft);
        color: var(--dash-text);
        transition: background .2s ease, transform .2s ease;
    }
    #dashboard .dash-list > tbody > tr > td:first-child { border-radius: 10px 0 0 10px; color: #334155; }
    #dashboard .dash-list > tbody > tr > td:last-child  { border-radius: 0 10px 10px 0; }
    #dashboard .dash-list > tbody > tr:hover > td { background: #eaf1fd; }
    #dashboard .dash-list > tbody > tr.dash-list-head > td {
        background: transparent;
        padding-top: 14px;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: var(--dash-muted);
    }
    #dashboard .dash-list > tbody > tr > td.link { text-decoration: none; }

    #dashboard .dash-badge {
        display: inline-block;
        min-width: 34px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 12.5px;
        font-weight: 700;
        text-align: center;
        color: var(--dash-accent);
        background: rgba(37, 99, 235, .10);
        transition: transform .2s ease, background .2s ease, color .2s ease;
    }
    #dashboard a > .dash-badge { cursor: pointer; }
    #dashboard a:hover > .dash-badge,
    #dashboard .dash-list tr:hover .dash-badge {
        transform: scale(1.06);
    }
    #dashboard a:hover > .dash-badge {
        background: var(--dash-accent);
        color: #fff;
    }
    #dashboard .dash-badge small { font-weight: 500; opacity: .75; }
    #dashboard .dash-badge.is-muted { color: #475569; background: #e9eef5; }

    #dashboard .dash-status {
        display: inline-flex; align-items: center; gap: 6px;
        font-size: 12px; font-weight: 600; color: #475569;
        padding: 3px 10px; border-radius: 999px; background: #fff; border: 1px solid var(--dash-border);
    }

    /* ---------- Device overview stat cards ---------- */
    #dashboard .dashboard-block .stat-box {
        --c: var(--dash-accent);
        position: relative;
        display: block;
        overflow: hidden;
        margin-bottom: 20px;
        padding: 16px 16px 14px;
        border: 1px solid var(--dash-border);
        border-radius: 14px;
        text-align: left;
        color: var(--dash-text);
        text-decoration: none;
        background: #fff;
        background: linear-gradient(160deg, color-mix(in srgb, var(--c) 14%, #fff) 0%, #fff 70%);
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        transition: transform .3s cubic-bezier(.2, .8, .2, 1), box-shadow .3s ease, border-color .3s ease;
    }
    #dashboard .dashboard-block .stat-box::before {
        content: "";
        position: absolute;
        left: 0; top: 0; bottom: 0;
        width: 4px;
        background: var(--c);
    }
    #dashboard .dashboard-block .stat-box::after {
        content: "";
        position: absolute;
        right: -30px; top: -30px;
        width: 110px; height: 110px;
        border-radius: 50%;
        background: var(--c);
        opacity: .08;
        transition: transform .5s ease, opacity .3s ease;
    }
    #dashboard .dashboard-block .stat-box:hover {
        transform: translateY(-4px);
        border-color: color-mix(in srgb, var(--c) 45%, #fff);
        box-shadow: 0 16px 30px -14px color-mix(in srgb, var(--c) 70%, transparent);
    }
    #dashboard .dashboard-block .stat-box:hover::after {
        transform: scale(1.5);
        opacity: .14;
    }
    #dashboard .stat-box .title {
        display: flex; align-items: center; gap: 8px;
        font-size: 12px; font-weight: 600;
        text-transform: uppercase; letter-spacing: .05em;
        color: var(--dash-muted);
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    #dashboard .stat-box .dash-dot {
        position: relative;
        flex: 0 0 auto;
        width: 8px; height: 8px;
        border-radius: 50%;
        background: var(--c);
    }
    #dashboard .stat-box .dash-dot::after {
        content: "";
        position: absolute; inset: 0;
        border-radius: 50%;
        background: var(--c);
        animation: dashPing 2s cubic-bezier(0, 0, .2, 1) infinite;
    }
    #dashboard .dashboard-block .stat-box .count {
        position: relative;
        margin: 6px 0 4px;
        font-size: 30px;
        font-weight: 800;
        line-height: 1.1;
        letter-spacing: -.02em;
        color: var(--dash-text);
    }
    #dashboard .dashboard-block .stat-box .link {
        position: relative;
        display: inline-flex; align-items: center; gap: 4px;
        font-size: 12px; font-weight: 600;
        text-decoration: none;
        color: var(--c);
        filter: brightness(.8) saturate(1.2);
    }
    #dashboard .dashboard-block .stat-box .link::after {
        content: "\2192";
        transition: transform .25s ease;
    }
    #dashboard .dashboard-block .stat-box:hover .link::after { transform: translateX(4px); }

    #dashboard .dash-animate .stat-box {
        animation: dashRise .55s cubic-bezier(.2, .8, .2, 1) both;
    }
    #dashboard .dash-animate > div:nth-child(1) .stat-box { animation-delay: .05s; }
    #dashboard .dash-animate > div:nth-child(2) .stat-box { animation-delay: .10s; }
    #dashboard .dash-animate > div:nth-child(3) .stat-box { animation-delay: .15s; }
    #dashboard .dash-animate > div:nth-child(4) .stat-box { animation-delay: .20s; }
    #dashboard .dash-animate > div:nth-child(5) .stat-box { animation-delay: .25s; }
    #dashboard .dash-animate > div:nth-child(6) .stat-box { animation-delay: .30s; }
    #dashboard .dash-animate > div:nth-child(n+7) .stat-box { animation-delay: .35s; }

    #dashboard .stat-box .count.dash-bump { animation: dashBump .5s ease; }

    /* live indicator in device overview header */
    #dashboard .dash-live {
        display: inline-flex; align-items: center; gap: 6px;
        margin-left: 6px; padding: 2px 9px;
        border-radius: 999px;
        font-size: 10.5px; font-weight: 700; letter-spacing: .08em;
        color: #059669; background: rgba(16, 185, 129, .12);
    }
    #dashboard .dash-live i {
        position: relative; width: 7px; height: 7px; border-radius: 50%; background: #10b981;
    }
    #dashboard .dash-live i::after {
        content: ""; position: absolute; inset: 0; border-radius: 50%; background: #10b981;
        animation: dashPing 1.6s cubic-bezier(0, 0, .2, 1) infinite;
    }

    /* inner panels (recent events / total devices) */
    #dashboard .panel-transparent {
        background: var(--dash-soft);
        border: 1px solid var(--dash-border);
        border-radius: 14px;
        box-shadow: none;
        margin-bottom: 4px;
    }
    #dashboard .panel-transparent > .panel-heading {
        background: transparent;
        border: 0;
        padding: 14px 16px 6px;
    }
    #dashboard .panel-transparent > .panel-heading .panel-title {
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        font-size: 14px; font-weight: 650; color: var(--dash-text);
    }
    #dashboard .panel-transparent > .panel-heading .panel-title > .text-center { flex: 1; }
    #dashboard .panel-transparent > .panel-heading .panel-title b {
        font-size: 18px;
        background: linear-gradient(90deg, var(--dash-accent), var(--dash-accent-2));
        -webkit-background-clip: text; background-clip: text; color: transparent;
    }
    #dashboard .panel-transparent .pull-right { display: inline-flex; align-items: center; gap: 6px; }
    #dashboard .panel-transparent .pull-right > a.link {
        font-size: 12px; font-weight: 600; text-decoration: none;
        color: var(--dash-accent);
        padding: 5px 10px; border-radius: 8px;
        transition: background .2s ease;
    }
    #dashboard .panel-transparent .pull-right > a.link:hover { background: rgba(37, 99, 235, .1); }

    /* events table */
    #dashboard .dash-table {
        margin: 0;
        border: 0;
        background: #fff;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 0 0 1px var(--dash-border);
    }
    #dashboard .dash-table > thead > tr > th {
        border: 0;
        border-bottom: 1px solid var(--dash-border);
        background: #f8fafc;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .06em;
        color: var(--dash-muted);
        padding: 10px 12px;
    }
    #dashboard .dash-table > tbody > tr > td {
        border: 0;
        border-bottom: 1px solid #f1f5f9;
        padding: 10px 12px;
        font-size: 13px;
        vertical-align: middle;
        transition: background .2s ease;
    }
    #dashboard .dash-table > tbody > tr:last-child > td { border-bottom: 0; }
    #dashboard .dash-table > tbody > tr:hover > td { background: #f5f9ff; }
    #dashboard .dash-table > tbody > tr > td:first-child { font-weight: 600; }
    #dashboard .dash-table td.no-data { text-align: center; color: var(--dash-muted); padding: 26px 12px; }
    #dashboard .dash-table .dash-time { color: var(--dash-muted); white-space: nowrap; font-size: 12px; }
    #dashboard .dash-table .dash-type {
        display: inline-block; padding: 2px 8px; border-radius: 6px;
        font-size: 11.5px; font-weight: 600; color: #b45309; background: #fef3c7;
    }

    /* ---------- Charts ---------- */
    #dashboard .legend table,
    #dashboard #distance_travelled_legends table { border-collapse: separate; border-spacing: 0 4px; }
    #dashboard .legendColorBox > div { border: 0 !important; padding: 0 !important; }
    #dashboard .legendColorBox > div > div { border-radius: 50%; border-width: 5px !important; }
    #dashboard .dashboard-block table .legendLabel {
        font-weight: 600;
        color: #334155;
        font-size: 12px !important;
    }
    #dashboard .legend > div { border-radius: 10px; }
    #dashboard .flot-tick-label, #dashboard .tickLabel { color: var(--dash-muted) !important; }
    #dashboard #distance_travelled,
    #dashboard #device_activity { animation: dashZoom .6s cubic-bezier(.2, .8, .2, 1) both; }

    .flotTip {
        padding: 6px 10px;
        background: rgba(15, 23, 42, .92);
        z-index: 9999;
        color: #fff;
        font-size: 12px;
        font-weight: 600;
        border-radius: 8px;
        box-shadow: 0 10px 25px -8px rgba(15, 23, 42, .5);
        opacity: 1;
    }

    /* ---------- Keyframes ---------- */
    @keyframes dashModalIn { from { opacity: 0; transform: translateY(18px) scale(.985); } to { opacity: 1; transform: none; } }
    @keyframes dashRise    { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }
    @keyframes dashFade    { from { opacity: 0; } to { opacity: 1; } }
    @keyframes dashZoom    { from { opacity: 0; transform: scale(.94); } to { opacity: 1; transform: none; } }
    @keyframes dashPop     { from { opacity: 0; transform: scale(.96) translateY(-4px); } to { opacity: 1; transform: none; } }
    @keyframes dashPing    { 75%, 100% { transform: scale(2.4); opacity: 0; } }
    @keyframes dashBump    { 0% { transform: scale(1); } 40% { transform: scale(1.12); color: var(--c); } 100% { transform: scale(1); } }

    @media (max-width: 767px) {
        #dashboard .modal-title { font-size: 17px; }
        #dashboard .dashboard-block .stat-box .count { font-size: 24px; }
        #dashboard .dashboard-block > .panel > .panel-heading { padding: 14px 14px 4px; }
        #dashboard .dashboard-block .panel-body.dashboard-content { padding: 8px 14px 14px; }
    }

    @media (prefers-reduced-motion: reduce) {
        #dashboard *, #dashboard *::before, #dashboard *::after {
            animation: none !important;
            transition: none !important;
        }
    }
</style>
