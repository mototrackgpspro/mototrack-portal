@extends('admin::Layouts.default')

@section('styles')
<style>
    #payment_report_table .panel-form .form-group.search{ width:auto; min-width:140px; }
    #payment_report_table .table-list th,
    #payment_report_table .table-list td{
        padding-left:10px;
        padding-right:10px;
        text-align:center;
    }
    #payment_report_table .table-list th.first-col,
    #payment_report_table .table-list td.first-col{
        text-align:left;
    }
    #payment_report_table .panel-heading{
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        gap:10px;
    }
    #payment_report_table .panel-form{
        float:none;
        margin-left:auto;
    }
    #payment_report_table .report-actions{
        white-space:nowrap;
    }
    .status-badge{
        display:inline-block;
        padding:2px 8px;
        border-radius:10px;
        font-size:11px;
        font-weight:bold;
        color:#fff;
    }
    .status-paid{ background:#5cb85c; }
    .status-due{ background:#d9534f; }
    .status-expired{ background:#d9534f; }
    .status-expiring_soon{ background:#f0ad4e; color:#333; }
    #payment_report_table .table-list tfoot td{
        font-weight:bold;
        border-top:2px solid #ddd;
        padding:10px;
    }
</style>
@stop

@section('content')
    <div class="panel panel-default" id="payment_report_table">

        <div class="panel-heading">
            <div class="panel-title">
                <i class="icon fa fa-credit-card"></i> Payment Report
            </div>

            @include('admin::Layouts.partials.table_print_export', [
                'tableSelector' => '#payment_report_table_data',
                'filename'      => 'payment_report_' . date('Y-m-d_H-i-s'),
                'title'         => 'Payment Report',
            ])

            <form class="panel-form" method="get" action="{{ route('reports.payment_report') }}">
                <div class="form-group search">
                    <input type="text" name="search_phrase" value="{{ $search }}" class="form-control" placeholder="{{ trans('admin.search_it') }}">
                </div>
                <div class="form-group search">
                    <select name="status" class="form-control">
                        <option value="all" {{ $status == 'all' ? 'selected' : '' }}>All Status</option>
                        <option value="paid" {{ $status == 'paid' ? 'selected' : '' }}>Paid</option>
                        <option value="due" {{ $status == 'due' ? 'selected' : '' }}>Due</option>
                        <option value="expired" {{ $status == 'expired' ? 'selected' : '' }}>Expired</option>
                        <option value="expiring_soon" {{ $status == 'expiring_soon' ? 'selected' : '' }}>Expiring Soon</option>
                    </select>
                </div>
                <div class="form-group search">
                    <select name="month" class="form-control">
                        <option value="">All Months</option>
                        @foreach ($months as $m)
                            <option value="{{ $m['value'] }}" {{ $month == $m['value'] ? 'selected' : '' }}>{{ $m['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group search">
                    <button type="submit" class="btn btn-sm btn-main">{{ trans('Filter') }}</button>
                </div>
            </form>
        </div>

        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-list" id="payment_report_table_data">
                    <thead>
                    <tr>
                        <th class="first-col">Sl.</th>
                        <th class="first-col">Customer</th>
                        <th class="first-col">Device</th>
                        <th class="first-col">Plate No</th>
                        <th>Status</th>
                        <th>Expiration Date</th>
                        <th>Last Payment</th>
                        <th>Amount</th>
                    </tr>
                    </thead>

                    <tbody>
                    @php $si = $items->firstItem(); @endphp
                    @forelse ($items as $row)
                        <tr>
                            <td class="first-col">{{ $si++ }}</td>
                            <td class="first-col">{{ $row['customer_name'] }}</td>
                            <td class="first-col">{{ $row['name'] }}</td>
                            <td class="first-col">{{ $row['plate_number'] }}</td>
                            <td>
                                <span class="status-badge status-{{ $row['payment_status'] }}">
                                    {{ ucfirst(str_replace('_', ' ', $row['payment_status'])) }}
                                </span>
                            </td>
                            <td>{{ $row['expiration_date'] }}</td>
                            <td>{{ $row['last_payment'] }}</td>
                            <td>{{ $row['amount'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="8">{!! trans('admin.no_data') !!}</td>
                        </tr>
                    @endforelse
                    </tbody>

                    <tfoot>
                    <tr>
                        <td class="first-col" colspan="7">Total Paid Amount</td>
                        <td>{{ number_format($totalPaidAmount, 2) }}</td>
                    </tr>
                    <tr>
                        <td class="first-col" colspan="7">Total Due Amount</td>
                        <td>{{ number_format($totalDueAmount, 2) }}</td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="nav-pagination">
            {!! $items->render() !!}
        </div>
    </div>
@stop
