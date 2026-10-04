<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Payment</title>
    @include('front::PaymentLink._style')
</head>
<body>
<div class="pl-card">
    @include('front::PaymentLink._logo')
    <div class="pl-body">
        <div class="pl-icon {{ $ok ? 'pl-ok' : 'pl-fail' }}">{!! $ok ? '&#10003;' : '&#10005;' !!}</div>
        <div class="pl-msg">{{ $message }}</div>
        @if (!empty($device))
            <div class="pl-row" style="margin-top:12px"><span>Vehicle</span><span>{{ $device->name }}</span></div>
            @if ($ok && $device->expiration_date)
                <div class="pl-row"><span>New expiry</span><span>{{ \Carbon\Carbon::parse($device->expiration_date)->format('d M Y') }}</span></div>
            @endif
        @endif
        <a class="pl-btn" href="{{ route('home') }}">Open MotoTrack</a>
    </div>
</div>
</body>
</html>
