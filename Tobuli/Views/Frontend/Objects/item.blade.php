@php
    /** @var \Tobuli\Entities\Device $item */
    // MotoTrack list look: vehicle picture by type (car / truck / bike) and status, speed, IGN / GPS / PWR.
    // Only display values; the live updates of the list keep working through the hidden data-device spans below.
    $__mtStatus = $item->isExpired() ? 'offline' : $item->getStatus();
    $__mtState = ['online' => 'running', 'engine' => 'idle', 'ack' => 'stopped'][$__mtStatus] ?? 'offline';
    // vehicle type rules (bus, pickup, cng, ...) live in Objects/partials/mt_vehicle_types.php
    require_once base_path('Tobuli/Views/Frontend/Objects/partials/mt_vehicle_types.php');
    $__mtManual = mt_vehicle_manual($item);   // type chosen in the device form (wins over name / group)
    $__mtType = mt_vehicle_type_of($item);
    $__mtPic = mt_vehicle_shown($__mtType);   // falls back to car / truck / bike until the type's pictures are added
    $__mtEngine = $__mtState === 'offline' ? null : $item->getEngineStatus();
    $__mtPowerCut = $__mtState !== 'offline' && $item->isPowerCut();
    $__mtSpeed = $__mtState === 'running' ? (int) round((float) $item->getSpeed()) : 0;
@endphp
<li id="list-device-{{ $item->id }}" data-device-id="{{ $item->id }}" data-expired="{{ $item->isExpired() ? 1 : 0 }}" data-mt-type="{{ $__mtType }}"{!! $__mtManual ? ' data-mt-manual="1"' : '' !!} data-mt-state="{{ $__mtState }}">
    <div class="checkbox">
        <input type="checkbox" name="items[{{ $item->id }}]" value="{{ $item->id }}" {{ !empty($item->pivot->active) ? 'checked="checked"' : '' }} onChange="app.devices.active('{{ $item->id }}', this.checked);"/>
        <label></label>
    </div>
    <div class="name" onClick="app.devices.select({{ $item->id }});">
        <span class="mt-veh"><img src="{{ asset('images/mt-vehicles/' . $__mtPic . '_' . $__mtState . '.webp') }}" alt="" loading="lazy"></span>
        <span class="mt-txt">
        <span data-device="name">{{ $item->name }}</span>
        <span class="mt-time-row"><i class="mt-dot mt-st-{{ $__mtState }}"></i><span data-device="time">
            {{ $item->time }}
            @if($item->isExpiredWithoutExtra() && $item->isPlanAble())
                @if (Auth::User()->perm('custom_device_add', 'view'))
                    <a href="{!! route('register.step.create', ['step' => 'plan', 'device_id' => $item->id]) !!}">
                        {{ trans('front.upgrade') }}
                    </a>
                @else
                    <a href="{{ route('admin.objects.index') }}">
                        {{ trans('front.upgrade') }}
                    </a>
                @endif
            @elseif($item->isExpiringSoon(7) && $item->isPlanAble())
                @if (Auth::User()->perm('custom_device_add', 'view'))
                    <a href="{!! route('register.step.create', ['step' => 'plan', 'device_id' => $item->id]) !!}">
                        {{ trans('front.renew') }}
                    </a>
                @else
                    <a href="{{ route('admin.objects.index') }}">
                        {{ trans('front.renew') }}
                    </a>
                @endif
            @endif
        </span></span>
        </span>
    </div>
    <div class="details">
        <span class="mt-spd"><b>{{ $__mtSpeed }}</b><small>kmph</small></span>
        <span class="mt-flags">
            <span class="mt-flag mt-ign {{ $__mtEngine === true ? 'on' : ($__mtEngine === false ? 'off' : 'na') }}" title="Ignition"><i></i>IGN</span>
            <span class="mt-flag mt-gps {{ $__mtState === 'offline' ? 'na' : 'on' }}" title="GPS"><i></i>GPS</span>
            <span class="mt-flag mt-pwr {{ $__mtState === 'offline' ? 'na' : ($__mtPowerCut ? 'off' : 'on') }}" title="Power"><i></i>PWR</span>
        </span>
        <span data-device="speed">{{ Formatter::speed()->human($item->getSpeed()) }}</span>
        @if ( ! is_null($item->getEngineStatus()))
        <span data-device="detect_engine" class="{{ $item->getEngineStatus() ? 'on' : 'off' }}"><i class="icon detect_engine"></i></span>
        @endif
        <span data-device="status" style="background-color: {{ $item->getStatusColor() }}" title="{{ trans("global.".$item->getStatus()) }}">{{ $item->getStatus() }}</span>

        {{-- MotoTrack: the device menu (3 dots) is for admins only --}}
        @if (Auth::user()->isAdmin())
        <div class="btn-group dropleft droparrow"  data-position="fixed">
            <i class="btn icon options" data-toggle="dropdown" data-position="fixed" aria-haspopup="true" aria-expanded="false"></i>
            <ul class="dropdown-menu" >
                @if ( Auth::User()->perm('history', 'view') )
                    <li>
                        <a href="javascript:" class="object_show_history" onClick="app.history.device('{{ $item->id }}', 'last_hour');">
                            <span class="icon last-hour"></span>
                            <span class="text">{{ trans('front.show_history') }} ({{ mb_strtolower(trans('front.last_hour')) }})</span>
                        </a>
                    </li>
                    <li>
                        <a href="javascript:" class="object_show_history" onClick="app.history.device('{{ $item->id }}', 'today');">
                            <span class="icon today"></span>
                            <span class="text">{{ trans('front.show_history') }} ({{ mb_strtolower(trans('front.today')) }})</span>
                        </a>
                    </li>
                    <li>
                        <a href="javascript:" class="object_show_history" onClick="app.history.device('{{ $item->id }}', 'yesterday');">
                            <span class="icon yesterday"></span>
                            <span class="text">{{ trans('front.show_history') }} ({{ mb_strtolower(trans('front.yesterday')) }})</span>
                        </a>
                    </li>
                @endif

                <li>
                    <a href="javascript:" data-url="{{ route('devices.follow_map', [$item->id]) }}" data-id="{{ $item->id }}" onClick="app.devices.follow({{ $item->id }});" data-name="{{ trans('front.follow').' ('.$item['name'].')' }}">
                        <span class="icon follow"></span>
                        <span class="text">{{ trans('front.follow') }}</span>
                    </a>
                </li>

                @if ( Auth::User()->perm('send_command', 'view') )
                    <li>
                        <a href="javascript:" data-url="{{ route('send_command.create') }}" data-modal="send_command" data-id="{{ $item->id }}">
                            <span class="icon send-command"></span>
                            <span class="text">{{ trans('front.send_command') }}</span>
                        </a>
                    </li>
                @endif

                @if ( Auth::User()->perm('devices', 'edit') )
                    <li>
                        <a href="javascript:" data-url="{{ route('devices.edit', [$item->id, 0]) }}" data-modal="devices_edit">
                            <span class="icon edit"></span>
                            <span class="text">{{ trans('global.edit') }}</span>
                        </a>
                    </li>
                @endif
                @if (  Auth::User()->perm('chat', 'view') && $item->canChat())
                <li>
                    <a href="javascript:" class="chat_device" data-url="{{ route('chat.init', [$item->id, 'device', 1]) }}">
                        <span class="icon icon-fa fa-comments-o"></span>
                        <span class="text">{{ trans('front.chat') }}</span>
                    </a>
                </li>
                @endif

                @if (Auth::User()->perm('sharing', 'view'))
                <li>
                    <a href="javascript:" data-url="{{ route('sharing.index', ['devices_id' => $item->id]) }}" data-modal="device_sharing">
                        <span class="icon sharing"></span>
                        <span class="text">{{ trans('front.sharing') }}</span>
                    </a>
                </li>
                @endif

                @if (Auth::User()->perm('checklist_qr_code', 'view'))
                <li>
                    <a href="javascript:" data-url="{{ route('checklist.qr_code_preview', ['device_id' => $item->id]) }}" data-modal="device_qr_code">
                        <span class="icon qrcode"></span>
                        <span class="text">{{ trans('front.checklist_qr_code') }}</span>
                    </a>
                </li>
                @endif

                @if (! empty($item->sim_number) && Auth::User()->able('configure_device'))
                <li>
                    <a href="javascript:" data-url="{{ route('device_config.index', ['device_id' => $item->id]) }}" data-modal="device_config">
                        <span class="icon devices"></span>
                        <span class="text">{{ trans('front.device_configuration') }}</span>
                    </a>
                </li>
                @endif

                @if (Auth::user()->perm('call_actions', 'view') && Auth::user()->perm('events', 'view'))
                <li>
                    <a href="javascript:" data-url="{{ route('call_actions.create', ['device_id' => $item->id]) }}" data-modal="call_action_create">
                        <span class="icon call_action"></span>
                        <span class="text">{{ trans('front.call_action') }}</span>
                    </a>
                </li>
                @endif

                @if ($item->isPlanAble() && ! Auth::User()->isSubAccount())
                    <li>
                        @if (Auth::User()->perm('custom_device_add', 'view'))
                        <a href="{!! route('register.step.create', ['step' => 'plan', 'device_id' => $item->id]) !!}">
                        @else
                        <a href="{{ route('admin.objects.index') }}">
                        @endif
                            <span class="icon icon-fa fa-money"></span>
                            <span class="text">{{ trans('admin.device_plans') }}</span>
                        </a>
                    </li>
                @endif

                @if ($item->isPlanAble() && ! Auth::User()->isSubAccount() && ($item->isExpired() || $item->isExpiringSoon(7)))
                    <li>
                        @if (Auth::User()->perm('custom_device_add', 'view'))
                        <a href="{!! route('register.step.create', ['step' => 'plan', 'device_id' => $item->id]) !!}">
                        @else
                        <a href="{{ route('admin.objects.index') }}">
                        @endif
                            <span class="icon icon-fa fa-refresh"></span>
                            <span class="text">{{ trans('front.renew') }}</span>
                        </a>
                    </li>
                @endif

                @if ( Auth::User()->perm('alerts', 'view') )
                    <li>
                        <a href="javascript:" data-url="{{ route('device.alerts.index', ['device_id' => $item->id]) }}" data-modal="device_alerts_index">
                            <span class="icon alerts"></span>
                            <span class="text">{{ trans('front.device_alerts') }}</span>
                        </a>
                    </li>
                @endif

                @if (Auth::User()->perm('device_route_types', 'view') )
                    <li>
                        <a href="javascript:" data-url="{{ route('device_route_type.show', ['device_id' => $item->id]) }}" data-modal="device_route_type_show">
                            <span class="icon route_type"></span>
                            <span class="text">{{ trans('front.route_types') }}</span>
                        </a>
                    </li>
                @endif

                @if (Auth::User()->perm('devices', 'edit') && $item->app_uuid )
                    <li>
                        <a href="{{ route("devices.do_reset_app_uuid", $item->id) }}">
                            <span class="icon unlock"></span>
                            <span class="text">{{ trans('front.reset_app_uuid') }}</span>
                        </a>
                    </li>
                @endif

                @if ( Auth::User()->perm('camera', 'view') && $item->isGeneral() )
                    <li>
                        <a href="javascript:"
                           data-url="{{ route('device_media.create', ['search_phrase' => $item->imei, 'device_id' => $item->id]) }}"
                           data-modal="camera_photos"
                           role="button"
                        >
                            <span class="icon camera"></span>
                            <span class="text">{!!trans('front.camera')!!}</span>
                        </a>
                    </li>
                @endif
            </ul>
        </div>
        @endif
    </div>
</li>
