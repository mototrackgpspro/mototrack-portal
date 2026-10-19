{{--
    MotoTrack red / white theme.
    Visual overrides only (header, left sidebar, account list panel, device tabs, primary buttons).
    No markup or logic is changed by this file; it is included after the existing layout styles
    so these rules win. Remove the @include to go back to the previous look.
--}}
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Kaushan+Script&display=swap">
<style>
    :root{
        --mt-red:#e11d2e;
        --mt-red-dark:#b8141f;
        --mt-red-soft:#fdecee;
        --mt-red-soft2:#fff5f6;
        --mt-ink:#1f2937;
        --mt-muted:#6b7280;
        --mt-line:#eceef2;
        --mt-page:#f5f6f8;
    }

    /* ================= HEADER ================= */
    html body #header .top-nav,
    html body.admin-layout .top-nav{
        background:#fff !important;
        background-color:#fff !important;
        box-shadow:0 1px 0 var(--mt-line), 0 4px 14px rgba(17,24,39,.05) !important;
    }
    html body #header.folded{ background:#fff !important; }
    /* thin red accent line along the bottom-right of the header */
    html body #header .top-nav::after,
    html body.admin-layout .top-nav::after{
        content:"";
        display:block;
        position:absolute;
        left:0; right:0; bottom:0;
        height:3px;
        background:linear-gradient(90deg, rgba(225,29,46,0) 35%, rgba(225,29,46,.55) 75%, var(--mt-red) 100%);
        pointer-events:none;
        z-index:2;
    }

    /* logo area: plain white, uploaded logo + tagline (the M-sketch background is removed) */
    html body #header .top-nav .brand-block,
    html body.admin-layout .top-nav .brand-block{
        width:auto !important;
        min-width:var(--brand-w);
        padding:0 22px 0 18px !important;
        justify-content:flex-start !important;
    }
    html body #header .top-nav .brand-block::before,
    html body.admin-layout .top-nav .brand-block::before{
        background:none !important;
        filter:none !important;
        box-shadow:none !important;
    }
    html body #header .top-nav .brand-block .navbar-brand{ width:auto !important; justify-content:flex-start !important; }
    html body #header .top-nav .brand-block .navbar-brand img,
    html body.admin-layout .top-nav .brand-block img.logo-mark{
        height:calc(var(--topnav-h) - 18px) !important;
        max-width:220px !important;
        margin-left:0 !important;
    }
    html body #header .top-nav .brand-block::after,
    html body.admin-layout .top-nav .brand-block::after{ display:none !important; content:none !important; }

    /* menu links */
    html body #header .top-nav .main-nav > li,
    html body.admin-layout .top-nav .main-nav > li{ color:var(--mt-ink); }
    html body #header .top-nav .main-nav > li > a,
    html body.admin-layout .top-nav .main-nav > li > a{
        color:var(--mt-ink) !important;
        background:transparent;
        font-weight:500;
    }
    html body #header .top-nav .main-nav li .icon,
    html body.admin-layout .top-nav .main-nav li .icon{ color:var(--mt-muted) !important; }
    html body #header .top-nav .main-nav > li > a:hover,
    html body #header .top-nav .main-nav > li > a:focus,
    html body.admin-layout .top-nav .main-nav > li > a:hover,
    html body.admin-layout .top-nav .main-nav > li > a:focus{
        color:var(--mt-red) !important;
        background:var(--mt-red-soft2) !important;
    }
    html body #header .top-nav .main-nav > li > a:hover .icon,
    html body.admin-layout .top-nav .main-nav > li > a:hover .icon{ color:var(--mt-red) !important; }
    html body #header .top-nav .main-nav > li.active > a,
    html body #header .top-nav .main-nav > li.open > a,
    html body.admin-layout .top-nav .main-nav > li.active > a,
    html body.admin-layout .top-nav .main-nav > li.open > a{
        color:var(--mt-red) !important;
        background:var(--mt-red-soft) !important;
        box-shadow:inset 0 -3px 0 var(--mt-red) !important;
    }
    html body #header .top-nav .main-nav > li.active > a .icon,
    html body #header .top-nav .main-nav > li.open > a .icon,
    html body.admin-layout .top-nav .main-nav > li.active > a .icon,
    html body.admin-layout .top-nav .main-nav > li.open > a .icon{ color:var(--mt-red) !important; }

    /* account ▼ caret */
    html body #header .top-nav .main-nav > li:nth-last-child(2)::after,
    html body.admin-layout .top-nav .main-nav > li:last-child::after{ border-top-color:var(--mt-ink) !important; }

    /* dropdowns */
    html body #header .top-nav .main-nav > li > ul.dropdown-menu,
    html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu{
        border-top:3px solid var(--mt-red) !important;
        border-radius:0 0 10px 10px !important;
    }
    html body #header .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover,
    html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover{
        background:var(--mt-red-soft) !important;
        color:var(--mt-red) !important;
    }
    html body #header .top-nav .main-nav > li > ul.dropdown-menu > li > a .icon,
    html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu > li > a .icon{ color:var(--mt-red) !important; }

    /* mobile menu button */
    html body #header .top-nav .navbar-toggle .icon-bar,
    html body.admin-layout .top-nav .nav-toggle .icon-bar{ background:var(--mt-ink) !important; }

    /* mobile menu panel: white instead of dark blue */
    @media (max-width:767px){
        html body #header .top-nav .main-nav,
        html body.admin-layout .top-nav .main-nav{
            background:#fff !important;
            border-top:1px solid var(--mt-line) !important;
            box-shadow:0 12px 24px rgba(17,24,39,.12) !important;
        }
        html body #header .top-nav .main-nav > li,
        html body.admin-layout .top-nav .main-nav > li{ border-bottom:1px solid var(--mt-line) !important; }
        html body #header .top-nav .main-nav > li > a,
        html body.admin-layout .top-nav .main-nav > li > a{ color:var(--mt-ink) !important; box-shadow:none !important; }
        html body #header .top-nav .main-nav > li > ul.dropdown-menu,
        html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu,
        html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu{
            background:var(--mt-red-soft2) !important;
            border-top:none !important;
        }
        html body #header .top-nav .main-nav > li > ul.dropdown-menu > li > a,
        html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu > li > a,
        html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a{ color:var(--mt-ink) !important; }
    }

    /* ================= LEFT SIDEBAR (map page #adminRail, admin pages .icon-rail) ================= */
    html body #adminRail,
    html body.admin-layout .icon-rail{
        background:#fff !important;
        border-right:1px solid var(--mt-line) !important;
    }
    html body #adminRail .rail-toggle,
    html body.admin-layout .icon-rail .rail-toggle{
        color:var(--mt-muted) !important;
        border-bottom-color:var(--mt-line) !important;
    }
    html body #adminRail .rail-toggle:hover,
    html body.admin-layout .icon-rail .rail-toggle:hover{ color:var(--mt-red) !important; }
    html body #adminRail .rail-item,
    html body.admin-layout .icon-rail .rail-item{
        color:var(--mt-ink) !important;
        font-weight:500 !important;
        border-left:3px solid transparent;
        border-radius:10px !important;
    }
    html body #adminRail .rail-item i,
    html body.admin-layout .icon-rail .rail-item i{ color:var(--mt-ink) !important; opacity:.85; }
    html body #adminRail .rail-item:hover:not(.active),
    html body.admin-layout .icon-rail .rail-item:hover:not(.active){
        background:var(--mt-red-soft2) !important;
        color:var(--mt-red) !important;
    }
    html body #adminRail .rail-item:hover:not(.active) i,
    html body.admin-layout .icon-rail .rail-item:hover:not(.active) i{ color:var(--mt-red) !important; opacity:1; }
    html body #adminRail .rail-item.active,
    html body.admin-layout .icon-rail .rail-item.active{
        background:var(--mt-red-soft) !important;
        color:var(--mt-red) !important;
        border-left-color:var(--mt-red);
        box-shadow:none !important;
        font-weight:600 !important;
    }
    html body #adminRail .rail-item.active i,
    html body.admin-layout .icon-rail .rail-item.active i,
    html body.admin-layout .icon-rail .rail-dropdown .rail-item.active .rail-caret{ color:var(--mt-red) !important; opacity:1; }
    html body #adminRail .rail-dropdown .dropdown-menu > li > a:hover,
    html body.admin-layout .icon-rail .rail-dropdown .dropdown-menu > li > a:hover,
    html body #adminRail .rail-dropdown .dropdown-menu > li.active > a,
    html body.admin-layout .icon-rail .rail-dropdown .dropdown-menu > li.active > a{
        background:var(--mt-red-soft) !important;
        color:var(--mt-red) !important;
    }
    html body #adminRail .rail-dropdown .dropdown-menu > li > a i,
    html body.admin-layout .icon-rail .rail-dropdown .dropdown-menu > li > a i{ color:var(--mt-red) !important; }

    /* ---- watermark at the bottom of the sidebar ---- */
    .mt-rail-watermark{
        position:relative;
        margin:auto -12px -10px;          /* pushed to the bottom; wave touches both rail edges */
        padding:28px 0 0;
        flex-shrink:0;
        overflow:hidden;
        pointer-events:none;
        user-select:none;
        background:linear-gradient(180deg, rgba(255,255,255,0) 0%, #fff 14%);
    }
    .mt-rail-watermark .mt-wm-art{
        display:block;
        width:124px;
        height:auto;
        margin:0 0 4px 22px;
        opacity:.85;
    }
    .mt-rail-watermark .mt-wm-script{
        position:relative;
        margin:0 0 0 30px;
        font-family:"Kaushan Script","Segoe Script","Brush Script MT",cursive;
        font-size:22px;
        line-height:1.05;
        font-weight:400;
        color:#2f3441;
        transform:rotate(-12deg);
        transform-origin:left center;
        white-space:nowrap;
    }
    .mt-rail-watermark .mt-wm-script span{
        display:block;
        margin-left:22px;
        color:var(--mt-red);
    }
    .mt-rail-watermark .mt-wm-swoosh{
        display:block;
        width:132px;
        height:22px;
        margin:-6px 0 0 36px;
    }
    .mt-rail-watermark .mt-wm-brand{
        margin:34px 0 18px 30px;
        font-size:11px;
        font-weight:500;
        letter-spacing:.5px;
        line-height:1.45;
        color:#6b7280;
        text-transform:uppercase;
    }
    .mt-rail-watermark .mt-wm-wave{ display:block; width:100%; height:64px; }
    body.rail-narrow .mt-rail-watermark{ display:none; }
    @media (max-width:767px){ .mt-rail-watermark{ display:none; } }

    /* ================= MAP PAGE: ACCOUNT LIST PANEL ================= */
    html body #usersPanel{ border-right:1px solid var(--mt-line) !important; }
    html body #usersPanel .users-panel-header{
        background:#fff !important;
        font-size:18px !important;
        font-weight:700 !important;
        color:var(--mt-ink) !important;
        padding:16px 16px !important;
        letter-spacing:0 !important;
        border-bottom:1px solid var(--mt-line) !important;
    }
    html body #usersPanel .users-panel-header::before{
        content:"\f0c0";                   /* FontAwesome users */
        font-family:FontAwesome;
        font-weight:normal;
        color:var(--mt-red);
        margin-right:10px;
        font-size:20px;
    }
    html body #usersPanel .users-panel-search{ padding:12px !important; border-bottom:none !important; }
    html body #usersPanel .users-panel-search input{
        border:1px solid #dfe3e8 !important;
        border-radius:10px !important;
        padding:9px 12px !important;
        font-size:13px !important;
    }
    html body #usersPanel .users-panel-search input:focus{ border-color:var(--mt-red) !important; box-shadow:0 0 0 3px rgba(225,29,46,.12); }
    html body #usersPanel .user-item{ font-size:13.5px !important; padding:10px 16px !important; color:var(--mt-ink) !important; }
    html body #usersPanel .user-item:hover{ background:var(--mt-red-soft2) !important; color:var(--mt-red) !important; }
    html body #usersPanel .user-item.active,
    html body #usersPanel .user-node.active > .user-item{
        background:var(--mt-red-soft) !important;
        color:var(--mt-red) !important;
        border-left-color:var(--mt-red) !important;
    }
    html body #usersPanel .user-node.active .user-count,
    html body #usersPanel .user-item.active .user-count{ color:var(--mt-red) !important; }

    /* ================= MAP PAGE: DEVICES / EVENTS / HISTORY TABS ================= */
    html body #sidebar .sidebar-content > .nav-tabs{
        border-bottom:1px solid var(--mt-line) !important;
        padding:10px 10px 10px !important;
        display:flex;
        gap:6px;
    }
    html body #sidebar .sidebar-content > .nav-tabs > li{ float:none; flex:1; margin:0 !important; }
    html body #sidebar .sidebar-content > .nav-tabs > li.hidden{ display:none !important; }
    /* no coloured underline under the active tab (template draws it with li.active:after) */
    html body #sidebar .sidebar-content > .nav-tabs > li:after,
    html body #sidebar .sidebar-content > .nav-tabs > li:before,
    html body #sidebar .sidebar-content > .nav-tabs > li > a:after{ display:none !important; content:none !important; }
    html body #sidebar .sidebar-content > .nav-tabs > li,
    html body #sidebar .sidebar-content > .nav-tabs > li > a{ border-bottom:none !important; }
    html body #sidebar .sidebar-content > .nav-tabs > li > a{
        border:none !important;
        border-radius:10px !important;
        text-align:center;
        color:#4b5563 !important;
        background:transparent !important;
        font-weight:500;
        padding:9px 6px !important;
        margin:0 !important;
    }
    html body #sidebar .sidebar-content > .nav-tabs > li > a:hover{ background:var(--mt-red-soft2) !important; color:var(--mt-red) !important; }
    html body #sidebar .sidebar-content > .nav-tabs > li.active > a,
    html body #sidebar .sidebar-content > .nav-tabs > li.active > a:hover,
    html body #sidebar .sidebar-content > .nav-tabs > li.active > a:focus{
        background:linear-gradient(180deg, #ef3342, var(--mt-red-dark)) !important;
        color:#fff !important;
        box-shadow:0 6px 14px rgba(225,29,46,.28) !important;
    }

    /* ================= PRIMARY BUTTONS ================= */
    html body .btn-primary{
        background-color:var(--mt-red) !important;
        border-color:var(--mt-red) !important;
        color:#fff !important;
    }
    html body .btn-primary:hover,
    html body .btn-primary:focus,
    html body .btn-primary:active,
    html body .btn-primary.active{
        background-color:var(--mt-red-dark) !important;
        border-color:var(--mt-red-dark) !important;
    }

    /* map cluster markers: outer ring orange, inner ring blue, centre red */
    html body .cluster .cluster-inner:before,
    html body .cluster.cluster-large .cluster-inner:before{
        border-color:#f97316 #f97316 transparent #f97316 !important;
    }
    html body .cluster .cluster-inner:after,
    html body .cluster.cluster-large .cluster-inner:after{
        border-color:#2563eb #2563eb transparent #2563eb !important;
    }
    html body .cluster .cluster-inner b,
    html body .cluster.cluster-large .cluster-inner b{
        background:#e11d2e !important;
        color:#fff !important;
        font-weight:800;
        box-shadow:0 0 0 2px #fff, 0 2px 6px rgba(0,0,0,.25);
    }

    /* ================= TOAST ALERTS (toastr) — MotoTrack colours ================= */
    html body #toast-container > div{
        opacity:1 !important;
        border-radius:10px !important;
        box-shadow:0 10px 28px -8px rgba(17,24,39,.35) !important;
        font-weight:500;
    }
    html body #toast-container > div:hover{ box-shadow:0 12px 30px -8px rgba(17,24,39,.45) !important; }
    html body #toast-container > .toast-error  { background-color:var(--mt-red) !important; }
    html body #toast-container > .toast-info   { background-color:var(--mt-red-dark) !important; }
    html body #toast-container > .toast-success{ background-color:#16a34a !important; }
    html body #toast-container > .toast-warning{ background-color:#ec9606 !important; }
    html body #toast-container .toast-title{ font-weight:700; }
    html body #toast-container .toast-progress{ background-color:#fff !important; opacity:.35 !important; }
</style>
