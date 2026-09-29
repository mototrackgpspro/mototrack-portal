@extends('Admin.Layouts.default')

@section('styles')
    <style>
        #devpay{
            --p-accent:#2563eb; --p-accent2:#06b6d4; --p-text:#0f172a; --p-muted:#64748b;
            --p-border:#e6ebf2; --p-soft:#f5f8fc; --p-ok:#16a34a; --p-bad:#dc2626;
            color:var(--p-text); padding-bottom:20px;
        }
        #devpay .pay-hero{
            display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;
            padding:26px 30px; margin-bottom:22px; border-radius:20px; color:#fff;
            background:linear-gradient(120deg,#1e3a8a 0%,#2563eb 45%,#06b6d4 100%);
            box-shadow:0 20px 40px -20px rgba(37,99,235,.65);
        }
        #devpay .pay-hero h2{ margin:0; font-size:24px; font-weight:800; }
        #devpay .pay-hero p{ margin:4px 0 0; opacity:.9; font-size:13px; }
        #devpay .pay-hero .steps{ display:flex; gap:8px; flex-wrap:wrap; }
        #devpay .pay-hero .steps span{
            padding:7px 13px; border-radius:999px; font-size:12px; font-weight:700;
            background:rgba(255,255,255,.16); border:1px solid rgba(255,255,255,.25);
        }

        #devpay .pay-grid{ display:grid; grid-template-columns:minmax(0,1.6fr) minmax(300px,1fr); gap:22px; align-items:start; }
        @media (max-width:991px){ #devpay .pay-grid{ grid-template-columns:1fr; } }

        #devpay .pay-card{
            background:#fff; border:1px solid var(--p-border); border-radius:16px; padding:20px 22px;
            box-shadow:0 1px 2px rgba(15,23,42,.04),0 10px 30px -14px rgba(15,23,42,.14);
        }
        #devpay .pay-card h4{ display:flex; align-items:center; gap:10px; margin:0 0 14px; font-size:15px; font-weight:700; }
        #devpay .pay-card h4 .num{
            width:26px; height:26px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center;
            font-size:13px; color:#fff; background:linear-gradient(135deg,var(--p-accent),var(--p-accent2));
        }
        #devpay .pay-sticky{ position:sticky; top:16px; }

        #devpay .dev-tools{ display:flex; gap:10px; align-items:center; margin-bottom:12px; flex-wrap:wrap; }
        #devpay .dev-tools input[type=text]{
            flex:1; min-width:180px; height:38px; padding:0 12px; border:1px solid var(--p-border); border-radius:10px; font-size:13px;
        }
        #devpay .dev-tools label{ margin:0; font-weight:600; font-size:13px; color:#334155; cursor:pointer; display:flex; align-items:center; gap:6px; }
        #devpay .dev-list{ max-height:520px; overflow:auto; border:1px solid var(--p-border); border-radius:12px; }
        #devpay .dev-row{
            display:flex; align-items:center; gap:12px; padding:11px 14px; border-bottom:1px solid #f1f5f9;
            cursor:pointer; transition:background .15s ease; margin:0; font-weight:normal;
        }
        #devpay .dev-row:last-child{ border-bottom:0; }
        #devpay .dev-row:hover{ background:#f5f9ff; }
        #devpay .dev-row.is-checked{ background:#eef4ff; }
        #devpay .dev-row.is-disabled{ opacity:.45; cursor:not-allowed; }
        #devpay .dev-row input{ width:17px; height:17px; margin:0; flex:0 0 auto; }
        #devpay .dev-main{ flex:1; min-width:0; }
        #devpay .dev-name, #devpay .dev-sub, #devpay .dev-note{ display:block; }
        #devpay .dev-name{ font-weight:650; color:var(--p-text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        #devpay .dev-sub{ font-size:12px; color:var(--p-muted); }
        #devpay .dev-exp{ font-size:11.5px; font-weight:700; padding:3px 9px; border-radius:999px; white-space:nowrap; }
        #devpay .dev-exp.ok{ color:var(--p-ok); background:rgba(22,163,74,.1); }
        #devpay .dev-exp.bad{ color:var(--p-bad); background:rgba(220,38,38,.1); }
        #devpay .dev-exp.none{ color:#475569; background:#eef2f7; }
        #devpay .dev-note{ font-size:11px; color:var(--p-bad); }

        #devpay .plan-list{ display:flex; flex-direction:column; gap:10px; }
        #devpay .plan-opt{
            display:flex; align-items:center; gap:12px; padding:13px 14px; margin:0; font-weight:normal;
            border:1.5px solid var(--p-border); border-radius:12px; cursor:pointer; transition:all .15s ease;
        }
        #devpay .plan-opt:hover{ border-color:#bcd0f5; }
        #devpay .plan-opt.is-checked{ border-color:var(--p-accent); background:#f3f7ff; box-shadow:0 0 0 3px rgba(37,99,235,.12); }
        #devpay .plan-opt input{ margin:0; }
        #devpay .plan-title{ font-weight:700; }
        #devpay .plan-dur{ font-size:12px; color:var(--p-muted); }
        #devpay .plan-price{ margin-left:auto; font-weight:800; font-size:16px; white-space:nowrap; }
        #devpay .plan-opt.is-unavailable{ opacity:.5; cursor:not-allowed; background:#fafbfc; }
        #devpay .plan-note{ display:block; font-size:11px; font-weight:600; color:var(--p-bad); }

        #devpay .qty-box{ display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:14px;
            padding:12px 14px; border:1px solid var(--p-border); border-radius:12px; background:var(--p-soft); }
        #devpay .qty-label{ font-weight:700; font-size:13px; }
        #devpay .qty-sub{ display:block; font-weight:500; font-size:12px; color:var(--p-muted); margin-top:2px; }
        #devpay .qty-ctrl{ display:flex; align-items:center; border:1px solid var(--p-border); border-radius:10px; overflow:hidden; background:#fff; }
        #devpay .qty-ctrl button{ width:34px; height:34px; border:0; background:#fff; font-size:18px; font-weight:700; color:var(--p-accent); cursor:pointer; }
        #devpay .qty-ctrl button:hover:not([disabled]){ background:#eef4ff; }
        #devpay .qty-ctrl button[disabled]{ color:#cbd5e1; cursor:not-allowed; }
        #devpay .qty-ctrl input{ width:48px; height:34px; border:0; border-left:1px solid var(--p-border); border-right:1px solid var(--p-border);
            text-align:center; font-weight:700; font-size:15px; -moz-appearance:textfield; }
        #devpay .qty-ctrl input::-webkit-outer-spin-button, #devpay .qty-ctrl input::-webkit-inner-spin-button{ -webkit-appearance:none; margin:0; }
        #devpay .cart{ margin-top:18px; border:1px solid var(--p-border); border-radius:12px; overflow:hidden; }
        #devpay .cart-head{ display:flex; justify-content:space-between; align-items:center; padding:9px 12px; background:var(--p-soft);
            font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--p-muted); }
        #devpay .cart-head a{ text-transform:none; letter-spacing:0; font-weight:600; color:var(--p-accent); cursor:pointer; }
        #devpay .cart-list{ max-height:200px; overflow:auto; }
        #devpay .cart-item{ display:flex; align-items:center; gap:8px; padding:8px 12px; border-top:1px solid #f1f5f9; font-size:13px; }
        #devpay .cart-item .ci-name{ flex:1; min-width:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-weight:600; }
        #devpay .cart-item .ci-price{ color:#334155; white-space:nowrap; }
        #devpay .cart-item .ci-remove{ border:0; background:none; color:#94a3b8; font-size:16px; line-height:1; padding:0 2px; cursor:pointer; }
        #devpay .cart-item .ci-remove:hover{ color:var(--p-bad); }
        #devpay .cart-empty{ padding:14px 12px; font-size:12.5px; color:var(--p-muted); text-align:center; }
        #devpay .pay-hint.is-warning{ color:var(--p-bad); font-weight:600; }

        #devpay .sum{ margin-top:18px; border-top:1px dashed var(--p-border); padding-top:14px; }
        #devpay .sum-row{ display:flex; justify-content:space-between; font-size:13px; color:#334155; margin-bottom:6px; }
        #devpay .sum-total{ display:flex; justify-content:space-between; align-items:baseline; margin-top:8px; }
        #devpay .sum-total b{ font-size:26px; font-weight:800; color:var(--p-accent); }
        #devpay .pay-btn{
            width:100%; margin-top:16px; height:48px; border:0; border-radius:12px; color:#fff; font-size:15px; font-weight:700;
            background:linear-gradient(120deg,#e2136e,#c2185b); box-shadow:0 12px 24px -12px rgba(226,19,110,.8);
            transition:transform .15s ease, opacity .15s ease;
        }
        #devpay .pay-btn:hover:not([disabled]){ transform:translateY(-1px); }
        #devpay .pay-btn[disabled]{ opacity:.45; cursor:not-allowed; box-shadow:none; }
        #devpay .pay-hint{ font-size:12px; color:var(--p-muted); text-align:center; margin-top:8px; }
        #devpay .empty{ padding:30px; text-align:center; color:var(--p-muted); }
        #devpay .cust-card{ margin-bottom:22px; display:flex; align-items:center; gap:16px; flex-wrap:wrap; }
        #devpay .cust-card h4{ margin:0; }
        #devpay .cust-card select{ flex:1; min-width:260px; max-width:520px; height:42px; padding:0 12px; border:1px solid var(--p-border);
            border-radius:10px; font-size:14px; background:#fff; }
        #devpay .cust-info{ font-size:13px; color:var(--p-muted); }
        #devpay .cust-info b{ color:var(--p-text); }
        #devpay .dev-tags{ display:flex; flex-direction:column; align-items:flex-end; gap:4px; }
        #devpay .dev-pay{ font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; white-space:nowrap; }
        #devpay .dev-pay.due{ color:#fff; background:var(--p-bad); }
        #devpay .dev-pay.paid{ color:#fff; background:var(--p-ok); }
        #devpay .dev-pay.off{ color:#475569; background:#eef2f7; }
    </style>
@stop

@section('content')
    @php
        $oldDevices = array_map('intval', (array) old('device_id', $selected));
        $oldPlan = (int) old('plan_id', 0);
        $paidMap = array_flip($paidIds);
    @endphp
    <div id="devpay">
        <div class="pay-hero">
            <div>
                <h2>Take Online Payment</h2>
                <p>Choose a customer, select vehicles and a plan. The customer pays securely with DGePay.</p>
            </div>
            <div class="steps"><span>1. Customer</span><span>2. Vehicles</span><span>3. Plan &amp; Pay</span></div>
        </div>

        <div class="pay-card cust-card">
            <h4><span class="num">1</span> Customer</h4>
            <form method="GET" action="{{ route('staff.pay.create') }}" id="custForm" style="flex:1; display:flex; min-width:260px">
                <select name="customer_id" id="custSelect" onchange="this.form.submit()">
                    <option value="">-- Select customer --</option>
                    @foreach ($customers as $c)
                        <option value="{{ $c->id }}" {{ $customer && (int) $customer->id === (int) $c->id ? 'selected' : '' }}>
                            {{ $c->email }}{{ $c->phone_number ? ' - ' . $c->phone_number : '' }}
                        </option>
                    @endforeach
                </select>
            </form>
            @if ($customer)
                <div class="cust-info">
                    <b>{{ $customer->email }}</b> &middot; {{ $customer->phone_number ?: 'no phone' }}
                    &middot; {{ $devices->count() }} vehicle(s), {{ $devices->count() - count($paidIds) }} due
                </div>
            @endif
        </div>

        @if ($customers->isEmpty())
            <div class="pay-card"><div class="empty">There are no customers you can take a payment for.</div></div>
        @elseif (!$customer)
            <div class="pay-card"><div class="empty">Select a customer to continue.</div></div>
        @elseif ($devices->isEmpty())
            <div class="pay-card"><div class="empty">This customer has no vehicles to pay for.</div></div>
        @elseif ($plans->isEmpty())
            <div class="pay-card"><div class="empty">No payment plans are available right now.</div></div>
        @else
        <form method="POST" action="{{ route('staff.pay.checkout') }}" id="devpayForm">
            {{ csrf_field() }}
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            <div class="pay-grid">
                <div class="pay-card">
                    <h4><span class="num">2</span> Select vehicles</h4>
                    <div class="dev-tools">
                        <input type="text" id="devSearch" placeholder="Search by name, plate or IMEI">
                        <label><input type="checkbox" id="devAll"> Select all</label>
                    </div>
                    <div class="dev-list" id="devList">
                        @foreach ($devices as $device)
                            @php
                                $exp = $device->expiration_date;
                                $noExp = empty($exp) || strpos((string) $exp, '0000') === 0;
                                $expired = !$noExp && strtotime($exp) <= time();
                                $isPaid = isset($paidMap[(int) $device->id]);
                            @endphp
                            <label class="dev-row" data-id="{{ $device->id }}"
                                   data-search="{{ mb_strtolower($device->name . ' ' . $device->plate_number . ' ' . $device->imei) }}">
                                <input type="checkbox" name="device_id[]" value="{{ $device->id }}" {{ in_array((int) $device->id, $oldDevices, true) ? 'checked' : '' }}>
                                <span class="dev-main">
                                    <span class="dev-name">{{ $device->name }}</span>
                                    <span class="dev-sub">{{ $device->plate_number ?: 'No plate' }} · IMEI {{ $device->imei }}</span>
                                </span>
                                <span class="dev-tags">
                                    @if ($noExp)
                                        <span class="dev-exp none">No expiry</span>
                                    @elseif ($expired)
                                        <span class="dev-exp bad">Expired {{ \Carbon\Carbon::parse($exp)->format('d M Y') }}</span>
                                    @else
                                        <span class="dev-exp ok">Until {{ \Carbon\Carbon::parse($exp)->format('d M Y') }}</span>
                                    @endif
                                    <span>
                                        @unless ($device->active)<span class="dev-pay off">Inactive</span>@endunless
                                        <span class="dev-pay {{ $isPaid ? 'paid' : 'due' }}">{{ $isPaid ? 'Paid' : 'Due' }}</span>
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="pay-card pay-sticky">
                    <h4><span class="num">3</span> Choose plan</h4>
                    <div class="plan-list">
                        @foreach ($plans as $plan)
                            <label class="plan-opt" data-id="{{ $plan->id }}" data-price="{{ (float) $plan->price }}" data-title="{{ $plan->title }}"
                                   data-dvalue="{{ (int) $plan->duration_value }}" data-dtype="{{ $plan->duration_type }}">
                                <input type="radio" name="plan_id" value="{{ $plan->id }}" {{ $oldPlan === (int) $plan->id ? 'checked' : '' }}>
                                <span>
                                    <span class="plan-title">{{ $plan->title }}</span><br>
                                    <span class="plan-dur">{{ $plan->duration_text }}</span>
                                    <span class="plan-note"></span>
                                </span>
                                <span class="plan-price">{{ $currency }}{{ $plan->price }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="qty-box">
                        <div class="qty-label">
                            Quantity
                            <span class="qty-sub" id="qtyInfo">Choose a plan</span>
                        </div>
                        <div class="qty-ctrl">
                            <button type="button" id="qtyMinus" aria-label="Less">&minus;</button>
                            <input type="number" name="quantity" id="qtyInput" min="1" max="12" value="{{ max(1, min(12, (int) old('quantity', 1))) }}">
                            <button type="button" id="qtyPlus" aria-label="More">+</button>
                        </div>
                    </div>

                    <div class="cart">
                        <div class="cart-head"><span>Cart</span><a id="cartClear" style="display:none">Clear</a></div>
                        <div class="cart-list" id="cartList"></div>
                    </div>

                    <div class="sum">
                        <div class="sum-row"><span>Customer</span><span>{{ $customer->email }}</span></div>
                        <div class="sum-row"><span>Vehicles selected</span><span id="sumCount">0</span></div>
                        <div class="sum-row"><span>Duration</span><span id="sumDuration">-</span></div>
                        <div class="sum-row"><span>Price per vehicle</span><span id="sumUnit">-</span></div>
                        <div class="sum-total"><span>Total</span><b id="sumTotal">{{ $currency }}0</b></div>
                    </div>

                    <button type="submit" class="pay-btn" id="payBtn" disabled>
                        <i class="fa fa-lock"></i>&nbsp; Pay with DGePay
                    </button>
                    <div class="pay-hint" id="payHint">Select at least one vehicle and a plan.</div>
                </div>
            </div>
        </form>
        @endif
    </div>
@stop

@section('javascript')
    <script>
        $(function () {
            var $form = $('#devpayForm');
            if (!$form.length) return;

            var allowed  = {!! json_encode($allowed) !!};      // plan id => device ids the plan can be used for
            var currency = {!! json_encode((string) $currency) !!};
            var $rows  = $form.find('.dev-row');
            var $plans = $form.find('.plan-opt');
            var $all   = $('#devAll');
            var $btn   = $('#payBtn');
            var $hint  = $('#payHint');
            var busy   = false;
            var notice = '';
            var $qty   = $('#qtyInput');
            var QTY_MAX = 12;
            var UNITS  = {days: ['day', 'days'], months: ['month', 'months'], years: ['year', 'years']};

            function qty() {
                var q = parseInt($qty.val(), 10);
                return isNaN(q) ? 1 : Math.max(1, Math.min(QTY_MAX, q));
            }

            function durationText(value, type) {
                var u = UNITS[type] || [type, type];
                return value + ' ' + (value === 1 ? u[0] : u[1]);
            }

            function money(v) {
                return currency + (Math.round(v * 100) / 100).toLocaleString(undefined, {maximumFractionDigits: 2});
            }

            function esc(t) { return $('<div>').text(t).html(); }

            function selectedIds() {
                return $rows.find('input:checked').map(function () { return Number(this.value); }).get();
            }

            function update() {
                var ids = selectedIds();

                // 1) plans: a plan is only available when it covers every selected vehicle
                $plans.each(function () {
                    var $p = $(this);
                    var ok = $.map(allowed[$p.data('id')] || [], Number);
                    var missing = $.grep(ids, function (id) { return $.inArray(id, ok) === -1; }).length;
                    var $radio = $p.find('input');

                    $radio.prop('disabled', missing > 0);
                    $p.toggleClass('is-unavailable', missing > 0);
                    $p.find('.plan-note').text(missing > 0
                        ? 'Not available for ' + missing + ' selected vehicle' + (missing > 1 ? 's' : '')
                        : '');

                    if (missing > 0 && $radio.prop('checked')) {
                        $radio.prop('checked', false);
                        notice = 'The selected plan is not available for all chosen vehicles. Please choose another plan.';
                    }
                });

                var $plan = $plans.filter(function () { return $(this).find('input').prop('checked'); }).first();
                var q     = qty();
                var unit  = $plan.length ? (parseFloat($plan.data('price')) || 0) * q : 0;   // price per vehicle for q periods
                var total = '-';

                if ($plan.length) {
                    var dv = parseInt($plan.data('dvalue'), 10) || 1;
                    var dt = $plan.data('dtype');
                    total = durationText(dv * q, dt);
                    $('#qtyInfo').text(q + ' \u00d7 ' + durationText(dv, dt) + ' = ' + total);
                } else {
                    $('#qtyInfo').text('Choose a plan');
                }

                $('#sumDuration').text(total);
                $('#qtyMinus').prop('disabled', q <= 1);
                $('#qtyPlus').prop('disabled', q >= QTY_MAX);

                $plans.removeClass('is-checked');
                $plan.addClass('is-checked');

                // 2) vehicles
                $rows.each(function () {
                    $(this).toggleClass('is-checked', $(this).find('input').prop('checked'));
                });

                // 3) cart
                var html = '';
                $rows.each(function () {
                    var $r = $(this);
                    if (!$r.find('input').prop('checked')) return;
                    html += '<div class="cart-item">'
                        + '<span class="ci-name">' + esc($r.find('.dev-name').text()) + '</span>'
                        + '<span class="ci-price">' + ($plan.length ? money(unit) : '-') + '</span>'
                        + '<button type="button" class="ci-remove" data-remove="' + $r.data('id') + '" title="Remove">&times;</button>'
                        + '</div>';
                });
                $('#cartList').html(html || '<div class="cart-empty">No vehicles selected yet.</div>');
                $('#cartClear').toggle(ids.length > 0);

                // 4) totals
                $('#sumCount').text(ids.length);
                $('#sumUnit').text($plan.length ? money(unit) : '-');
                $('#sumTotal').text(money(unit * ids.length));

                // 5) "Select all" reflects the visible rows
                var $visible = $rows.filter(':visible');
                $all.prop('checked', $visible.length > 0 && $visible.find('input:not(:checked)').length === 0);

                // 6) pay button + hint
                $btn.prop('disabled', busy || !$plan.length || ids.length === 0);

                var warn = !!notice;
                $hint.toggleClass('is-warning', warn).text(
                    notice ||
                    (!ids.length ? 'Select at least one vehicle.' :
                    (!$plan.length ? 'Choose a plan.' : 'You will be redirected to DGePay to complete the payment.'))
                );
            }

            // quantity (number of plan periods)
            $('#qtyMinus').on('click', function () { $qty.val(Math.max(1, qty() - 1)); update(); });
            $('#qtyPlus').on('click', function () { $qty.val(Math.min(QTY_MAX, qty() + 1)); update(); });
            $qty.on('input change', function () { update(); });
            $qty.on('blur', function () { $qty.val(qty()); update(); });

            // vehicle ticked / unticked
            $form.on('change', '.dev-row input', function () { notice = ''; update(); });

            // plan chosen
            $form.on('change', 'input[name="plan_id"]', function () { notice = ''; update(); });

            // select all (only the rows matching the search)
            $all.on('change', function () {
                $rows.filter(':visible').find('input').prop('checked', this.checked);
                notice = '';
                update();
            });

            // search
            $('#devSearch').on('input keyup', function () {
                var q = $.trim($(this).val()).toLowerCase();
                $rows.each(function () {
                    $(this).toggle(!q || String($(this).data('search')).indexOf(q) !== -1);
                });
                update();
            });

            // cart: remove one / clear all
            $('#cartList').on('click', '[data-remove]', function () {
                $rows.filter('[data-id="' + $(this).data('remove') + '"]').find('input').prop('checked', false);
                notice = '';
                update();
            });
            $('#cartClear').on('click', function () {
                $rows.find('input').prop('checked', false);
                notice = '';
                update();
            });

            $form.on('submit', function (e) {
                if ($btn.prop('disabled')) { e.preventDefault(); return; }
                $qty.val(qty());
                busy = true;
                $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>&nbsp; Redirecting to DGePay...');
            });

            update();
        });
    </script>
@stop
