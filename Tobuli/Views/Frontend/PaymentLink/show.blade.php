<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Renew {{ $device->name }}</title>
    @include('front::PaymentLink._style')
</head>
<body>
@php
    $plExpiry  = $device->expiration_date && substr((string) $device->expiration_date, 0, 4) !== '0000'
        ? \Carbon\Carbon::parse($device->expiration_date) : null;
    $plExpired = $plExpiry && $plExpiry->isPast();
@endphp
<div class="pl-card">
    <div class="pl-head">
        @include('front::PaymentLink._logo')
        <h1>Renew your subscription</h1>
    </div>
    <div class="pl-body">
        <div class="pl-vehicle">
            <small>Vehicle</small>
            <div class="pl-vname">{{ $device->name }}</div>
            @if ($device->plate_number && $device->plate_number !== $device->name)
                <span class="pl-plate">{{ $device->plate_number }}</span>
            @endif
        </div>

        <div class="pl-grid">
            <div class="pl-tile">
                <small>Expiry</small>
                <b>{{ $plExpiry ? $plExpiry->format('d M Y') : '-' }}@if ($plExpired)<span class="pl-exp">Expired</span>@endif</b>
            </div>
            <div class="pl-tile">
                <small>Plan</small>
                <b>{{ $plan->title }}</b>
            </div>
        </div>

        <div class="pl-amount"><small>Amount to pay</small>{{ $currency }} {{ number_format((float) $plan->price, 2) }}</div>

        <form method="POST" action="{{ route('payment_link.pay', $code) }}">
            {{ csrf_field() }}
            {{-- one button for each payment method that is on, the default first --}}
            @foreach ($methods as $key => $name)
                <button type="submit" name="gateway" value="{{ $key }}" class="pl-btn pl-btn-{{ $key }}">Pay with {{ $name }}</button>
            @endforeach
        </form>
        <div class="pl-note">&#128274; Secure payment by {{ implode(' or ', $methods) }}</div>
    </div>
</div>
</body>
</html>
