<style>
    /* ===== admin-style icon rail (objects page, admin only) ===== */

    /* offset everything right by rail width while rail is open */
    body.adminrail-open #usersPanel{ left:96px; }
    body.adminrail-open #sidebar{ left:96px; }
    body.adminrail-open.userpanel-open #sidebar{ left:346px; }
    @media(min-width:768px){ body.adminrail-open.userpanel-open #sidebar{ left:396px; } }
    @media(min-width:992px){ body.adminrail-open.userpanel-open #sidebar{ left:426px; } }

    /* map resizes side-by-side with the rail */
    body.adminrail-open #mapWrap{
        left:96px;
        width:calc(100% - 96px);
    }

    /* when the rail is collapsed, everything returns to default */
    body.rail-collapsed #usersPanel{ left:0; }
    body.rail-collapsed #sidebar{ left:0; }
    body.rail-collapsed.userpanel-open #sidebar{ left:250px; }
    @media(min-width:768px){ body.rail-collapsed.userpanel-open #sidebar{ left:300px; } }
    @media(min-width:992px){ body.rail-collapsed.userpanel-open #sidebar{ left:330px; } }
    body.rail-collapsed #mapWrap{ left:0; width:100%; }

    /* users panel collapsed alongside rail (users panel partial forces sidebar left:0) */
    body.adminrail-open #usersPanel.collapsed + #sidebar{ left:96px!important; }
    body.rail-collapsed #usersPanel.collapsed + #sidebar{ left:0!important; }

    /* when sidebar is collapsed, show its .btn-collapse on the rail's right edge */
    body.adminrail-open #sidebar.collapsed .btn-collapse{ left:0px; }
    body.rail-collapsed #sidebar.collapsed .btn-collapse{ left:0; }
    body.adminrail-open.userpanel-open #sidebar.collapsed .btn-collapse{ left:0px; }

    /* when users panel is collapsed, show its .btn-collapse on the rail's right edge */
    body.adminrail-open #usersPanel.collapsed .btn-collapse{ left:0px; }
    body.rail-collapsed #usersPanel.collapsed .btn-collapse{ left:0; }
    body.adminrail-open.sidebar-collapsed #usersPanel.collapsed .btn-collapse{ left:0px; }

    /* rail — exact copy of the admin panel .icon-rail */
    #adminRail{
        position:absolute;
        z-index:1001;
        bottom:0;
        left:0;
        top: 56px;
        height:auto;
        width:96px;
        background:#fff;
        flex-shrink:0;
        display:flex;
        flex-direction:column;
        align-items:center;
        padding-top:14px;
        border-right:1px solid #e3e7ee;
        -webkit-transition:width .3s ease;
        transition:width .3s ease;
    }
    #adminRail.collapsed{
        width:0;
        border-right:none;
    }
    #adminRail.collapsed .rail-item{ display:none; }

    /* collapse button — identical to sidebar .btn-collapse */
    #adminRail .btn-collapse{
        position:absolute;
        z-index:1001;
        left:100%;
        top:30%;
        width:20px;
        height:40px;
        line-height:40px;
        -webkit-box-shadow:3px 0 7px rgba(0,0,0,.175);
        box-shadow:3px 0 7px rgba(0,0,0,.175);
    }
    #adminRail .btn-collapse:before{
        left:0;
        bottom:100%;
        border-bottom:20px solid #f9f9f9;
        border-right:20px solid transparent;
    }
    #adminRail .btn-collapse:after{
        left:0;
        top:100%;
        border-top:20px solid #f9f9f9;
        border-right:20px solid transparent;
    }
    #adminRail .btn-collapse i:before{ content:"\e926"; }
    #adminRail.collapsed .btn-collapse i:before{ content:"\e944"; }

    /* rail items — exact copy of the admin panel .rail-item */
    #adminRail .rail-item{
        width:80px;
        text-align:center;
        padding:14px 0;
        color:#7c8aa0;
        font-size:11.5px;
        font-weight:600;
        border-radius:8px;
        margin-bottom:8px;
        display:block;
        text-decoration:none;
        box-sizing:border-box;
        white-space:nowrap;
    }
    #adminRail .rail-item i{ display:block; font-size:20px; margin-bottom:6px; }
    #adminRail .rail-item:hover:not(.active){ background:#f5f8fc; color:#123a6b; text-decoration:none; }
    #adminRail .rail-item.active{
        background:#2f7bd1;
        color:#fff;
        box-shadow:0 4px 10px rgba(47,123,209,.35);
    }

    /* rail dropdown — same as admin panel .rail-dropdown */
    #adminRail .rail-dropdown{ position:relative; width:80px; margin-bottom:8px; }
    #adminRail .rail-dropdown .rail-item{ width:100%; margin-bottom:0; }
    #adminRail .rail-dropdown .rail-item:hover:not(.active){ background:#f5f8fc; color:#123a6b; }
    #adminRail .rail-dropdown .dropdown-menu{
        left:88px; top:0; width:180px;
        border:1px solid #e3e7ee; border-radius:6px;
        box-shadow:0 6px 16px rgba(0,0,0,.14);
        padding:4px 0; background:#fff;
    }
    #adminRail .rail-dropdown .dropdown-menu > li{ display:block; margin:0; }
    #adminRail .rail-dropdown .dropdown-menu > li > a{
        display:flex; align-items:center; gap:10px; text-align:left;
        padding:9px 14px; color:#23324a; font-size:12.5px; font-weight:500;
        border-left:2px solid transparent; text-decoration:none; border-radius:0;
    }
    #adminRail .rail-dropdown .dropdown-menu > li > a > i{
        font-size:13px; width:14px; text-align:center; color:#7c8aa0; margin:0;
    }
    #adminRail .rail-dropdown .dropdown-menu > li > a:hover,
    #adminRail .rail-dropdown .dropdown-menu > li > a:focus{ background:#eaf2fc; color:#123a6b; }
    #adminRail .rail-dropdown .dropdown-menu > li > a:hover > i{ color:#2f7bd1; }
    #adminRail .rail-dropdown .dropdown-menu > li.active > a{
        color:#2f7bd1; font-weight:600; border-left-color:#2f7bd1; background:#eaf2fc;
    }
    #adminRail .rail-dropdown .dropdown-menu > li.active > a > i{ color:#2f7bd1; }

/* rail icons — same FontAwesome glyphs as the admin panel rail */
    #adminRail .rail-item i.fa{
        font-family:FontAwesome;
        font-style:normal;
        font-weight:normal;
        line-height:1;
    }
    #adminRail .fa-th-large:before{ content:"\f009"; }
    #adminRail .fa-bar-chart:before{ content:"\f080"; }
    #adminRail .fa-file-text-o:before{ content:"\f0f6"; }
    #adminRail .fa-list-alt:before{ content:"\f022"; }
    #adminRail .fa-users:before{ content:"\f0c0"; }
    #adminRail .fa-th-list:before{ content:"\f00b"; }
    #adminRail .fa-tachometer:before{ content:"\f0e4"; }
    #adminRail .fa-sign-out:before{ content:"\f08b"; }
    #adminRail .fa-road:before{ content:"\f018"; }
    #adminRail .fa-map-pin:before{ content:"\f041"; }
    #adminRail .fa-exchange:before{ content:"\f0ec"; }
    #adminRail .fa-map-marker:before{ content:"\f041"; }
    #adminRail .fa-clock-o:before{ content:"\f017"; }

    /* hide sidebar & rail menu on mobile devices */
    @media (max-width:767px){
        #adminRail{ display:none!important; }
        #sidebar{ display:none!important; }
        body.adminrail-open #usersPanel{ left:0!important; }
        body.adminrail-open #mapWrap{ left:0; width:100%; }
    }
</style>

<div id="adminRail">
    @include('Frontend.Layouts.partials.rail_menu')
</div>

<script>
    window.app = window.app || {};

    app.toggleUsersPanel = function() {
        var panel = document.getElementById('usersPanel');
        var btn = document.getElementById('railTogglePanel');
        panel.classList.toggle('collapsed');
        btn.classList.toggle('active', !panel.classList.contains('collapsed'));
        app.updateCssState();
    };

    app.toggleSidebarBtn = function() {
        app.changeSetting('toggleSidebar');
        app.updateCssState();
    };

    app.updateCssState = function() {
        var panel = document.getElementById('usersPanel');
        var sb = document.getElementById('sidebar');
        if (!panel || !sb) return;
        var btnPanel = document.getElementById('railTogglePanel');
        var btnSidebar = document.getElementById('railToggleSidebar');
        if (btnPanel) btnPanel.classList.toggle('active', !panel.classList.contains('collapsed'));
        if (btnSidebar) btnSidebar.classList.toggle('active', !sb.classList.contains('collapsed'));
        // sync body classes for CSS selectors targeting collapsed states
        document.body.classList.toggle('sidebar-collapsed', sb.classList.contains('collapsed'));
        document.body.classList.toggle('userspanel-collapsed', panel.classList.contains('collapsed'));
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