@extends('admin::Layouts.modal')

@section('modal_class', 'modal-md')

@section('title')
    <i class="icon fa fa-credit-card"></i> Record Payment
@stop

@section('body')
    {!! Form::open(['route' => ['admin.objects.payment.store', $device->id], 'method' => 'POST', 'id' => 'admin-payment-form']) !!}
        <div class="form-group">
            <label><strong>Device:</strong></label>
            <p>{{ $device->name }} ({{ $device->plate_number }})</p>
        </div>

        <div class="form-group">
            <label><strong>Current Expiration:</strong></label>
            <p>{{ $device->hasExpireDate() ? $device->expiration_date : 'Unlimited' }}</p>
        </div>

        @if($plans->count())
            <div class="form-group">
                {!! Form::label('plan_id', 'Select Plan') !!}
                {!! Form::select('plan_id', $plans->pluck('title', 'id'), null, ['class' => 'form-control', 'id' => 'plan-select', 'required' => 'required']) !!}
            </div>

            <div class="form-group">
                <label>Amount</label>
                <input type="text" class="form-control" id="plan-amount" readonly>
            </div>
        @else
            <div class="form-group">
                <label>Amount</label>
                <input type="number" name="custom_price" class="form-control" step="0.01" min="0" required placeholder="Enter amount">
            </div>
        @endif

        <input type="hidden" name="gateway" value="admin">
    {!! Form::close() !!}

    @if($plans->count())
    <script>
        var plans = {!! $plans->toJson() !!};
        $(document).off('change', '#plan-select');
        $(document).on('change', '#plan-select', function() {
            var planId = $(this).val();
            var plan = plans.find(function(p) { return p.id == planId; });
            if (plan) {
                $('#plan-amount').val(plan.price ? parseFloat(plan.price).toFixed(2) : '0.00');
            }
        });
        $(document).ready(function() {
            $('#plan-select').trigger('change');
        });
    </script>
    @endif

    <script>
        function admin_payment_modal_callback(res) {
            if (res && res.status) {
                setTimeout(function () {
                    window.location.reload();
                }, 600);
            }
        }
    </script>
@stop

@section('footer')
    <button type="button" class="btn btn-action" data-submit="modal">Confirm Payment</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!! trans('global.cancel') !!}</button>
@stop
