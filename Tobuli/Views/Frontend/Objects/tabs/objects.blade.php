<div class="tab-pane-header">
    <div class="form">
        <div class="input-group">
            <div class="form-group search">
                {!!Form::text('search', null, ['class' => 'form-control', 'placeholder' => trans('front.search'), 'autocomplete' => 'off'])!!}
            </div>
            <span class="input-group-btn">
                {{--
                <button class="btn btn-default" type="button">
                    <i class="icon filter"></i>
                </button>
                --}}
                <?php /*
                <button class="btn btn-primary" type="button"  data-url="{!! \Tobuli\Lookups\Tables\DevicesLookupTable::route('index') !!}" data-modal="devices_lookup">
                    <i class="icon lookup"></i>
                </button>
                */ ?>

                @if ( settings('plugins.object_listview.status') && Auth::User()->perm('devices', 'view') )
                    <a href="{{ route('objects.listview') }}" class="btn btn-primary" target="_blank">
                        <i class="icon list"></i>
                    </a>
                @endif

                @if (isAdmin())
                @if (Auth::User()->perm('custom_device_add', 'view'))
                    <a class="btn btn-primary" href="{!!route('register.step.create', 'device')!!}">
                        <i class="icon add"></i>
                    </a>
                @else
                    @php
                        $actions = [];
                        if (Auth::User()->perm('devices', 'edit')) {
                            $actions[] = [
                               'url' => route('devices.create'),
                               'modal' => 'devices_create',
                               'title' => trans('front.devices'),
                            ];
                        }
                        if (settings('plugins.beacons.status') && Auth::User()->perm('beacons', 'edit')) {
                            $actions[] = [
                               'url' => route('beacons.create'),
                               'modal' => 'beacons_create',
                               'title' => trans('front.beacons'),
                            ];
                        }
                    @endphp

                    <div class="btn-group" id="device_add_btn">
                    @if (count($actions) > 1)
                            <button class="btn btn-primary dropdown-toggle" data-toggle="dropdown">
                                <i class="icon add"></i>
                            </button>
                            <ul class="dropdown-menu pull-left">
                                @foreach($actions as $action)
                                <li>
                                    <a href="javascript:" data-url="{{ $action['url'] }}" data-modal="{{ $action['modal'] }}">
                                        {{ $action['title'] }}
                                    </a>
                                </li>
                                @endforeach
                            </ul>

                    @elseif(count($actions) > 0)
                        <button class="btn btn-primary"
                                type="button"
                                data-url="{{ $actions[0]['url'] }}"
                                data-modal="{{ $actions[0]['modal'] }}">
                            <i class="icon add"></i>
                        </button>
                    @endif
                    </div>
                @endif
                @endif
            </span>
        </div>
    </div>
    {{-- MotoTrack: device counters + online / offline filter --}}
    <div id="mt-status-bar" class="mt-status-bar">
        <span class="mt-chip" data-mode="all" title="All devices (expired devices are not listed)">All <b id="mt-cnt-all">0</b></span>
        <span class="mt-chip mt-on active" data-mode="online" title="Online devices (moving, stopped, ignition on)"><i class="mt-dot"></i> Online <b id="mt-cnt-on">0</b></span>
        <span class="mt-chip mt-off" data-mode="offline" title="Offline devices"><i class="mt-dot"></i> Offline <b id="mt-cnt-off">0</b></span>
        <span class="mt-tools">
            <a href="javascript:" id="mt-eye" title="Show / hide all devices on the map"><i class="fa fa-eye"></i></a>
            <a href="javascript:" id="mt-sort" title="Sort A-Z"><i class="fa fa-sort-alpha-asc"></i></a>
            <a href="javascript:" id="mt-refresh" title="Refresh list"><i class="fa fa-refresh"></i></a>
        </span>
    </div>
    <style>
        .mt-status-bar{display:flex;align-items:center;gap:6px;padding:6px 8px 2px;flex-wrap:nowrap}
        .mt-status-bar .mt-chip{cursor:pointer;user-select:none;font-size:12px;line-height:1;padding:5px 8px;border-radius:6px;background:#f3f4f6;color:#374151;white-space:nowrap}
        .mt-status-bar .mt-chip b{font-weight:600}
        .mt-status-bar .mt-chip.active{background:#e7eef8;color:#0b4ca3;box-shadow:inset 0 0 0 1px #0b4ca3}
        .mt-status-bar .mt-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:2px}
        .mt-status-bar .mt-on .mt-dot{background:#16a34a}
        .mt-status-bar .mt-off .mt-dot{background:#ee193d}
        .mt-status-bar .mt-tools{margin-left:auto;display:flex;gap:10px;align-items:center}
        .mt-status-bar .mt-tools a{color:#0b4ca3;font-size:15px;text-decoration:none}
        .mt-status-bar .mt-tools a.on{color:#ee193d}
    </style>
    <script>
    (function () {
        var mode = 'online', sortOn = false, seq = 0, timer = null, counts = null, countsAt = 0;

        // exact counters from the server (includes devices that never connected; expired are left out)
        function fetchCounts() {
            if (!window.app || !app.urls || !app.urls.devicesSidebar) return;
            countsAt = Date.now();
            $.getJSON(app.urls.devicesSidebar.replace('objects/sidebar', 'objects/sidebar/counts'), function (r) {
                counts = r;
                showCounts();
            });
        }

        function showCounts(st) {
            var c = counts || (st && {all: st.on + st.off, online: st.on, offline: st.off});
            if (!c) return;
            $('#mt-cnt-all').text(c.all);
            $('#mt-cnt-on').text(c.online);
            $('#mt-cnt-off').text(c.offline);
        }

        function ready() { return window.jQuery && window.app && app.devices && app.devices.getItems && document.getElementById('ajax-items'); }

        function isOffline(o) { return !o || o.online == null || o.online === 'offline' || o.online === 'blocked'; }

        function states() {
            var r = {on: 0, off: 0, map: {}};
            $.each(app.devices.getItems() || [], function (i, d) {
                if (!d || !d.options) return;
                var o = d.options();
                if (o.expired) { r.map[o.id] = 'expired'; return; }   // expired devices are never listed
                var off = isOffline(o);
                r.map[o.id] = off;
                off ? r.off++ : r.on++;
            });
            return r;
        }

        function apply() {
            var st = states();
            showCounts(st);
            if (Date.now() - countsAt > 15000) fetchCounts();

            var $items = $('#ajax-items li[data-device-id]');

            $items.each(function () {
                var id = $(this).attr('data-device-id'), off = st.map[id], show = true;
                if (off === 'expired' || this.getAttribute('data-expired') === '1') show = false;
                else if (mode !== 'all') show = (mode === 'offline') === (off === undefined ? true : off);   // never connected = offline
                this.style.display = show ? '' : 'none';
                if (this.getAttribute('data-mt-i') === null) this.setAttribute('data-mt-i', ++seq);
            });

            // sorting inside each loaded group
            $('#ajax-items ul.group-list').each(function () {
                var $ul = $(this), rows = $ul.children('li[data-device-id]').get();
                rows.sort(function (a, b) {
                    if (sortOn) {
                        return $.trim($('[data-device="name"]', a).text()).localeCompare($.trim($('[data-device="name"]', b).text()), undefined, {numeric: true, sensitivity: 'base'});
                    }
                    return (+a.getAttribute('data-mt-i')) - (+b.getAttribute('data-mt-i'));
                });
                var changed = false, cur = $ul.children('li[data-device-id]').get();
                for (var i = 0; i < rows.length; i++) if (rows[i] !== cur[i]) { changed = true; break; }
                if (changed) $.each(rows, function (i, li) { $ul.append(li); });
            });

            // hide groups that have nothing to show for the chosen filter
            $('#ajax-items .group').each(function () {
                var $li = $(this).find('li[data-device-id]');
                var any = $li.filter(function () { return this.style.display !== 'none'; }).length;
                $(this).css('display', (mode !== 'all' && $li.length && !any) ? 'none' : '');
            });
        }

        function later() { clearTimeout(timer); timer = setTimeout(apply, 150); }

        function init() {
            $('#mt-status-bar .mt-chip').on('click', function () {
                mode = $(this).data('mode');
                $('#mt-status-bar .mt-chip').removeClass('active');
                $(this).addClass('active');
                apply();
            });

            $('#mt-sort').on('click', function () { sortOn = !sortOn; $(this).toggleClass('on', sortOn); apply(); });

            $('#mt-refresh').on('click', function () { app.devices.list(function () { apply(); }); });

            var hidden = false;
            $('#mt-eye').on('click', function () {
                hidden = !hidden;
                hidden ? app.devices.hide() : app.devices.show();
                $(this).toggleClass('on', hidden).find('i').attr('class', hidden ? 'fa fa-eye-slash' : 'fa fa-eye');
            });

            if (window.MutationObserver) {
                new MutationObserver(later).observe(document.getElementById('ajax-items'), {childList: true, subtree: true});
            }
            setInterval(apply, 5000);   // live status changes (offline timeouts, new fixes)
            apply();
        }

        var tries = 0, wait = setInterval(function () {
            if (ready()) { clearInterval(wait); init(); }
            else if (++tries > 200) clearInterval(wait);
        }, 150);
    })();
    </script>
</div>

<div class="tab-pane-body">
    <div id="ajax-items"></div>
</div>