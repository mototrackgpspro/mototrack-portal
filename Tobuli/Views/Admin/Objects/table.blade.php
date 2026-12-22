<div class="table_error" data-total="{{ $items->total() }}"></div>
<div class="table-responsive mt-sticky-wrap">
    <table class="table table-list mt-sticky-actions" data-toggle="multiCheckbox">
        <thead>
        <tr>
            @php
                $multiActions = [];
                if (Auth::User()->perm('devices', 'remove')) {
                    $multiActions = array_merge($multiActions, ['do_destroy' => trans('admin.delete_selected')]);
                }
                if (Auth::User()->perm('devices', 'edit')) {
                    if (Auth::User()->isAdmin()) {
                        $multiActions['bulk_payment'] = trans('admin.bulk_payment');   // payments: admin only
                    }
                    $multiActions = array_merge($multiActions, [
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
            {!! tableHeader('Customer') !!}
            {!! tableHeaderSort($items->sorting, 'devices.imei', 'validation.attributes.imei') !!}
            {!! tableHeader('Device Phone') !!}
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
            {!! tableHeaderSort($items->sorting, 'devices.created_at', 'Created at') !!}
            {!! tableHeaderSort($items->sorting, 'devices.updated_at', 'Updated at') !!}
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
                    @php
                        $mtOwners = $item->users->filter(function ($u) {
                            return !in_array((int) $u->group_id, [1, 3, 5, 6, 7], true) && auth()->user()->can('show', $u);
                        });
                        if ($mtOwners->isEmpty()) {
                            $mtOwners = $item->users->filter(function ($u) {
                                return auth()->user()->can('show', $u);
                            });
                        }
                    @endphp
                    <td class="user-list">
                        @foreach ($mtOwners as $mtu)
                            @php
                                $mtName = $mtu->client ? trim(($mtu->client->first_name ?? '') . ' ' . ($mtu->client->last_name ?? '')) : '';
                            @endphp
                            <div title="{{ $mtu->email }}">
                                <b>{{ $mtName !== '' ? $mtName : $mtu->email }}</b>
                                @if ($mtu->phone_number)
                                    <div style="font-size:12px;font-weight:bold;color:#000">{{ $mtu->phone_number }}</div>
                                @endif
                                <div style="font-size:11px;color:#6b7280" title="Last login">
                                    Last login: {{ $mtu->isLoggedBefore() ? Formatter::time()->format($mtu->loged_at) : 'Never' }}
                                </div>
                            </div>
                        @endforeach
                    </td>
                    <td>
                        {{ $item->imei }}
                    </td>
                    <td>
                        {{ $item->sim_number }}
                    </td>
                    <td>
                        {{ $item->protocol }}
                    </td>
                    <td style="text-align: center">
                        @php
                            // MotoTrack (admin list only): an expired device is labelled Expired, its dot keeps the colour of
                            // its real connection - the status worked out on an unsaved copy without the expiry date
                            $__expired = $item->active && $item->isExpired();
                            if ($__expired) {
                                $__copy = clone $item;
                                $__copy->expiration_date = null;
                                $__st = $__copy->getLiveStatus();
                            } else {
                                $__st = $item->getStatus();
                            }
                        @endphp
                        <span
                                class="device-status"
                                style="background-color: {{ $item->getStatusColor($__st) }}"
                                data-toggle="tooltip"
                                title="{{ $__expired ? 'Expired' : trans("global.{$__st}") }}">
                        </span>
                        {{-- MotoTrack: the status in words too - devices can have their own colours, so a colour alone is ambiguous --}}
                        {{-- MotoTrack: words by colour - green = Moving, red = Online, yellow = Idling, black = Offline --}}
                        <div style="font-size:11px;line-height:1.2;margin-top:3px;color:{{ $__expired ? '#dc2626' : '#6b7280' }};">{{ $__expired ? 'Expired' : (['online' => 'Moving', 'ack' => 'Online', 'engine' => 'Idling', 'offline' => 'Offline'][$__st] ?? trans("global.{$__st}")) }}</div>
                    </td>
                    <td>
                        {{-- MotoTrack (admin list): the raw last connection, also for expired devices (the server_time accessor hides it for them) --}}
                        @php $__lastConn = $item->getServerTime(); @endphp
                        {{ $__lastConn ? (substr($__lastConn, 0, 4) == '0000' ? '-' : Formatter::time()->format($__lastConn)) : trans('front.not_connected') }}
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
                            @if (Auth::User()->isAdmin() && !in_array($item->id, $paidDeviceIds ?? []))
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

                    <td style="white-space:nowrap;">{{ $item->created_at ? Formatter::time()->human($item->created_at) : '-' }}</td>
                    <td style="white-space:nowrap;">{{ $item->updated_at ? Formatter::time()->human($item->updated_at) : '-' }}</td>

                    {{-- MotoTrack: every action as an icon button in the row (no dropdown); hover shows the name --}}
                    <td class="actions mt-row-actions">
                        <div class="mt-act-row">
                            @if( Auth::User()->perm('devices', 'edit') )
                                <a href="javascript:" class="mt-act" title="{{ trans('global.edit') }}" data-modal="devices_edit"
                                   data-url="{{ route("devices.edit", [$item->id, 1]) }}"><i class="fa fa-pencil"></i></a>
                            @endif
                            @if( Auth::User()->isAdmin() || Auth::User()->able('configure_device') )
                                <a href="javascript:" class="mt-act" title="Activation command" data-modal="device_config"
                                   data-url="{{ route('device_config.index', ['device_id' => $item->id]) }}"><i class="fa fa-bolt"></i></a>
                                <a href="javascript:" class="mt-act" title="SMS commands" data-modal="device_sms_command"
                                   data-url="{{ route('device_config.sms_command', [$item->id]) }}"><i class="fa fa-commenting-o"></i></a>
                            @endif
                            @if( Auth::User()->perm('devices', 'view') )
                                <a href="{{ route('devices.follow_map', [$item->id]) }}" class="mt-act" title="{{ trans('front.follow') }}"
                                   onClick="dialogWindow(event, '{{$item->name}}');"><i class="fa fa-crosshairs"></i></a>
                                <a href="javascript:" class="mt-act" title="QR code &amp; live link" data-modal="device_live_link"
                                   data-url="{{ route('admin.objects.live_link', $item->id) }}"><i class="fa fa-qrcode"></i></a>
                                <a href="javascript:" class="mt-act" title="{{ trans('front.positions_backups') }}"
                                   data-modal="device_positions_backups"
                                   data-url="{{ route('admin.objects.positions_backups.index', $item->id) }}"><i class="fa fa-history"></i></a>
                                {{-- certificate: admin always, every other user only with the "device_certificate" permission --}}
                                @if( Auth::User()->isAdmin() || Auth::User()->perm('device_certificate', 'view') )
                                    <a href="{{ route('admin.objects.certificate', ['id' => $item->id]) }}" class="mt-act" title="Generate Certificate"><i class="fa fa-certificate"></i></a>
                                @endif
                            @endif
                            @if( Auth::User()->perm('devices', 'edit') && $item->app_uuid )
                                <a href="{{ route("devices.do_reset_app_uuid", $item->id) }}" class="mt-act" title="{{ trans('front.reset_app_uuid') }}"><i class="fa fa-refresh"></i></a>
                            @endif
                            @if( Auth::User()->perm('devices', 'edit') && $item->active )
                                <a href="javascript:" class="mt-act mt-act-warn" title="{{ trans('admin.inactivate_selected') }}" data-modal="device_deactivate"
                                   data-url="{{ route('admin.objects.deactivate_modal', ['id' => $item->id]) }}"><i class="fa fa-ban"></i></a>
                            @endif
                            @if( Auth::User()->perm('devices', 'remove') )
                                <a href="javascript:" class="mt-act mt-act-danger" title="{{ trans('global.delete') }}" data-modal="devices_delete"
                                   data-url="{{ route("devices.do_destroy", ['id' => $item->id]) }}"><i class="fa fa-trash-o"></i></a>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        @else
            <tr class="">
                <td class="no-data" colspan="17">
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

<style>
    /* MotoTrack: row action icon buttons */
    td.mt-row-actions { white-space: nowrap; width: 1%; }
    .mt-act-row { display: inline-flex; align-items: center; gap: 4px; }
    .mt-act {
        display: inline-flex; align-items: center; justify-content: center;
        width: 30px; height: 30px; border-radius: 8px;
        border: 1px solid #e4e7ec; background: #fff; color: #475467;
        font-size: 14px; text-decoration: none !important;
        transition: background .15s, color .15s, border-color .15s;
    }
    .mt-act:hover, .mt-act:focus { background: #fff1f2; border-color: #fecdd3; color: #e11d2e; }
    .mt-act-warn { color: #b54708; }
    .mt-act-warn:hover { background: #fffaeb; border-color: #fedf89; color: #b54708; }
    .mt-act-danger { color: #e11d2e; }
    .mt-act-danger:hover { background: #e11d2e; border-color: #e11d2e; color: #fff; }
</style>

<style>
    /* MotoTrack: the Actions column stays fixed on the right, the rest of the table scrolls under it */
    .table-responsive.mt-sticky-wrap{ overflow-x:auto !important; max-width:100%; }
    table.mt-sticky-actions > thead > tr > th:last-child,
    table.mt-sticky-actions > tbody > tr > td.mt-row-actions{
        position:sticky; right:0; z-index:2;
        background-color:#fff;
        box-shadow:-8px 0 10px -8px rgba(17,24,39,.25);
        border-left:1px solid #eef0f3;
    }
    table.mt-sticky-actions > thead > tr > th:last-child{ z-index:3; }
</style>
<script>
    (function () {
        // the fixed cells must not be see-through: give each one the colour of its own row / header
        function solid(el) {
            var node = el;
            while (node && node.nodeType === 1) {
                var c = getComputedStyle(node).backgroundColor;
                if (c && c !== 'transparent' && c !== 'rgba(0, 0, 0, 0)') return c;
                node = node.parentElement;
            }
            return '#fff';
        }
        document.querySelectorAll('table.mt-sticky-actions').forEach(function (table) {
            table.querySelectorAll('thead > tr > th:last-child, tbody > tr > td.mt-row-actions').forEach(function (cell) {
                var prev = cell.previousElementSibling;
                cell.style.backgroundColor = solid(prev || cell.parentElement);
            });
        });
    })();
</script>
