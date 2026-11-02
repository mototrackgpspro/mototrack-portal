@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
@stop

@section('content')
    <p><a href="{{ route('staff.customers.index') }}">&larr; Back to customers</a></p>

    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="panel-title">Customer: {{ $customer->email }}</div>
        </div>
        <div class="panel-body">
            <div class="row">
                <dl class="col-sm-3 staff-dl"><dt>Email</dt><dd>{{ $customer->email }}</dd></dl>
                <dl class="col-sm-3 staff-dl"><dt>Phone</dt><dd>{{ $customer->phone_number ?: '-' }}</dd></dl>
                <dl class="col-sm-2 staff-dl"><dt>Type</dt><dd>{{ ucfirst($customer->user_type ?: '-') }}</dd></dl>
                <dl class="col-sm-2 staff-dl"><dt>Region</dt><dd>{{ optional($customer->region)->title ?? '-' }} / {{ optional($customer->subRegion)->title ?? '-' }}</dd></dl>
                <dl class="col-sm-2 staff-dl"><dt>Account</dt><dd>{{ $customer->active ? 'Active' : 'Inactive' }}</dd></dl>
            </div>
            <a class="btn btn-primary" href="{{ route('staff.pay.create', ['customer_id' => $customer->id]) }}"><i class="fa fa-money"></i> Take payment (DGePay)</a>
        </div>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Vehicles ({{ count($vehicles) }})</div></div>
        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list">
                    <thead>
                    <tr>
                        <th></th>
                        <th>Name</th>
                        <th>Plate</th>
                        <th>IMEI</th>
                        @if ($isHead) <th>SIM number</th> @endif
                        <th>Online</th>
                        <th>Last connection</th>
                        <th>Expiry</th>
                        <th>Plan status</th>
                                <th>Account status</th>
                                <th>Payment status</th>
                        @if ($isHead) <th style="text-align:right">Actions</th> @endif
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($vehicles as $v)
                        <tr>
                            <td>@if ($v['icon'])<img src="{{ asset($v['icon']) }}" style="width:24px;height:24px;object-fit:contain">@endif</td>
                            <td>{{ $v['name'] }}</td>
                            <td>{{ $v['plate'] }}</td>
                            <td>{{ $v['imei'] }}</td>
                            @if ($isHead) <td>{{ $v['sim'] }}</td> @endif
                            <td><span class="dot {{ $v['online'] ? 'on' : '' }}"></span></td>
                            <td>{{ $v['last'] }}</td>
                            <td>{{ $v['expiry'] }}</td>
                            <td>@include('staff::partials.vehicle_badges', ['v' => $v, 'part' => 'plan'])</td>
                            <td>@include('staff::partials.vehicle_badges', ['v' => $v, 'part' => 'account'])</td>
                            <td>@include('staff::partials.vehicle_badges', ['v' => $v, 'part' => 'payment'])</td>
                            @if ($isHead)
                                <td class="staff-actions">@if ($canEdit)<a class="staff-btn staff-btn-edit" title="Edit icon / plate" href="{{ route('staff.vehicles.edit', $v['id']) }}"><i class="fa fa-pencil"></i> Edit</a>@endif</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="12" class="no-data">{!! trans('admin.no_data') !!}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($isHead)
        <div class="panel panel-default">
            <div class="panel-heading"><div class="panel-title">Payment history (last 100)</div></div>
            <div class="panel-body">
                @include('staff::payments.table', ['payments' => $payments, 'owners' => [], 'currency' => settings('currency.symbol'), 'showOwner' => false])
            </div>
        </div>
    @endif
@stop
