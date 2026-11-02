@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
@stop

@section('content')
    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="panel-title">Vehicles
                @if ($staffScope->regionTitle()) <span class="staff-muted">&middot; {{ $staffScope->regionTitle() }}</span> @endif
            </div>
        </div>
        <div class="panel-body">
            <form method="GET" class="staff-filter" style="margin-bottom:12px">
                <div class="form-group">
                    <label>Search</label>
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Name, IMEI, SIM or plate">
                </div>
                <div class="form-group">
                    <label>Payment</label>
                    <select name="payment" class="form-control">
                        <option value="">All</option>
                        <option value="paid" {{ $payment === 'paid' ? 'selected' : '' }}>Paid this month</option>
                        <option value="due" {{ $payment === 'due' ? 'selected' : '' }}>Due</option>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit">Filter</button>
            </form>

            <div class="table-responsive">
                <table class="table table-list">
                    <thead>
                    <tr>
                        <th></th>
                        <th>Name</th>
                        <th>Plate</th>
                        <th>IMEI</th>
                        <th>SIM number</th>
                        <th>Customer</th>
                        <th>Online</th>
                        <th>Last connection</th>
                        <th>Expiry</th>
                        <th>Plan status</th>
                                <th>Account status</th>
                                <th>Payment status</th>
                        <th style="text-align:right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($vehicles as $v)
                        <tr>
                            <td>@if ($v['icon'])<img src="{{ asset($v['icon']) }}" style="width:24px;height:24px;object-fit:contain">@endif</td>
                            <td>{{ $v['name'] }}</td>
                            <td>{{ $v['plate'] }}</td>
                            <td>{{ $v['imei'] }}</td>
                            <td>{{ $v['sim'] }}</td>
                            <td>
                                @if ($v['owner_id'])
                                    <a href="{{ route('staff.customers.show', $v['owner_id']) }}">{{ $v['owner'] }}</a>
                                @else - @endif
                            </td>
                            <td><span class="dot {{ $v['online'] ? 'on' : '' }}"></span></td>
                            <td>{{ $v['last'] }}</td>
                            <td>{{ $v['expiry'] }}</td>
                            <td>@include('staff::partials.vehicle_badges', ['v' => $v, 'part' => 'plan'])</td>
                            <td>@include('staff::partials.vehicle_badges', ['v' => $v, 'part' => 'account'])</td>
                            <td>@include('staff::partials.vehicle_badges', ['v' => $v, 'part' => 'payment'])</td>
                            <td class="staff-actions">
                                @if ($canEdit)
                                <a class="staff-btn staff-btn-edit" title="Edit icon / plate" href="{{ route('staff.vehicles.edit', $v['id']) }}"><i class="fa fa-pencil"></i> Edit</a>
                                @endif
                                @if ($v['owner_id'])
                                    <a class="staff-btn staff-btn-pay" href="{{ route('staff.pay.create', ['customer_id' => $v['owner_id'], 'device_id' => [$v['id']]]) }}"><i class="fa fa-money"></i> Pay</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="13" class="no-data">{!! trans('admin.no_data') !!}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            {{ $devices->links() }}
        </div>
    </div>
@stop
