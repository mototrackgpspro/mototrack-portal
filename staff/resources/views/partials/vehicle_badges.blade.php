{{-- expects $v (a VehicleRows row) and $part: plan | account | payment --}}
@if ($part === 'plan')
    @php
        $__plan = ['Expired' => 'badge-exp', 'Expiring Soon' => 'badge-soon', 'Active' => 'badge-ok', 'Unlimited' => 'badge-state'][$v['plan_status']] ?? 'badge-state';
    @endphp
    <span class="label {{ $__plan }}">{{ $v['plan_status'] }}</span>
@elseif ($part === 'account')
    <span class="label {{ $v['active'] ? 'badge-ok' : 'badge-state' }}">{{ $v['active'] ? 'Active' : 'Inactive' }}</span>
@elseif ($part === 'payment')
    <span class="label {{ $v['paid'] ? 'badge-paid' : 'badge-due' }}">{{ $v['paid'] ? 'Paid' : 'Due' }}</span>
@endif
