<style>
    /* ===== admin sidebar on the objects (map) page — same as the admin panel sidebar,
       wide (icon + label) and collapsible to a narrow icon strip ===== */
    body.adminrail-open{ --rail-cur:calc(var(--brand-w, 240px) + 4px); }
    body.adminrail-open.rail-narrow{ --rail-cur:68px; }

    /* everything to the right of the rail is offset by its current width */
    body.adminrail-open #usersPanel{ left:var(--rail-cur); }
    body.adminrail-open #sidebar{ left:var(--rail-cur); }
    body.adminrail-open.userpanel-open #sidebar{ left:calc(var(--rail-cur) + 250px); }
    @media(min-width:768px){ body.adminrail-open.userpanel-open #sidebar{ left:calc(var(--rail-cur) + 300px); } }
    @media(min-width:992px){ body.adminrail-open.userpanel-open #sidebar{ left:calc(var(--rail-cur) + 330px); } }
    body.adminrail-open #usersPanel.collapsed + #sidebar{ left:var(--rail-cur)!important; }

    /* map resizes side-by-side with the rail */
    body.adminrail-open #mapWrap{
        left:var(--rail-cur);
        width:calc(100% - var(--rail-cur));
    }

    body.adminrail-open #usersPanel,
    body.adminrail-open #sidebar,
    body.adminrail-open #mapWrap{ transition:left .2s ease, width .2s ease; }

    /* collapse handles of the panels stay attached to their own edge */
    body.adminrail-open #sidebar.collapsed .btn-collapse{ left:0px; }
    body.adminrail-open.userpanel-open #sidebar.collapsed .btn-collapse{ left:0px; }
    body.adminrail-open #usersPanel.collapsed .btn-collapse{ left:0px; }
    body.adminrail-open.sidebar-collapsed #usersPanel.collapsed .btn-collapse{ left:0px; }

    /* the rail */
    #adminRail{
        position:absolute;
        z-index:1001;
        bottom:0;
        left:0;
        top:var(--topnav-h, 56px);
        height:auto;
        width:var(--rail-cur, 220px);
        background:#fff;
        display:flex;
        flex-direction:column;
        align-items:stretch;
        padding:10px 12px;
        box-sizing:border-box;
        border-right:1px solid #e3e7ee;
        overflow-y:auto;
        overflow-x:hidden;
        transition:width .2s ease, padding .2s ease;
    }

    #adminRail .rail-toggle{
        display:flex;
        align-items:center;
        gap:12px;
        width:100%;
        padding:10px 14px;
        margin:0 0 10px;
        border:none;
        border-bottom:1px solid #e3e7ee;
        border-radius:0;
        background:transparent;
        color:#7c8aa0;
        font-size:12px;
        font-weight:600;
        text-transform:uppercase;
        letter-spacing:.5px;
        cursor:pointer;
        outline:none;
        white-space:nowrap;
    }
    #adminRail .rail-toggle:hover{ color:#123a6b; }
    #adminRail .rail-toggle i{ font-size:16px; width:20px; text-align:center; flex-shrink:0; }
    #adminRail .rail-toggle .rail-label{ flex:1; text-align:left; }

    #adminRail .rail-item{
        display:flex;
        align-items:center;
        gap:12px;
        width:100%;
        padding:11px 14px;
        margin-bottom:6px;
        color:#23324a;
        font-size:var(--ui-font, 14px);
        font-weight:600;
        border-radius:8px;
        text-decoration:none;
        white-space:nowrap;
        overflow:hidden;
        box-sizing:border-box;
    }
    #adminRail .rail-item i{ font-size:var(--ui-icon, 17px); width:20px; text-align:center; flex-shrink:0; color:#7c8aa0; margin:0; }
    #adminRail .rail-item .rail-label{ overflow:hidden; text-overflow:ellipsis; }
    #adminRail .rail-item:hover:not(.active){ background:#f5f8fc; color:#123a6b; text-decoration:none; }
    #adminRail .rail-item:hover:not(.active) i{ color:#2f7bd1; }
    #adminRail .rail-item.active{
        background:#2f7bd1;
        color:#fff;
        box-shadow:0 4px 10px rgba(47,123,209,.35);
    }
    #adminRail .rail-item.active i{ color:#fff; }

    /* narrow (collapsed) state */
    body.rail-narrow #adminRail{ padding:10px 8px; }
    body.rail-narrow #adminRail .rail-label,
    body.rail-narrow #adminRail .rail-caret{ display:none; }
    body.rail-narrow #adminRail .rail-toggle,
    body.rail-narrow #adminRail .rail-item{ justify-content:center; padding-left:0; padding-right:0; gap:0; }

    /* rail icons — FontAwesome glyphs (template CSS has the font but not all classes) */
    #adminRail i.fa{
        font-family:FontAwesome;
        font-style:normal;
        font-weight:normal;
        line-height:1;
        -webkit-font-smoothing:antialiased;
    }
    #adminRail .fa-bars:before{ content:"\f0c9"; }
    #adminRail .fa-angle-double-left:before{ content:"\f100"; }
    #adminRail .fa-users:before{ content:"\f0c0"; }
    #adminRail .fa-tachometer:before{ content:"\f0e4"; }
    #adminRail .fa-sign-out:before{ content:"\f08b"; }
    #adminRail .fa-play-circle:before{ content:"\f144"; }
    /* icons used by the shared admin menu */
    #adminRail .fa-th-large:before{ content:"\f009"; }
    #adminRail .fa-bar-chart:before{ content:"\f080"; }
    #adminRail .fa-angle-right:before{ content:"\f105"; }
    #adminRail .fa-money:before{ content:"\f0d6"; }
    #adminRail .fa-car:before{ content:"\f1b9"; }
    #adminRail .fa-bell:before{ content:"\f0f3"; }
    #adminRail .fa-sliders:before{ content:"\f1de"; }
    #adminRail .fa-cubes:before{ content:"\f1b3"; }
    #adminRail .fa-calendar:before{ content:"\f073"; }
    #adminRail .fa-clock-o:before{ content:"\f017"; }
    #adminRail .fa-map-marker:before{ content:"\f041"; }
    #adminRail .fa-list-alt:before{ content:"\f022"; }
    #adminRail .fa-road:before{ content:"\f018"; }
    #adminRail .fa-map-pin:before{ content:"\f276"; }
    #adminRail .fa-exchange:before{ content:"\f0ec"; }
    #adminRail .fa-tint:before{ content:"\f043"; }
    #adminRail .fa-paper-plane:before{ content:"\f1d8"; }
    #adminRail .fa-credit-card:before{ content:"\f09d"; }
    #adminRail .fa-hourglass-half:before{ content:"\f252"; }

    /* "My report" dropdown — same look as the admin panel. The rail scrolls, so the
       submenu is positioned with JS (position:fixed) to fly out beside the rail. */
    #adminRail .rail-dropdown{ position:relative; width:100%; margin-bottom:6px; }
    #adminRail .rail-dropdown .rail-item{ margin-bottom:0; }
    #adminRail .rail-dropdown .rail-item .rail-caret{ margin-left:auto; font-size:11px; width:auto; }
    #adminRail .rail-dropdown .dropdown-menu{
        position:fixed; z-index:2000; width:210px; max-height:calc(100vh - 20px); overflow-y:auto;
        border:1px solid #e3e7ee; border-radius:6px; box-shadow:0 6px 16px rgba(0,0,0,.14);
        padding:4px 0; margin:0; background:#fff;
    }
    #adminRail .rail-dropdown .dropdown-menu > li{ display:block; margin:0; }
    #adminRail .rail-dropdown .dropdown-menu > li > a{
        display:flex; align-items:center; gap:10px; text-align:left; padding:9px 14px;
        color:#23324a; font-size:12.5px; font-weight:500; border-left:2px solid transparent;
        text-decoration:none; border-radius:0; white-space:nowrap;
    }
    #adminRail .rail-dropdown .dropdown-menu > li > a > i{ font-size:13px; width:14px; text-align:center; color:#7c8aa0; margin:0; display:inline-block; }
    #adminRail .rail-dropdown .dropdown-menu > li.active > a{ font-weight:600; }

    /* hide sidebar & rail menu on mobile devices */
    @media (max-width:767px){
        #adminRail{ display:none!important; }
        #sidebar{ display:none!important; }
        body.adminrail-open #usersPanel{ left:0!important; }
        body.adminrail-open #mapWrap{ left:0; width:100%; }
    }
</style>

<script>
    // map page: the menu rail starts collapsed (icons only) unless the user opened it in this browser
    (function () {
        var saved = null;
        try { saved = localStorage.getItem('mt_rail_narrow'); } catch (e) {}
        if (saved !== '0') document.body.classList.add('rail-narrow');
    })();
</script>

<div id="adminRail">
    <button type="button" class="rail-toggle" id="railToggle" title="Collapse / expand menu">
        <i class="fa fa-bars"></i><span class="rail-label">Menu</span><i class="fa fa-angle-double-left rail-caret"></i>
    </button>
    @include('Frontend.Layouts.partials.rail_menu')
    @include('Frontend.Layouts.partials.rail_watermark')
</div>

<script>
    window.app = window.app || {};

    app.toggleUsersPanel = function() {
        var panel = document.getElementById('usersPanel');
        var btn = document.getElementById('railTogglePanel');
        if (!panel) return;   // normal users have no Accounts panel
        panel.classList.toggle('collapsed');
        if (btn) btn.classList.toggle('active', !panel.classList.contains('collapsed'));
        app.updateCssState();
    };

    // collapse / expand the rail (remembered per browser, shared with the admin panel).
    // Kept outside `app` on purpose: app.js later runs `var app = {...}`, which replaces the object.
    window.mtToggleRail = function() {
        var narrow = !document.body.classList.contains('rail-narrow');
        document.body.classList.toggle('rail-narrow', narrow);
        try { localStorage.setItem('mt_rail_narrow', narrow ? '1' : '0'); } catch (e) {}
        // let Leaflet re-measure the map once the width transition has finished
        setTimeout(function() {
            try { window.dispatchEvent(new Event('resize')); } catch (e) {}
        }, 250);
    };

    app.toggleRail = window.mtToggleRail;
    (function () {
        var btn = document.getElementById('railToggle');
        if (btn) btn.addEventListener('click', function (e) { e.preventDefault(); window.mtToggleRail(); });
    })();

    app.toggleSidebarBtn = function() {
        app.changeSetting('toggleSidebar');
        app.updateCssState();
    };

    app.updateCssState = function() {
        var panel = document.getElementById('usersPanel');
        var sb = document.getElementById('sidebar');
        if (!sb) return;
        var btnPanel = document.getElementById('railTogglePanel');
        var btnSidebar = document.getElementById('railToggleSidebar');
        if (btnPanel && panel) btnPanel.classList.toggle('active', !panel.classList.contains('collapsed'));
        if (btnSidebar) btnSidebar.classList.toggle('active', !sb.classList.contains('collapsed'));
        // sync body classes for CSS selectors targeting collapsed states
        document.body.classList.toggle('sidebar-collapsed', sb.classList.contains('collapsed'));
        document.body.classList.toggle('userspanel-collapsed', !panel || panel.classList.contains('collapsed'));
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', app.updateCssState);
    } else {
        app.updateCssState();
    }

    // Rail "My report" dropdown — plain click toggle
    (function () {
        function initRailDropdown() {
            var $rail = $('#railReportDropdown');
            if (!$rail.length) return;
            var $menu = $rail.children('.dropdown-menu');
            function positionMenu() {
                var item = $rail.children('.rail-item').get(0);
                var rail = document.getElementById('adminRail');
                if (!item || !rail) return;
                var r = item.getBoundingClientRect();
                var left = rail.getBoundingClientRect().right + 8;
                var top = Math.max(10, Math.min(r.top, window.innerHeight - $menu.outerHeight() - 10));
                $menu.css({ left: left + 'px', top: top + 'px' });
            }
            $('#adminRail').on('scroll', function () { $rail.removeClass('open'); });
            $(window).on('resize', function () { $rail.removeClass('open'); });
            $rail.on('click', '> .rail-item', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var isOpen = $rail.hasClass('open');
                $('.rail-dropdown.open').not($rail).removeClass('open');
                $rail.toggleClass('open', !isOpen);
                if (!isOpen) positionMenu();
            });
            $rail.on('click', '.dropdown-menu a', function () {
                $rail.removeClass('open');
            });
            $(document).on('click', function (e) {
                if (!$(e.target).closest('#railReportDropdown').length) {
                    $rail.removeClass('open');
                }
            });
        }
        if (typeof $ !== 'undefined') {
            initRailDropdown();
        } else {
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof $ !== 'undefined') initRailDropdown();
            });
        }
    })();
</script>