@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
@stop

@section('content')
    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="panel-title">{{ $isSales ? 'Due Customers' : 'Customers' }}
                @if ($staffScope->regionTitle()) <span class="staff-muted">&middot; {{ $staffScope->regionTitle() }}</span> @endif
            </div>
        </div>
        <div class="panel-body">
            <form method="GET" class="staff-filter" style="margin-bottom:12px">
                <div class="form-group">
                    <label>Search</label>
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Email or phone">
                </div>
                <button class="btn btn-primary" type="submit">Filter</button>
            </form>

            <div class="table-responsive">
                <table class="table table-list">
                    <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Type</th>
                        <th>Sub region</th>
                        <th>Vehicles</th>
                        <th>Due vehicles</th>
                        <th>Last payment</th>
                        <th>Status</th>
                        <th style="text-align:right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($customers as $c)
                        <tr>
                            <td><a href="{{ route('staff.customers.show', $c->id) }}">{{ $c->email }}</a></td>
                            <td>{{ $c->phone_number ?: '-' }}</td>
                            <td>{{ ucfirst($c->user_type ?: '-') }}</td>
                            <td>{{ optional($c->subRegion)->title ?? '-' }}</td>
                            <td>{{ $counts[$c->id]['vehicles'] ?? 0 }}</td>
                            <td>
                                @if (($counts[$c->id]['due'] ?? 0) > 0)
                                    <span class="label badge-due">{{ $counts[$c->id]['due'] }}</span>
                                @else
                                    <span class="label badge-paid">0</span>
                                @endif
                            </td>
                            <td>{{ isset($lastPaid[$c->id]) ? \Carbon\Carbon::parse($lastPaid[$c->id])->format('d M Y') : '-' }}</td>
                            <td>{{ $c->active ? 'Active' : 'Inactive' }}</td>
                            <td class="staff-actions">
                                <a class="staff-btn staff-btn-view" href="{{ route('staff.customers.show', $c->id) }}"><i class="fa fa-eye"></i> Details</a>
                                <a class="staff-btn staff-btn-pay" href="{{ route('staff.pay.create', ['customer_id' => $c->id]) }}"><i class="fa fa-money"></i> Take payment</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="no-data">{!! trans('admin.no_data') !!}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            {{ $customers->links() }}
        </div>
    </div>
@stop
