<style>
    /* ===== admin-only user list panel (objects page) ===== */
    /* offset sidebar when panel is open */
    body.userpanel-open #sidebar{ left:250px; }
    @media(min-width:768px){ body.userpanel-open #sidebar{ left:300px; } }
    @media(min-width:992px){ body.userpanel-open #sidebar{ left:330px; } }

    /* when panel collapsed, sidebar returns to original left */
    #usersPanel.collapsed + #sidebar{ left:0!important; }
    #usersPanel.collapsed ~ #sidebar{ left:0!important; }
    body.adminrail-open #usersPanel.collapsed ~ #sidebar{ left:var(--rail-cur)!important; }

    /* panel — same dimensions as #sidebar, above it so the toggle is visible */
    #usersPanel{
        position:absolute;
        z-index:1000;
        bottom:0;
        left:0;
        top:43px;
        height:auto;
        width:250px;
        background:#fff;
        border-right:1px solid #d9d9d9;
        display:flex;
        flex-direction:column;
        -webkit-transition:width .3s ease;
        transition:width .3s ease;
    }
    @media(min-width:768px){ #usersPanel{ width:300px; } }
    @media(min-width:992px){ #usersPanel{ width:330px; } }

    /* collapsed state */
    #usersPanel.collapsed{ width:0; padding:0; }
    #usersPanel.collapsed .users-panel-header,
    #usersPanel.collapsed .users-panel-list{ overflow:hidden; opacity:0; pointer-events:none; }

    /* collapse button — identical to sidebar .btn-collapse */
    #usersPanel .btn-collapse{
        position:absolute;
        z-index:1001;
        left:100%;
        top:42%;
        width:20px;
        height:40px;
        line-height:40px;
        -webkit-box-shadow:3px 0 7px rgba(0,0,0,.175);
        box-shadow:3px 0 7px rgba(0,0,0,.175);
    }
    #usersPanel .btn-collapse:before{
        left:0;
        bottom:100%;
        border-bottom:20px solid #f9f9f9;
        border-right:20px solid transparent;
    }
    #usersPanel .btn-collapse:after{
        left:0;
        top:100%;
        border-top:20px solid #f9f9f9;
        border-right:20px solid transparent;
    }
    #usersPanel .btn-collapse i:before{ content:"\e926"; }
    #usersPanel.collapsed .btn-collapse i:before{ content:"\e944"; }
    #usersPanel .users-panel-header{
        flex-shrink:0;
        padding:10px 14px;
        font-size:13px;
        font-weight:700;
        color:var(--text-dark, #23324a);
        border-bottom:1px solid #e3e7ee;
        background:#f7f9fc;
        letter-spacing:.3px;
    }
    #usersPanel .users-panel-list{
        flex:1;
        overflow-y:auto;
        padding:6px 0;
    }
    #usersPanel .user-item{
        display:block;
        padding:7px 14px;
        color:#23324a;
        font-size:12px;
        text-decoration:none;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:ellipsis;
        border-left:3px solid transparent;
    }
    #usersPanel .user-item:hover{ background:#eaf2fc; color:#123a6b; }
    #usersPanel .user-node.active > .user-item{ background:#eaf2fc; color:#123a6b; font-weight:700; border-left-color:#2f7bd1; }
    #usersPanel .user-item.active{ background:#eaf2fc; color:#123a6b; font-weight:700; border-left-color:#2f7bd1; }

    /* ===== user hierarchy tree ===== */
    #usersPanel .user-node .user-caret{
        font-size:10px;
        margin-right:2px;
        color:#7c8aa0;
        display:inline-block;
        -webkit-transition:transform .2s ease;
        transition:transform .2s ease;
    }
    #usersPanel .user-item.open .user-caret{ -webkit-transform:rotate(90deg); transform:rotate(90deg); }
    #usersPanel .user-item .user-count{
        font-weight:400;
        color:#8f9bb3;
        margin-left:4px;
    }
    #usersPanel .user-node.active .user-count{ color:#2f7bd1; }
    #usersPanel .user-children{ margin-left:12px; border-left:1px solid #e3e7ee; padding-left:4px; display:none; }
    #usersPanel .user-children.open{ display:block; }
    #usersPanel .user-node.device-owner > .user-item{ background:#fff4e5; color:#9a3412; font-weight:700; border-left-color:#f97316; }
    #usersPanel .users-panel-search{ padding:6px 10px; border-bottom:1px solid #e3e7ee; }
    #usersPanel .users-panel-search input{ border:1px solid #d9d9d9; border-radius:3px; padding:5px 8px; font-size:12px; width:100%; outline:none; }
    #usersPanel .users-panel-search input:focus{ border-color:#2f7bd1; }
</style>

<div id="usersPanel" style="top: 56px;">
    <div class="users-panel-header">{!! trans('Account List') !!}</div>
    <a class="btn-collapse" href="javascript:void(0)" onclick="window.mtToggleUsersPanel()" title="Account List"><i></i></a>
    <div class="users-panel-list">
        <div class="users-panel-search">
            <input type="text" id="userPanelSearch" placeholder="Search accounts..." autocomplete="off">
        </div>
        <a href="{{ route('objects.index', ['account' => 'all']) }}" class="user-item {{ ($selected_user_id === 'all') ? 'active' : '' }}">All Accounts<span class="user-count">({{ $user_panel_all['active'] ?? collect($user_panel_users)->sum('active') }}/{{ $user_panel_all['total'] ?? collect($user_panel_users)->sum('total') }})</span></a>
        <div class="user-tree-data">
            @foreach($user_panel_users as $user)
                @include('Frontend.Layouts.partials.user_tree_item', ['user' => $user, 'selected_user_id' => $selected_user_id ?? null])
            @endforeach
        </div>
    </div>
</div>

@php
    // device id -> account ids, so a click on a device can open that account in the tree
    $__leafIds = [];
    $__walk = function ($nodes) use (&$__walk, &$__leafIds) {
        foreach ($nodes as $n) {
            if (!empty($n['children'])) $__walk($n['children']);
            elseif (isset($n['id']) && is_numeric($n['id'])) $__leafIds[] = (int) $n['id'];
        }
    };
    $__walk($user_panel_users ?? []);
    $__deviceOwners = [];
    if ($__leafIds) {
        try {
            foreach (\DB::table('user_device_pivot')->whereIn('user_id', $__leafIds)->get(['user_id', 'device_id']) as $__r) {
                $__deviceOwners[$__r->device_id][] = (int) $__r->user_id;
            }
        } catch (\Throwable $e) {}
    }
@endphp
<script>
    window.mtDeviceOwners = {!! json_encode((object) $__deviceOwners) !!};

    // click on a device in the list -> open its region / sub region in the account list and highlight the account
    window.mtRevealDeviceOwner = function (deviceId) {
        var owners = (window.mtDeviceOwners || {})[deviceId];
        var tree = document.querySelector('#usersPanel .user-tree-data');
        if (!owners || !owners.length || !tree) return;

        var node = null;
        for (var i = 0; i < owners.length && !node; i++) {
            node = tree.querySelector('.user-node[data-user-id="' + owners[i] + '"]');
        }
        if (!node) return;

        // close every branch, then open only the path to this account
        tree.querySelectorAll('.user-children.open').forEach(function (c) { c.classList.remove('open'); });
        tree.querySelectorAll('.user-item.open').forEach(function (c) { c.classList.remove('open'); });
        tree.querySelectorAll('.user-node.device-owner').forEach(function (c) { c.classList.remove('device-owner'); });

        var p = node.parentElement;
        while (p && p !== tree) {
            if (p.classList.contains('user-children')) {
                p.classList.add('open');
                var head = p.previousElementSibling;
                if (head && head.classList.contains('user-item')) head.classList.add('open');
            }
            p = p.parentElement;
        }
        node.classList.add('device-owner');

        var list = document.querySelector('#usersPanel .users-panel-list');
        if (list && node.scrollIntoView) node.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    };

    document.addEventListener('click', function (e) {
        var name = e.target.closest ? e.target.closest('[data-device-id] .name') : null;
        if (!name) return;
        var li = name.closest('[data-device-id]');
        if (li) window.mtRevealDeviceOwner(li.getAttribute('data-device-id'));
    });

    // collapse / expand the account list (like the devices sidebar), remembered per browser
    window.mtToggleUsersPanel = function (collapse) {
        var panel = document.getElementById('usersPanel');
        if (!panel) return;

        if (typeof collapse !== 'boolean') collapse = !panel.classList.contains('collapsed');
        panel.classList.toggle('collapsed', collapse);

        var railBtn = document.getElementById('railTogglePanel');
        if (railBtn) railBtn.classList.toggle('active', !collapse);
        document.body.classList.toggle('userspanel-collapsed', collapse);

        try { localStorage.setItem('mt_users_panel_collapsed', collapse ? '1' : '0'); } catch (e) {}

        // let the map re-measure after the width transition
        setTimeout(function () {
            try { window.dispatchEvent(new Event('resize')); } catch (e) {}
        }, 350);
    };

    (function () {
        var saved = null;
        try { saved = localStorage.getItem('mt_users_panel_collapsed'); } catch (e) {}
        if (saved === '1') window.mtToggleUsersPanel(true);
    })();

    window.toggleUserTree = function(el) {
        var children = el.nextElementSibling;
        if (!children || !children.classList.contains('user-children')) return;
        children.classList.toggle('open');
        el.classList.toggle('open');
    };

    (function() {
        var activeNode = document.querySelector('#usersPanel .user-node.active');
        if (activeNode) {
            var parent = activeNode.parentElement;
            while (parent) {
                if (parent.classList && parent.classList.contains('user-children')) {
                    parent.classList.add('open');
                    var parentNode = parent.parentElement;
                    if (parentNode && parentNode.classList.contains('user-node')) {
                        var caret = parentNode.querySelector(':scope > .user-item');
                        if (caret) caret.classList.add('open');
                    }
                }
                parent = parent.parentElement;
            }
        }

        var input = document.getElementById('userPanelSearch');
        if (!input) return;

        input.addEventListener('input', function() {
            var term = this.value.toLowerCase().trim();
            var tree = document.querySelector('.user-tree-data');
            if (!tree) return;

            var nodes = tree.querySelectorAll(':scope > .user-node');
            if (!term) {
                for (var i = 0; i < nodes.length; i++) { nodes[i].style.display = ''; }
                var ch = tree.querySelectorAll('.user-children');
                for (var i = 0; i < ch.length; i++) { ch[i].classList.remove('open'); }
                return;
            }
            for (var i = 0; i < nodes.length; i++) { filterBranch(nodes[i], term); }
        });

        function filterBranch(node, term) {
            var children = [];
            var childContainer = node.querySelector(':scope > .user-children');
            if (childContainer) {
                var c = childContainer.querySelectorAll(':scope > .user-node');
                for (var i = 0; i < c.length; i++) children.push(c[i]);
            }

            if (!children.length) {
                var item = node.querySelector(':scope > .user-item');
                var txt = item.textContent.toLowerCase() + ' ' + (item.getAttribute('data-search') || '').toLowerCase();
                var match = txt.indexOf(term) >= 0;
                node.style.display = match ? '' : 'none';
                return match;
            }

            var any = false;
            for (var i = 0; i < children.length; i++) {
                if (filterBranch(children[i], term)) any = true;
            }
            if (any) {
                node.style.display = '';
                childContainer.classList.add('open');
            } else {
                node.style.display = 'none';
            }
            return any;
        }
    })();
</script>
