@extends('admin::Layouts.default')

@section('styles')
    <style>
        #paydone{ --p-text:#0f172a; --p-muted:#64748b; --p-border:#e6ebf2; --p-ok:#16a34a; --p-warn:#d97706; color:var(--p-text); padding-bottom:20px; }
        #paydone .done-hero{
            display:flex; align-items:center; gap:18px; flex-wrap:wrap; padding:26px 30px; margin-bottom:22px; border-radius:20px; color:#fff;
            background:linear-gradient(120deg,#065f46 0%,#16a34a 55%,#22c55e 100%); box-shadow:0 20px 40px -20px rgba(22,163,74,.6);
        }
        #paydone .done-hero.is-pending{ background:linear-gradient(120deg,#92400e 0%,#d97706 55%,#f59e0b 100%); box-shadow:0 20px 40px -20px rgba(217,119,6,.6); }
        #paydone .done-icon{ width:56px; height:56px; border-radius:50%; background:rgba(255,255,255,.2); display:flex; align-items:center; justify-content:center; font-size:26px; }
        #paydone .done-hero h2{ margin:0; font-size:24px; font-weight:800; }
        #paydone .done-hero p{ margin:4px 0 0; opacity:.92; font-size:13px; }
        #paydone .done-total{ margin-left:auto; text-align:right; }
        #paydone .done-total small{ display:block; opacity:.85; font-size:12px; }
        #paydone .done-total b{ font-size:28px; font-weight:800; }

        #paydone .done-card{ background:#fff; border:1px solid var(--p-border); border-radius:16px; padding:20px 22px;
            box-shadow:0 1px 2px rgba(15,23,42,.04),0 10px 30px -14px rgba(15,23,42,.14); }
        #paydone .done-card h4{ margin:0 0 14px; font-size:15px; font-weight:700; }
        #paydone table{ width:100%; border-collapse:collapse; font-size:13px; }
        #paydone th{ text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.06em; color:var(--p-muted);
            padding:10px 12px; background:#f8fafc; border-bottom:1px solid var(--p-border); }
        #paydone td{ padding:12px; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
        #paydone tr:last-child td{ border-bottom:0; }
        #paydone .veh{ font-weight:650; }
        #paydone .imei{ display:block; font-size:12px; color:var(--p-muted); }
        #paydone .badge-ok, #paydone .badge-wait{ display:inline-block; padding:3px 10px; border-radius:999px; font-size:11.5px; font-weight:700; }
        #paydone .badge-ok{ color:var(--p-ok); background:rgba(22,163,74,.12); }
        #paydone .badge-wait{ color:var(--p-warn); background:rgba(217,119,6,.12); }
        #paydone .actions{ display:flex; gap:10px; margin-top:18px; flex-wrap:wrap; }
        #paydone .actions a{ padding:10px 18px; border-radius:10px; font-weight:700; text-decoration:none; }
        #paydone .btn-main{ background:#2563eb; color:#fff; }
        #paydone .btn-soft{ background:#eef2f7; color:#334155; }
        #paydone .txn{ font-size:12px; color:var(--p-muted); margin-top:12px; }
    </style>
@stop

@section('content')
    <div id="paydone">
        <div class="done-hero {{ $allPaid ? '' : 'is-pending' }}">
            <div class="done-icon"><i class="fa {{ $allPaid ? 'fa-check' : 'fa-clock-o' }}"></i></div>
            <div>
                @if ($allPaid)
                    <h2>Payment successful</h2>
                    <p>{{ count($rows) }} {{ count($rows) === 1 ? 'vehicle has' : 'vehicles have' }} been renewed.</p>
                @else
                    <h2>Payment is being processed</h2>
                    <p>Some vehicles are not renewed yet. Please refresh this page in a minute.</p>
                @endif
            </div>
            <div class="done-total">
                <small>Total paid</small>
                <b>{{ $currency }}{{ number_format($total, 2) }}</b>
            </div>
        </div>

        <div class="done-card">
            <h4>Vehicles in this payment</h4>
            <div style="overflow-x:auto">
                <table>
                    <thead>
                    <tr>
                        <th>Vehicle</th>
                        <th>Plan</th>
                        <th>Amount</th>
                        <th>New expiry date</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                <span class="veh">{{ $row['name'] }}</span>
                                @if ($row['imei'])
                                    <span class="imei">IMEI {{ $row['imei'] }}</span>
                                @endif
                            </td>
                            <td>{{ $row['plan'] }}</td>
                            <td>{{ $currency }}{{ number_format($row['amount'], 2) }}</td>
                            <td>
                                @if (!empty($row['expiration']) && strpos((string) $row['expiration'], '0000') !== 0)
                                    {{ \Carbon\Carbon::parse($row['expiration'])->format('d M Y') }}
                                @else
                                    -
                                @endif
                            </td>
                            <td>
                                @if ($row['paid'])
                                    <span class="badge-ok">Renewed</span>
                                @else
                                    <span class="badge-wait">Pending</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="actions">
                <a class="btn-main" href="{{ route('objects.index') }}"><i class="fa fa-map-marker"></i>&nbsp; Go to map</a>
                <a class="btn-soft" href="{{ route('payments.devices') }}">Pay for more vehicles</a>
            </div>
            <div class="txn">Transaction ID: {{ $txn }}</div>
        </div>
    </div>
@stop
