{{-- expects $payments, $owners, $currency, $showOwner --}}
<div class="table-responsive">
    <table class="table table-list">
        <thead>
        <tr>
            <th>Paid at</th>
            <th>Vehicle</th>
            <th>Plate</th>
            @if ($showOwner) <th>Customer</th> @endif
            <th>Plan</th>
            <th>Amount</th>
            <th>Method</th>
            <th>Transaction</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($payments as $p)
            <tr>
                <td>{{ \Carbon\Carbon::parse($p->paid_at)->format('d M Y H:i') }}</td>
                <td>{{ $p->device_name ?? ('#' . $p->entity_id) }}</td>
                <td>{{ $p->plate_number ?: '-' }}</td>
                @if ($showOwner)
                    <td>
                        @php $__o = $owners[$p->entity_id] ?? null; @endphp
                        @if ($__o) <a href="{{ route('staff.customers.show', $__o->id) }}">{{ $__o->email }}</a> @else - @endif
                    </td>
                @endif
                <td>{{ $p->plan_title ?? '-' }}</td>
                <td>{{ $currency }}{{ number_format((float) $p->price, 2) }}</td>
                <td>{{ $p->gateway === 'dgepay' ? 'DGePay (online)' : ($p->gateway === 'admin' ? 'Admin (manual)' : ($p->gateway ?: '-')) }}</td>
                <td class="staff-muted">{{ $p->gateway_id ?: '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="no-data">{!! trans('admin.no_data') !!}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
