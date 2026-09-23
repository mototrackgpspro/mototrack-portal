@extends('admin::Layouts.modal')

@section('modal_class', 'modal-md')

@section('title')
    <i class="icon fa fa-credit-card"></i> Bulk Payment
@stop

@section('body')
    @if($devices->isEmpty())
        <div class="alert alert-warning">Please select at least one device before making a bulk payment.</div>
    @else
    {!! Form::open(['route' => ['admin.objects.bulk_payment.store'], 'method' => 'POST', 'id' => 'bulk-payment-form']) !!}
        @foreach($devices as $device)
            {!! Form::hidden('id[]', $device->id) !!}
        @endforeach

        <div id="bulk-payment-step-1">
            @if($plans->count())
                <div class="form-group">
                    {!! Form::label('plan_id', 'Select Plan') !!}
                    {!! Form::select('plan_id', $plans->pluck('title', 'id'), null, ['class' => 'form-control', 'id' => 'bulk-plan-select', 'required' => 'required']) !!}
                </div>

                <div class="form-group">
                    {!! Form::label('months', 'Number of Months') !!}
                    {!! Form::number('months', 1, ['class' => 'form-control', 'id' => 'bulk-months-input', 'min' => 1, 'required' => 'required']) !!}
                </div>

                <div class="form-group">
                    <label>Devices</label>
                    <p class="form-control-static">
                        {{ $devices->count() }} selected
                        <small class="text-muted">
                            ({{ $devices->take(4)->pluck('name')->implode(', ') }}{{ $devices->count() > 4 ? ', ...' : '' }})
                        </small>
                    </p>
                </div>

                <button type="button" class="btn btn-action" id="bulk-payment-next">Next</button>
            @else
                <div class="alert alert-danger">No plans available.</div>
            @endif
        </div>

        <div id="bulk-payment-step-2" style="display: none;">
            <table class="table table-striped">
                <tr>
                    <td><strong>Plan</strong></td>
                    <td id="bulk-summary-plan"></td>
                </tr>
                <tr>
                    <td><strong>Duration</strong></td>
                    <td id="bulk-summary-duration"></td>
                </tr>
                <tr>
                    <td><strong>Devices</strong></td>
                    <td id="bulk-summary-devices">
                        @foreach($devices as $device)
                            <div>
                                {{ $device->name ?: ($device->plate_number ?: 'N/A') }}
                                @if($device->name && $device->plate_number)
                                    <span class="text-muted">({{ $device->plate_number }})</span>
                                @endif
                            </div>
                        @endforeach
                    </td>
                </tr>
                <tr>
                    <td><strong>Amount / Device</strong></td>
                    <td id="bulk-summary-unit"></td>
                </tr>
                <tr>
                    <td><strong>Total Amount</strong></td>
                    <td id="bulk-summary-total"></td>
                </tr>
            </table>

            <button type="button" class="btn btn-default" id="bulk-payment-back">Back</button>
        </div>
    {!! Form::close() !!}

    <script>
        var bulkPlans = {!! $plans->toJson() !!};
        var bulkDeviceCount = {{ $devices->count() }};
        var bulkCurrency = @json(settings('currency.symbol'));

        function bulkPlan() {
            var id = $('#bulk-plan-select').val();
            return bulkPlans.find(function (p) { return p.id == id; });
        }

        $(document).off('click', '#bulk-payment-next');
        $(document).on('click', '#bulk-payment-next', function () {
            var plan = bulkPlan();
            var months = parseInt($('#bulk-months-input').val(), 10) || 1;

            if (!plan) {
                toastr.warning('Please select a plan');
                return;
            }

            var price = parseFloat(plan.price) || 0;
            var unit = (price * months).toFixed(2);
            var total = (unit * bulkDeviceCount).toFixed(2);

            $('#bulk-summary-plan').text(plan.title);
            $('#bulk-summary-duration').text(months + ' month(s)');
            $('#bulk-summary-unit').text(bulkCurrency + ' ' + unit);
            $('#bulk-summary-total').text(bulkCurrency + ' ' + total);

            $('#bulk-payment-step-1').hide();
            $('#bulk-payment-step-2').show();
            $('#bulk-payment-confirm').prop('disabled', false);
        });

        $(document).off('click', '#bulk-payment-back');
        $(document).on('click', '#bulk-payment-back', function () {
            $('#bulk-payment-step-2').hide();
            $('#bulk-payment-step-1').show();
        });
    </script>
    @endif
@stop

@section('footer')
    @if($devices->isNotEmpty() && $plans->count())
    <button type="button" class="btn btn-action" data-submit="modal" id="bulk-payment-confirm" disabled>{{ trans('admin.confirm') }}</button>
    @endif
    <button type="button" class="btn btn-default" data-dismiss="modal">{!! trans('global.cancel') !!}</button>
@stop
