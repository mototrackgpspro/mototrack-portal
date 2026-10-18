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

    /* hide sidebar & rail menu on mobile devices */
    @media (max-width:767px){
        #adminRail{ display:none!important; }
        #sidebar{ display:none!important; }
        body.adminrail-open #usersPanel{ left:0!important; }
        body.adminrail-open #mapWrap{ left:0; width:100%; }
    }
</style>

<script>
    try { if (localStorage.getItem('mt_rail_narrow') === '1') document.body.classList.add('rail-narrow'); } catch (e) {}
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
            $rail.on('click', '> .rail-item', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var isOpen = $rail.hasClass('open');
                $('.rail-dropdown.open').not($rail).removeClass('open');
                $rail.toggleClass('open', !isOpen);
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