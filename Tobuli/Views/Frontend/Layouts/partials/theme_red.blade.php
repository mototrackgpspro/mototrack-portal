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
<style>
    /* ================= TOP MENU: colour pills + mega menu (desktop only; the phone menu is unchanged) ================= */
    @media (min-width:768px){
        html body :is(#header .top-nav, .top-nav) .main-nav > li:not(.nav-bell){ --c:#e11d2e; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .icon.map){ --c:#2563eb; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .icon.users){ --c:#7c3aed; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .fa-user-secret){ --c:#d97706; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .icon.device){ --c:#059669; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .fa-video-camera){ --c:#db2777; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .icon.content){ --c:#ea580c; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .icon.setup){ --c:#4f46e5; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:has(> a .icon.logs){ --c:#0891b2; }

        html body.admin-layout .top-nav .main-nav > li:not(.nav-bell) > a,
        html body #header .top-nav .main-nav > li:not(.nav-bell) > a{
            display:flex !important; align-self:center; height:42px !important; line-height:1.2 !important;
            margin:0 2px; border-radius:12px; font-weight:600 !important; color:var(--mt-ink) !important;
            box-shadow:none !important;
            transition:background .2s ease, color .2s ease, box-shadow .2s ease, transform .2s ease;
        }
        html body.admin-layout .top-nav .main-nav > li:not(.nav-bell) > a > :is(.icon, .fa),
        html body #header .top-nav .main-nav > li:not(.nav-bell) > a > :is(.icon, .fa){
            color:var(--c) !important; transition:color .2s ease, background .2s ease;
        }
        html body.admin-layout .top-nav .main-nav > li:not(.nav-bell):is(:hover, .open) > a,
        html body #header .top-nav .main-nav > li:not(.nav-bell):is(:hover, .open) > a{
            color:var(--c) !important;
            background:color-mix(in srgb, var(--c) 10%, #fff) !important;
            box-shadow:none !important; transform:translateY(-1px);
        }
        html body.admin-layout .top-nav .main-nav > li.active:not(.nav-bell) > a,
        html body #header .top-nav .main-nav > li.active:not(.nav-bell) > a{
            color:#fff !important;
            background:linear-gradient(135deg, var(--c), color-mix(in srgb, var(--c) 68%, #000)) !important;
            box-shadow:0 8px 16px -8px var(--c) !important;
        }
        html body.admin-layout .top-nav .main-nav > li.active:not(.nav-bell) > a > :is(.icon, .fa),
        html body #header .top-nav .main-nav > li.active:not(.nav-bell) > a > :is(.icon, .fa){ color:#fff !important; }
        html body.admin-layout .top-nav .main-nav > li.nav-logout > a,
        html body #header .top-nav .main-nav > li.nav-logout > a{
            border:1px solid #fbd0d4; max-width:none !important; padding:0 16px !important; margin:0 12px 0 4px;
        }
        html body #header .top-nav .main-nav > li.nav-logout::after,
        html body.admin-layout .top-nav .main-nav > li.nav-logout::after{ display:none !important; }

        /* dropdown card */
        html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu,
        html body #header .top-nav .main-nav > li > ul.dropdown-menu{
            left:auto; right:0; padding:10px !important; min-width:240px;
            border:1px solid #eef0f4 !important; border-top:3px solid var(--c) !important;
            border-radius:16px !important;
            background:linear-gradient(180deg, color-mix(in srgb, var(--c) 6%, #fff), #fff 90px) !important;
            box-shadow:0 24px 48px -16px rgba(17,24,39,.28) !important;
        }
        html body :is(#header .top-nav, .top-nav) .main-nav > li:is(:hover, .open) > ul.dropdown-menu{ display:block !important; animation:mtMenuIn .22s ease both; }
        /* 7+ links become a mega menu */
        html body :is(#header .top-nav, .top-nav) .main-nav > li:is(:hover, .open) > ul.dropdown-menu:has(> li:nth-child(7)){
            display:grid !important; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:4px;
            width:min(720px, calc(100vw - 40px));
        }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu:has(> li:nth-child(7))::before,
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu:has(> li:nth-child(7))::after{ display:none; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li:nth-child(6n+1){ --d:#2563eb; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li:nth-child(6n+2){ --d:#7c3aed; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li:nth-child(6n+3){ --d:#db2777; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li:nth-child(6n+4){ --d:#ea580c; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li:nth-child(6n+5){ --d:#059669; }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li:nth-child(6n){ --d:#0891b2; }
        html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu > li > a,
        html body #header .top-nav .main-nav > li > ul.dropdown-menu > li > a{
            display:flex; align-items:center; gap:10px; height:100%;
            padding:9px 10px !important; border-radius:10px; white-space:normal; line-height:1.3;
            font-size:13px !important; font-weight:500; color:var(--mt-ink) !important; background:transparent !important;
            transition:background .18s ease, color .18s ease;
        }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li > a::before{
            content:var(--i, "\f105"); flex:0 0 30px; height:30px; border-radius:9px;
            font:normal normal normal 15px/30px FontAwesome; text-align:center; color:var(--d);
            -webkit-font-smoothing:antialiased;
            background:color-mix(in srgb, var(--d) 12%, #fff);
            transition:transform .18s ease;
        }
        html body.admin-layout .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover,
        html body #header .top-nav .main-nav > li > ul.dropdown-menu > li > a:hover{
            background:color-mix(in srgb, var(--d) 9%, #fff) !important; color:var(--d) !important;
        }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li > a:hover::before{ transform:scale(1.1); }
        html body :is(#header .top-nav, .top-nav) .main-nav > li > ul.dropdown-menu > li.active > a{ box-shadow:inset 0 0 0 1px var(--d); }
    }
    @media (min-width:768px) and (max-width:1599px){
        html body.admin-layout .top-nav .main-nav > li:not(.nav-bell) > a,
        html body #header .top-nav .main-nav > li:not(.nav-bell) > a{ margin:0 1px; padding:0 8px !important; border-radius:10px; }
        html body.admin-layout .top-nav .main-nav > li.nav-logout > a,
        html body #header .top-nav .main-nav > li.nav-logout > a{ padding:0 10px !important; margin-right:8px; }
    }
    @keyframes mtMenuIn{ from{ opacity:0; transform:translateY(8px); } to{ opacity:1; transform:none; } }
    @media (prefers-reduced-motion:reduce){
        html body :is(#header .top-nav, .top-nav) .main-nav *, html body :is(#header .top-nav, .top-nav) .main-nav *::before{ animation:none !important; transition:none !important; }
    }
</style>
<style>
    /* top menu: an icon per dropdown link, matched by its URL (a link with no rule gets a chevron) */
    @media (min-width:768px){
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/email_templates"]{ --i:"\f003"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/sms_templates"]{ --i:"\f27b"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/map_icons"]{ --i:"\f041"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/device_icons"]{ --i:"\f1b9"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/sensor_icons"]{ --i:"\f0e4"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/device_expenses_types"]{ --i:"\f0d6"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/pages"]{ --i:"\f0f6"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/device_config"]{ --i:"\f011"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/apn_config"]{ --i:"\f012"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/diem_rates"]{ --i:"\f1ec"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/regions"]{ --i:"\f0ac"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/sub_regions"]{ --i:"\f0e8"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/sliders"]{ --i:"\f03e"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/companies"]{ --i:"\f0f7"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/command_templates"]{ --i:"\f120"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/checklist_template"]{ --i:"\f046"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/custom_fields/device"]{ --i:"\f022"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/custom_fields/user"]{ --i:"\f0c0"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/custom_fields/task"]{ --i:"\f0ae"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/forwards"]{ --i:"\f064"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/popups"]{ --i:"\f24d"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/secondary_credentials"]{ --i:"\f084"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/device_models"]{ --i:"\f10b"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/email_settings"]{ --i:"\f0e0"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/main_server_settings"]{ --i:"\f233"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/report_types"]{ --i:"\f080"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/billing"]{ --i:"\f007"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/billing/gateways"]{ --i:"\f09d"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/ports"]{ --i:"\f1e6"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/languages"]{ --i:"\f1ab"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/blocked_ips"]{ --i:"\f05e"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/tools"]{ --i:"\f0ad"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/plugins"]{ --i:"\f12e"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/sensor_groups"]{ --i:"\f247"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/sms_gateway"]{ --i:"\f086"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/device_plan"]{ --i:"\f073"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/external_url"]{ --i:"\f08e"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/device_type"]{ --i:"\f1b3"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/device_type_imei"]{ --i:"\f02a"; }
        html body :is(#header .top-nav, .top-nav) .main-nav .dropdown-menu a[href*="/admin/model_change_logs"]{ --i:"\f1da"; }
    }
</style>
