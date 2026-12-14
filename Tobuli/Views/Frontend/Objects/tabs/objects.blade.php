<div class="tab-pane-header mt-objects-header">
    {{-- MotoTrack: status tiles (All / Running / Idling / Stopped / Inactive) - click one to filter the list --}}
    <div id="mt-status-bar" class="mt-tiles-wrap" data-img-base="{{ asset('images/mt-vehicles') }}/">
        <a href="javascript:" class="mt-tiles-arrow mt-left" data-dir="-1" title="Scroll">&lsaquo;</a>
        <div class="mt-tiles">
            <span class="mt-tile mt-t-all active" data-mode="all" title="All devices"><b id="mt-cnt-all">0</b><small>All</small></span>
            <span class="mt-tile mt-t-running" data-mode="running" title="Moving"><b id="mt-cnt-running">0</b><small>Running</small></span>
            <span class="mt-tile mt-t-idle" data-mode="idle" title="Engine on, standing"><b id="mt-cnt-idle">0</b><small>Idling</small></span>
            <span class="mt-tile mt-t-stopped" data-mode="stopped" title="Stopped"><b id="mt-cnt-stopped">0</b><small>Stopped</small></span>
            <span class="mt-tile mt-t-inactive" data-mode="inactive" title="Offline, expired or never connected"><b id="mt-cnt-inactive">0</b><small>Inactive</small></span>
        </div>
        <a href="javascript:" class="mt-tiles-arrow mt-right" data-dir="1" title="Scroll">&rsaquo;</a>
    </div>

    <div class="mt-search-row">
    <label class="mt-search-label">{{ trans('global.device') }}</label>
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

                <a href="javascript:" class="btn btn-default mt-hbtn" id="mt-refresh" title="Refresh list"><i class="mt-ico mt-ico-refresh"></i></a>
                <a href="javascript:" class="btn btn-default mt-hbtn" id="mt-fullscreen" title="Full screen"><i class="mt-ico mt-ico-expand"></i></a>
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
    </div>{{-- .mt-search-row --}}

    <div class="mt-list-tools">
        <a href="javascript:" id="mt-eye" title="Show / hide all devices on the map"><i class="mt-ico mt-ico-eye"></i></a>
        <a href="javascript:" id="mt-fit" title="Show all devices on the map"><i class="mt-ico mt-ico-target"></i></a>
        <a href="javascript:" id="mt-sort" title="Sort A-Z">Devices <i class="mt-ico mt-ico-sort"></i></a>
    </div>

    <script>
    (function () {
        var mode = 'all', sortOn = false, seq = 0, timer = null, counts = null, countsAt = 0;
        var base = (document.getElementById('mt-status-bar') || {}).getAttribute ? document.getElementById('mt-status-bar').getAttribute('data-img-base') : '/images/mt-vehicles/';

        // ---- shared helpers (the vehicle details panel uses them too) ----
        function stateOf(o) {
            if (!o || o.expired) return 'offline';
            switch (o.online) {
                case 'online': return 'running';
                case 'engine': return 'idle';
                case 'ack':    return 'stopped';
                default:       return 'offline';   // offline, blocked, never connected
            }
        }
        function typeOf(li, name) {
            var g = '';
            if (li) {
                var head = $(li).closest('.group').find('.group-title').first();
                g = ' ' + $.trim(head.text()).toUpperCase() + ' ';
                if (/(BIKE|MOTOR|SCOOT)/.test(g)) return 'bike';
                if (/(TRUCK|LORRY|PICKUP|VAN|BUS|COVERED)/.test(g)) return 'truck';
                if (/(CAR|PRIVATE|SEDAN|JEEP|MICRO)/.test(g)) return 'car';
                return li.getAttribute('data-mt-type') || 'car';
            }
            var t = ' ' + String(name || '').toUpperCase().replace(/[^A-Z0-9]+/g, ' ') + ' ';
            if (/ (BIKE|MOTOR ?CYCLE|MOTORBIKE|SCOOTY|SCOOTER|HA|LA) /.test(t)) return 'bike';
            if (/ (TRUCK|LORRY|PICKUP|PICK UP|COVERED VAN|VAN|BUS|TA|DA|NA|MA|THA|BA|JA|JHA) /.test(t)) return 'truck';
            return 'car';
        }
        function imgOf(type, state) { return base + type + '_' + state + '.webp'; }
        window.mtVehicle = { state: stateOf, type: typeOf, img: imgOf };

        // exact counters from the server (includes devices that never connected and expired devices, both counted inactive)
        function fetchCounts() {
            if (!window.app || !app.urls || !app.urls.devicesSidebar) return;
            countsAt = Date.now();
            $.getJSON(app.urls.devicesSidebar.replace('objects/sidebar', 'objects/sidebar/counts'), function (r) {
                counts = r;
                showCounts(states());
            });
        }

        // the numbers come from the server (exactly the devices of the chosen account); the map's own data is only
        // used until the first answer arrives - in one account the map can also hold devices of other accounts
        function showCounts(st) {
            var c = counts && counts.running !== undefined ? counts : null;
            $('#mt-cnt-running').text(c ? c.running : st.running);
            $('#mt-cnt-idle').text(c ? c.idle : st.idle);
            $('#mt-cnt-stopped').text(c ? c.stopped : st.stopped);
            $('#mt-cnt-all').text(counts ? counts.all : st.all);
            $('#mt-cnt-inactive').text(counts ? counts.offline : st.offline);
        }

        function ready() { return window.jQuery && window.app && app.devices && app.devices.getItems && document.getElementById('ajax-items'); }

        function states() {
            var r = {running: 0, idle: 0, stopped: 0, offline: 0, all: 0, map: {}, opts: {}};
            $.each(app.devices.getItems() || [], function (i, d) {
                if (!d || !d.options) return;
                var o = d.options(), s = stateOf(o);
                r.map[o.id] = s;
                r.opts[o.id] = o;
                r[s]++;
                r.all++;
            });
            return r;
        }

        function cls($el, prefix, value) {
            var c = prefix + value;
            if (!$el.hasClass(c)) {
                $el.removeClass(prefix + 'on ' + prefix + 'off ' + prefix + 'na').addClass(c);
            }
        }

        // picture, dot, speed and IGN / GPS / PWR of one row from the live device data
        function decorate(li, o, s) {
            var type = typeOf(li), $li = $(li);
            if (li.getAttribute('data-mt-state') !== s || li.getAttribute('data-mt-type-cur') !== type) {
                li.setAttribute('data-mt-state', s);
                li.setAttribute('data-mt-type-cur', type);
                $li.find('.mt-veh img').attr('src', imgOf(type, s));
                $li.find('.mt-dot').attr('class', 'mt-dot mt-st-' + s);
            }
            var speed = s === 'running' ? Math.round(parseFloat(o.speed) || 0) : 0;
            var $b = $li.find('.mt-spd b');
            if ($b.text() !== String(speed)) $b.text(speed);

            var ign = s === 'offline' ? 'na' : (o.engine_status === true ? 'on' : (o.engine_status === false ? 'off' : 'na'));
            var gps = s === 'offline' ? 'na' : 'on';
            var pwr = s === 'offline' ? 'na' : (o.power_cut ? 'off' : 'on');
            $li.find('.mt-flag').each(function () {
                var $f = $(this), v = $f.hasClass('mt-ign') ? ign : ($f.hasClass('mt-gps') ? gps : pwr);
                if (!$f.hasClass(v)) $f.removeClass('on off na').addClass(v);
            });
        }

        function apply() {
            var st = states();
            showCounts(st);
            if (Date.now() - countsAt > 15000) fetchCounts();

            var $items = $('#ajax-items li[data-device-id]');

            $items.each(function () {
                var id = $(this).attr('data-device-id'), s = st.map[id], show = true;
                if (s === undefined) s = this.getAttribute('data-mt-state') || 'offline';   // not on the map: the state the list was drawn with
                if (st.opts[id]) decorate(this, st.opts[id], s);
                if (mode !== 'all') show = (mode === 'inactive' ? 'offline' : mode) === s;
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
            $('#mt-status-bar .mt-tile').on('click', function () {
                mode = $(this).data('mode');
                $('#mt-status-bar .mt-tile').removeClass('active');
                $(this).addClass('active');
                apply();
            });

            $('#mt-status-bar .mt-tiles-arrow').on('click', function () {
                var box = $('#mt-status-bar .mt-tiles')[0];
                if (box) box.scrollBy({left: 120 * (+$(this).data('dir')), behavior: 'smooth'});
            });

            $('#mt-sort').on('click', function () { sortOn = !sortOn; $(this).toggleClass('on', sortOn); apply(); });

            $('#mt-refresh').on('click', function () {
                var $i = $(this).find('i').addClass('mt-spin');
                countsAt = 0;
                app.devices.list(function () { apply(); $i.removeClass('mt-spin'); });
                setTimeout(function () { $i.removeClass('mt-spin'); }, 5000);
            });

            $('#mt-fullscreen').on('click', function () {
                try {
                    if (document.fullscreenElement) document.exitFullscreen();
                    else document.documentElement.requestFullscreen();
                } catch (e) {}
            });

            $('#mt-fit').on('click', function () {
                try {
                    if (app.devices.enableFitBounds) app.devices.enableFitBounds();
                    if (app.devices.fitBounds) app.devices.fitBounds(true);
                } catch (e) {}
            });

            var hidden = false;
            $('#mt-eye').on('click', function () {
                hidden = !hidden;
                hidden ? app.devices.hide() : app.devices.show();
                $(this).toggleClass('on', hidden).find('i').toggleClass('mt-ico-eye', !hidden).toggleClass('mt-ico-eye-slash', hidden);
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
