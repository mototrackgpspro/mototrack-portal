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
<div class="pl-card">
    <div class="pl-head">
        @if (Appearance::assetFileExists('logo-main'))
            <img src="{{ Appearance::getAssetFileUrl('logo-main') }}" alt="Logo">
        @endif
        <h1>Renew your vehicle</h1>
    </div>
    <div class="pl-body">
        <div class="pl-row"><span>Vehicle</span><span>{{ $device->name }}</span></div>
        @if ($device->plate_number && $device->plate_number !== $device->name)
            <div class="pl-row"><span>Plate</span><span>{{ $device->plate_number }}</span></div>
        @endif
        <div class="pl-row"><span>Expiry</span><span>{{ $device->expiration_date ? \Carbon\Carbon::parse($device->expiration_date)->format('d M Y') : '-' }}</span></div>
        <div class="pl-row"><span>Plan</span><span>{{ $plan->title }}</span></div>

        <div class="pl-amount">{{ $currency }} {{ number_format((float) $plan->price, 2) }}</div>

        <form method="POST" action="{{ route('payment_link.pay', $code) }}">
            {{ csrf_field() }}
            <button type="submit" class="pl-btn">Pay now</button>
        </form>
        <div class="pl-note">Secure payment by DGePay</div>
    </div>
</div>
</body>
</html>
