{{-- Brand logo for the public payment pages: small and centred, whatever the uploaded file looks like
     (source and margin trimming: Tobuli\Helpers\PaymentLogo). --}}
@php $plLogo = \Tobuli\Helpers\PaymentLogo::url(); @endphp
@if ($plLogo)
    <div class="pl-logo"><img src="{{ $plLogo }}" alt="{{ settings('main_settings.server_name') ?: 'Logo' }}"></div>
@endif
