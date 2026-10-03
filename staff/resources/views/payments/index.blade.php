@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
@stop

@section('content')
    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="panel-title">Customer Payments
                @if ($staffScope->regionTitle()) <span class="staff-muted">&middot; {{ $staffScope->regionTitle() }}</span> @endif
            </div>
        </div>
        <div class="panel-body">
            <form method="GET" class="staff-filter" style="margin-bottom:12px">
                <div class="form-group"><label>From</label><input type="date" name="from" value="{{ $from }}" class="form-control"></div>
                <div class="form-group"><label>To</label><input type="date" name="to" value="{{ $to }}" class="form-control"></div>
                <button class="btn btn-primary" type="submit">Filter</button>
                <div style="margin-left:auto; font-size:16px">Total: <strong>{{ $currency }}{{ number_format($total, 2) }}</strong></div>
            </form>

            @include('staff::payments.table', ['showOwner' => true])

            {{ $payments->links() }}
        </div>
    </div>
@stop
