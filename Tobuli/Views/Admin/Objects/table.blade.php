<div class="table_error"></div>
<div class="table-responsive">
    <table class="table table-list" data-toggle="multiCheckbox">
        <thead>
        <tr>
            @php
                $multiActions = [];
                if (Auth::User()->perm('devices', 'remove')) {
                    $multiActions = array_merge($multiActions, ['do_destroy' => trans('admin.delete_selected')]);
                }
                if (Auth::User()->perm('devices', 'edit')) {
                    $multiActions = array_merge($multiActions, [
                        'bulk_payment' => trans('admin.bulk_payment'),
                        'assign' => trans('admin.assign_selected'),
                        'set_active' => trans('admin.activate_selected'),
                        'set_inactive' => trans('admin.inactivate_selected')
                    ]);
                }
            @endphp

            @if( $multiActions )
                {!! tableHeaderCheckall($multiActions) !!}
            @endif
            {!! tableHeader('validation.attributes.active') !!}
            {!! tableHeaderSort($items->sorting, 'devices.name', 'validation.attributes.name') !!}
            {!! tableHeaderSort($items->sorting, 'devices.imei', 'validation.attributes.imei') !!}
            {!! tableHeaderSort($items->sorting, 'traccar_devices.protocol', 'validation.attributes.device_protocol') !!}
            {!! tableHeader('global.online', 'style="text-align:center;"') !!}
            {!! tableHeaderSort($items->sorting, 'traccar_devices.server_time', 'admin.last_connection') !!}

            @if (Auth::user()->can('view', new \Tobuli\Entities\Device(), 'expiration_date'))
                    {!! tableHeaderSort($items->sorting, 'expiration_date', 'validation.attributes.expiration_date') !!}
            @endif

            {!! tableHeader('admin.plan_status') !!}
            {!! tableHeader('Warranty') !!}
            {!! tableHeader('Payment Status') !!}
            {!! tableHeader('Payment') !!}
            {!! tableHeader('validation.attributes.user') !!}
            {!! tableHeader('admin.actions', 'style="text-align: right;"') !!}
        </tr>
        </thead>

        <tbody>
        @if (count($collection = $items->getCollection()))
            @foreach ($collection as $item)
                <tr>
                    @if( $multiActions )
                        <td>
                            <div class="checkbox">
                                <input type="checkbox" value="{!! $item->id !!}">
                                <label></label>
                            </div>
                        </td>
                    @endif
                    <td>
                        <span class="label label-sm label-{!! $item->active ? 'success' : 'danger' !!}">
                            {!! $item->active ? 'Active' : 'Inactive' !!}
                        </span>
                    </td>
                    <td>
                        {{ $item->name }}
                    </td>
                    <td>
                        {{ $item->imei }}
                    </td>
                    <td>
                        {{ $item->protocol }}
                    </td>
                    <td style="text-align: center">
                        <span
                                class="device-status"
                                style="background-color: {{ $item->getStatusColor() }}"
                                data-toggle="tooltip"
                                title="{{ trans("global.{$item->getStatus()}") }}">
                        </span>
                    </td>
                    <td>
                        {{ $item->server_time ? (substr($item->server_time, 0, 4) == '0000' ? '-' : Formatter::time()->format($item->server_time)) : trans('front.not_connected') }}
                    </td>
                    @if (Auth::user()->can('view', $item, 'expiration_date'))
                        <td>
                            @if ($item->hasExpireDate())
                                @php
                                    $__expTs   = \Carbon\Carbon::parse($item->expiration_date, config('app.timezone'))->getTimestamp();
                                    $__left    = $__expTs - time();
                                    $__days    = intdiv(abs($__left), 86400);
                                    $__hours   = intdiv(abs($__left) % 86400, 3600);
                                    $__mins    = intdiv(abs($__left) % 3600, 60);
                                    if ($__left <= 0)            { $__cls = 'expired'; }
                                    elseif ($__left <= 3*86400)  { $__cls = 'critical'; }
                                    elseif ($__left <= 7*86400)  { $__cls = 'soon'; }
                                    elseif ($__left <= 30*86400) { $__cls = 'month'; }
                                    else                         { $__cls = 'safe'; }
                                    if ($__left <= 0) {
                                        $__txt = $__days ? "Expired {$__days}d ago" : 'Expired today';
                                    } elseif ($__days >= 1) {
                                        $__txt = $__days . 'd ' . $__hours . 'h left';
                                    } else {
                                        $__txt = $__hours . 'h ' . $__mins . 'm left';
                                    }
                                @endphp
                                <div class="exp-date">{{ Formatter::time()->human($item->expiration_date) }}</div>
                                <span class="exp-cd exp-{{ $__cls }}" data-exp-ts="{{ $__expTs }}">{{ $__txt }}</span>
                            @else
                                <div class="exp-date">{{ trans('front.unlimited') }}</div>
                                <span class="exp-cd exp-unlimited">No expiry</span>
                            @endif
                        </td>
                    @endif

                    @if (Auth::user()->can('view', $item, 'expiration_date'))
                        <td>
                            @if ($item->isExpired())
                                <span class="label label-danger">{{ trans('admin.expired') }}</span>
                            @elseif ($item->isExpiringSoon(7))
                                <span class="label label-warning">{{ trans('admin.expiring_soon') }}</span>
                            @elseif ($item->hasExpireDate())
                                <span class="label label-success">{{ trans('admin.active') }}</span>
                            @else
                                <span class="label label-info">{{ trans('front.unlimited') }}</span>
                            @endif
                        </td>
                    @endif

                    <td>
                        @if ($item->warranty_date)
                            @php
                                $warrantyEnd = \Carbon\Carbon::parse($item->warranty_date)->startOfDay();
                                $warrantyDays = (int) now()->startOfDay()->diffInDays($warrantyEnd, false);
                            @endphp
                            <span title="{{ $warrantyEnd->format('Y-m-d') }}" class="label label-sm label-{{ $warrantyDays < 0 ? 'danger' : ($warrantyDays <= 30 ? 'warning' : 'success') }}">
                                @if ($warrantyDays < 0)
                                    Expired {{ abs($warrantyDays) }} {{ abs($warrantyDays) == 1 ? 'day' : 'days' }} ago
                                @elseif ($warrantyDays == 0)
                                    Ends today
                                @else
                                    {{ $warrantyDays }} {{ $warrantyDays == 1 ? 'day' : 'days' }} left
                                @endif
                            </span>
                        @else
                            -
                        @endif
                    </td>

                    @if (Auth::user()->can('view', $item, 'expiration_date'))
                        <td>
                            @if (in_array($item->id, $paidDeviceIds ?? []))
                                <span class="label label-success">Paid</span>
                            @else
                                <span class="label label-danger">Due</span>
                            @endif
                        </td>
                    @endif

                    @if (Auth::user()->perm('devices', 'edit'))
                        <td style="white-space:nowrap;">
                            @if (!in_array($item->id, $paidDeviceIds ?? []))
                                <a href="{{ route('payments.devices', ['device_id' => [$item->id]]) }}"
                                   class="btn btn-xs btn-success">
                                    <i class="fa fa-credit-card"></i> Pay
                                </a>
                            @endif
                            <button type="button" class="btn btn-xs btn-default pay-link-copy"
                                    data-link="{{ app(\Tobuli\Services\PaymentLinkService::class)->url($item) }}"
                                    title="Copy payment link">
                                <i class="fa fa-link"></i> <span>Link</span>
                            </button>
                        </td>
                    @else
                        <td></td>
                    @endif

                        @php
                        $userList = $item->users->filter(function($value){
                            return auth()->user()->can('show', $value);
                        })->implode('email', ', ');
                        @endphp


                    <td class="user-list" title="{{ $userList }}">
                        {{ $userList }}
                    </td>


                    <td class="actions">
                        <div class="btn-group dropdown droparrow" data-position="fixed">
                            <i class="btn icon edit" data-toggle="dropdown" aria-haspopup="true"
                               aria-expanded="true"></i>
                            <ul class="dropdown-menu mt-actions-menu">
                                @if( Auth::User()->perm('devices', 'edit') )
                                    <li>
                                        <a href="javascript:" data-modal="devices_edit"
                                           data-url="{{ route("devices.edit", [$item->id, 1]) }}">
                                            {{ trans('global.edit') }}
                                        </a>
                                    </li>
                                @endif
                                @if( Auth::User()->isAdmin() || Auth::User()->able('configure_device') )
                                    <li>
                                        <a href="javascript:" data-modal="device_config"
                                           data-url="{{ route('device_config.index', ['device_id' => $item->id]) }}">
                                            Activation command
                                        </a>
                                    </li>
                                    {{-- MotoTrack: GT06 SMS commands (list in config/mt_sms_commands.php) --}}
                                    <li role="separator" class="divider"></li>
                                    <li class="dropdown-header">SMS commands</li>
                                    @foreach(config('mt_sms_commands', []) as $smsGroup)
                                        @foreach($smsGroup as $smsKey => $smsItem)
                                            @if(! empty($smsItem['menu']))
                                                <li>
                                                    <a href="javascript:" data-modal="device_sms_command"
                                                       data-url="{{ route('device_config.sms_command', [$item->id, $smsKey]) }}"
                                                       @if(! empty($smsItem['danger'])) style="color:#e11d2e" @endif>
                                                        {{ $smsItem['label'] }}
                                                    </a>
                                                </li>
                                            @endif
                                        @endforeach
                                    @endforeach
                                    <li>
                                        <a href="javascript:" data-modal="device_sms_command"
                                           data-url="{{ route('device_config.sms_command', [$item->id]) }}">
                                            All SMS commands...
                                        </a>
                                    </li>
                                    <li role="separator" class="divider"></li>
                                @endif
                                @if( Auth::User()->perm('devices', 'edit') && $item->active )
                                    <li>
                                        <a href="javascript:" data-modal="device_deactivate"
                                           data-url="{{ route('admin.objects.deactivate_modal', ['id' => $item->id]) }}">
                                            {{ trans('admin.inactivate_selected') }}
                                        </a>
                                    </li>
                                @endif
                                @if( Auth::User()->perm('devices', 'view') )
                                    {{-- certificate: admin always, every other user only with the "device_certificate" permission --}}
                                    @if( Auth::User()->isAdmin() || Auth::User()->perm('device_certificate', 'view') )
                                        <li>
                                            <a href="{{ route('admin.objects.certificate', ['id' => $item->id]) }}">
                                                Generate Certificate
                                            </a>
                                        </li>
                                    @endif
                                    <li>
                                        <a href="{{ route('devices.follow_map', [$item->id]) }}" onClick="dialogWindow(event, '{{$item->name}}');" >
                                            {{ trans('front.follow') }}
                                        </a>
                                    </li>
                                @endif
                                @if(Auth::User()->perm('devices', 'view'))
                                    <li>
                                        <a href="javascript:"
                                           data-modal="device_positions_backups"
                                           data-url="{{ route('admin.objects.positions_backups.index', $item->id) }}">
                                            {{ trans('front.positions_backups') }}
                                        </a>
                                    </li>
                                @endif
                                @if( Auth::User()->perm('devices', 'edit') && $item->app_uuid )
                                    <li>
                                        <a href="{{ route("devices.do_reset_app_uuid", $item->id) }}">
                                            {{ trans('front.reset_app_uuid') }}
                                        </a>
                                    </li>
                                @endif
                                @if( Auth::User()->perm('devices', 'remove') )
                                    <li>
                                        <a href="javascript:" data-modal="devices_delete"
                                           data-url="{{ route("devices.do_destroy", ['id' => $item->id]) }}">
                                            {{ trans('global.delete') }}
                                        </a>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    </td>
                </tr>
            @endforeach
        @else
            <tr class="">
                <td class="no-data" colspan="10">
                    {!! trans('admin.no_data') !!}
                </td>
            </tr>
        @endif
        </tbody>
    </table>
</div>

@include('admin::Layouts.partials.pagination', ['limitChoice' => 1])

<style>
    .exp-date{ white-space:nowrap; }
    .exp-cd{ display:inline-flex; align-items:center; gap:5px; margin-top:4px; padding:2px 9px; border-radius:999px; font-size:11px; font-weight:700; white-space:nowrap; color:var(--c); background:var(--bg); }
    .exp-cd::before{ content:""; width:7px; height:7px; border-radius:50%; background:var(--c); }
    .exp-cd.exp-expired  { --c:#b91c1c; --bg:#fee2e2; }
    .exp-cd.exp-critical { --c:#dc2626; --bg:#fee2e2; }
    .exp-cd.exp-critical::before{ animation:expPulse 1.2s ease-in-out infinite; }
    .exp-cd.exp-soon     { --c:#c2410c; --bg:#ffedd5; }
    .exp-cd.exp-month    { --c:#a16207; --bg:#fef9c3; }
    .exp-cd.exp-safe     { --c:#15803d; --bg:#dcfce7; }
    .exp-cd.exp-unlimited{ --c:#4f46e5; --bg:#e0e7ff; }
    @keyframes expPulse{ 0%,100%{ opacity:1; } 50%{ opacity:.25; } }
</style>
<script>
    (function () {
        // copy per-device payment link (event delegation: works after the table reloads)
        if (!window.__payLinkCopyBound) {
            window.__payLinkCopyBound = true;
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('.pay-link-copy');
                if (!btn) return;
                e.preventDefault();
                var link = btn.getAttribute('data-link'), label = btn.querySelector('span');
                function done(ok) {
                    btn.classList.remove('btn-default');
                    btn.classList.add(ok ? 'btn-success' : 'btn-danger');
                    label.textContent = ok ? 'Copied!' : 'Copy failed';
                    setTimeout(function () {
                        btn.classList.remove('btn-success', 'btn-danger');
                        btn.classList.add('btn-default');
                        label.textContent = 'Link';
                    }, 1800);
                }
                function fallback() {
                    var ta = document.createElement('textarea');
                    ta.value = link; ta.style.position = 'fixed'; ta.style.opacity = '0';
                    document.body.appendChild(ta); ta.select();
                    var ok = false; try { ok = document.execCommand('copy'); } catch (err) {}
                    document.body.removeChild(ta);
                    if (!ok) window.prompt('Copy the payment link:', link);
                    done(ok);
                }
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(link).then(function () { done(true); }, fallback);
                } else {
                    fallback();
                }
            });
        }
    })();

    (function () {
        function fmt(left) {
            var a = Math.abs(left), d = Math.floor(a / 86400), h = Math.floor(a % 86400 / 3600), m = Math.floor(a % 3600 / 60);
            if (left <= 0) return d ? 'Expired ' + d + 'd ago' : 'Expired today';
            return d >= 1 ? d + 'd ' + h + 'h left' : h + 'h ' + m + 'm left';
        }
        function cls(left) {
            if (left <= 0) return 'exp-expired';
            if (left <= 3 * 86400) return 'exp-critical';
            if (left <= 7 * 86400) return 'exp-soon';
            if (left <= 30 * 86400) return 'exp-month';
            return 'exp-safe';
        }
        function tick() {
            var now = Math.floor(Date.now() / 1000);
            document.querySelectorAll('.exp-cd[data-exp-ts]').forEach(function (el) {
                var left = parseInt(el.getAttribute('data-exp-ts'), 10) - now;
                el.textContent = fmt(left);
                el.className = 'exp-cd ' + cls(left);
            });
        }
        tick();
        if (!window.__expCountdownTimer) {
            window.__expCountdownTimer = setInterval(tick, 60000);
        }
    })();
</script>

{{-- MotoTrack: keep the Actions menu fully on screen. The page's own code puts the menu at a fixed position
     below the button; for rows near the bottom it then runs off the screen. After it is shown we place it
     ourselves: below the button if it fits, otherwise above it, otherwise on the bigger side with a scroll bar.
     An open menu is found by being visible (works whatever class the dropdown uses), and the final place is
     measured and corrected, so it also works inside scrolled / transformed table containers. --}}
<style>
    .mt-actions-menu { overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }
</style>
<script>
    (function () {
        if (window.__mtActionsMenuFix3) {
            return;
        }
        window.__mtActionsMenuFix3 = true;

        var GAP = 8;

        function set(el, prop, value) {
            el.style.setProperty(prop, value, 'important');
        }

        function isOpen(group, menu) {
            if (group.classList.contains('open') || group.classList.contains('show') || menu.classList.contains('show')) {
                return true;
            }
            var r = menu.getBoundingClientRect();
            return r.height > 0 && window.getComputedStyle(menu).display !== 'none';
        }

        function place(group) {
            if (!group) {
                return;
            }
            var toggle = group.querySelector('[data-toggle="dropdown"]');
            var menu = group.querySelector('.dropdown-menu');
            if (!toggle || !menu || !isOpen(group, menu)) {
                return;
            }

            group.classList.remove('up');
            set(menu, 'max-height', 'none');
            set(menu, 'overflow-y', 'auto');
            set(menu, 'position', 'fixed');
            set(menu, 'bottom', 'auto');
            set(menu, 'right', 'auto');
            set(menu, 'margin', '0');

            var viewH = window.innerHeight;
            var viewW = window.innerWidth;
            var t = toggle.getBoundingClientRect();
            var height = menu.scrollHeight;
            var width = menu.offsetWidth;
            var below = viewH - t.bottom - GAP;
            var above = t.top - GAP;
            var top, maxH = null;

            if (height <= below) {
                top = t.bottom + 2;
            } else if (height <= above) {
                top = t.top - height - 2;
            } else if (above > below) {
                maxH = Math.max(120, above - 2);
                top = Math.max(GAP, t.top - maxH - 2);
            } else {
                top = t.bottom + 2;
                maxH = Math.max(120, below);
            }

            if (maxH !== null) {
                set(menu, 'max-height', maxH + 'px');
            }

            var left = Math.max(GAP, Math.min(t.right - width, viewW - width - GAP));
            set(menu, 'top', top + 'px');
            set(menu, 'left', left + 'px');

            // a parent with transform / filter moves "fixed" elements: measure and correct
            var r = menu.getBoundingClientRect();
            var dy = top - r.top, dx = left - r.left;
            if (Math.abs(dy) > 1 || Math.abs(dx) > 1) {
                set(menu, 'top', (top + dy) + 'px');
                set(menu, 'left', (left + dx) + 'px');
            }

            // last safety: never let the bottom leave the screen
            r = menu.getBoundingClientRect();
            if (r.bottom > viewH - GAP) {
                set(menu, 'max-height', Math.max(120, viewH - GAP - r.top) + 'px');
            }
        }

        function later(group) {
            [0, 30, 100, 250].forEach(function (ms) {
                setTimeout(function () { place(group); }, ms);
            });
        }

        $(document).on('shown.bs.dropdown show.bs.dropdown', 'td.actions .btn-group, td.actions .dropdown', function () {
            later(this);
        });
        $(document).on('click', 'td.actions [data-toggle="dropdown"]', function () {
            later(this.closest('.btn-group, .dropdown'));
        });
        // close an open menu when the page scrolls, so it never floats away from its row
        $(window).on('scroll', function () {
            $('td.actions .btn-group').each(function () {
                var menu = this.querySelector('.dropdown-menu');
                if (menu && isOpen(this, menu)) {
                    $(this).find('[data-toggle="dropdown"]').dropdown('toggle');
                }
            });
        });
    })();
</script>
