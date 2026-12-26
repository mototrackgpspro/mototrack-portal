@php
    require_once base_path('Tobuli/Views/Frontend/Objects/partials/mt_vehicle_types.php');
    $mtVehicleRules = mt_vehicle_rules();
@endphp
<table class="table table-condensed">
    <tr class="">
        <th style="width:70px;text-align:center">Icon</th>
        {!! tableHeader('validation.attributes.title') !!}
        <th>Vehicle type</th>
        {!! tableHeader('validation.attributes.imei') !!}
        @if (Auth::user()->can('view', new \Tobuli\Entities\Device(), 'sim_number'))
            {!! tableHeader('validation.attributes.sim_number') !!}
        @endif
        {!! tableHeader('global.online', 'style="text-align:center"') !!}
        <th>Last update</th>
        <th>Last location</th>
        <th>Monthly plan</th>
        @if (Auth::user()->can('view', new \Tobuli\Entities\Device(), 'expiration_date'))
            {!! tableHeader('validation.attributes.expiration_date') !!}
        @endif
        {!! tableHeader('admin.actions') !!}
    </tr>
    <tbody>
@if (count($items))
    @foreach ($items as $device)
        <tr>
            <td style="text-align:center">
                @if ($device->icon && $device->icon->path && $device->icon->type !== 'arrow')
                    <img src="{{ asset($device->icon->path) }}" alt="" title="ID {{ $device->icon_id }}" style="max-width:28px;max-height:34px;">
                @elseif ($device->icon)
                    <i class="ico ico-object-arrow" title="ID {{ $device->icon_id }} (arrow)" style="font-size:18px;color:#6b7280"></i>
                @else
                    <span style="color:#9ca3af">-</span>
                @endif
                <div style="font-size:10px;color:#9ca3af;line-height:1.2">{{ $device->icon_id ? 'ID ' . $device->icon_id : '' }}</div>
            </td>
            <td>{{ $device->name }}</td>
            <td>
                @php
                    $vTypeKey   = mt_vehicle_type_of($device);
                    $vTypeLabel = $mtVehicleRules[$vTypeKey][0] ?? ucfirst($vTypeKey);
                    $hwType     = $device->deviceType ? trim((string) $device->deviceType->title) : '';
                @endphp
                {{ $vTypeLabel }}@if ($hwType !== '') <span style="color:#6b7280">({{ $hwType }})</span>@endif
            </td>
            <td>{{ $device->imei }}</td>
            @if (Auth::user()->can('view', $device, 'sim_number'))
                <td>{{ $device->sim_number ?: '-' }}</td>
            @endif
            <td style="text-align: center">
                <span
                        class="device-status"
                        style="background-color: {{ $device->getStatusColor() }}"
                        data-toggle="tooltip"
                        title="{{ $device->getStatus() }}" >
                </span>
            </td>
            <td>{{ $device->time }}</td>
            <td>
                @if (!is_null($device->latitude) && !is_null($device->longitude))
                    <a href="https://maps.google.com/?q={{ $device->latitude }},{{ $device->longitude }}" target="_blank" rel="noopener">{{ $device->last_address ?: $device->latitude . ', ' . $device->longitude }}</a>
                @else
                    <span style="color:#9ca3af">-</span>
                @endif
            </td>
            <td>
                @php($devicePlan = $device->plans->first())
                @if ($devicePlan)
                    {{ $devicePlan->title }} ({{ rtrim(rtrim(number_format((float) $devicePlan->price, 2, '.', ''), '0'), '.') }} TK)
                @else
                    <span style="color:#9ca3af">-</span>
                @endif
            </td>
            @if (Auth::user()->can('view', $device, 'expiration_date'))
                <td>
                    {{ $device->hasExpireDate() ? Formatter::time()->human($device->expiration_date) : trans('front.unlimited') }}
                </td>
            @endif
            <td>
                <div class="btn-group dropdown" data-position="fixed">
                    <i class="btn icon edit" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true"></i>
                    <ul class="dropdown-menu">
                        <li><a href="javascript:" data-modal="devices_edit" data-url="{{ route("devices.edit", [$device->id, 1]) }}">{{ trans('global.edit') }}</a></li>
                        <li><a href="{{ route('objects.destroy') }}" class="js-confirm-link" data-confirm="{!! trans('front.do_object_delete') !!}" data-id="{{ $device->id }}" data-method="DELETE">{{ trans('global.delete') }}</a></li>
                    </ul>
                </div>
            </td>
        </tr>
    @endforeach
@else
    <tr>
        <td class="no-data" colspan="11">
            {{ trans('admin.no_data') }}
        </td>
    </tr>
@endif
    </tbody>
</table>