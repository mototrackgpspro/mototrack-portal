@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
@stop

@section('content')
    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="panel-title">
                {{ $staffRole }} Dashboard
                @if ($region) <span class="staff-muted">&middot; Region: {{ $region }}</span> @endif
            </div>
        </div>
        <div class="panel-body">
            @unless ($hasRegion)
                <div class="alert alert-warning">
                    No region is assigned to your account, so there is no customer data to show.
                    Please ask the admin to set your Region.
                </div>
            @endunless

            <div class="staff-cards">
                <div class="staff-card"><a href="{{ route('staff.customers.index') }}">
                    <div class="n">{{ $customers }}</div><div class="t">{{ $isSales ? 'Due customers' : 'Customers' }}</div>
                </a></div>
                <div class="staff-card"><a href="{{ $isHead ? route('staff.vehicles.index') : route('staff.customers.index') }}">
                    <div class="n">{{ $vehicles }}</div><div class="t">Vehicles</div>
                </a></div>
                <div class="staff-card"><a href="{{ $isHead ? route('staff.vehicles.index', ['payment' => 'due']) : route('staff.customers.index') }}">
                    <div class="n">{{ $due }}</div><div class="t">Due this month</div>
                </a></div>
                <div class="staff-card">
                    <div class="n">{{ $expiringSoon }}</div><div class="t">Expiring in 7 days</div>
                </div>
                <div class="staff-card">
                    <div class="n">{{ $expired }}</div><div class="t">Expired</div>
                </div>
                @if ($isHead)
                    <div class="staff-card"><a href="{{ route('staff.payments.index') }}">
                        <div class="n">{{ $currency }}{{ number_format($collected, 2) }}</div><div class="t">Collected this month</div>
                    </a></div>
                @endif
            </div>

            <a class="btn btn-primary" href="{{ route('staff.pay.create') }}"><i class="fa fa-money"></i> Take an online payment (DGePay)</a>
        </div>
    </div>
@stop
