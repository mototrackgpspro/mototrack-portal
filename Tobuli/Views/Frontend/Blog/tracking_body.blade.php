@php $t = (array)settings('blog_tracking'); @endphp
@if (!empty($t['gtm_id']) && preg_match('/^GTM-[A-Z0-9]{4,12}$/', $t['gtm_id']))
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $t['gtm_id'] }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
@endif
