@extends('admin::Layouts.default')

@section('styles')
<style>
    #payment_report_table .panel-heading .top-row{
        display:flex;
        align-items:center;
        justify-content:space-between;
        margin-bottom:8px;
    }
    #payment_report_table .panel-form{
        width:100%;
    }
    #payment_report_table .filter-form{
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        gap:6px;
    }
    #payment_report_table .filter-form .form-group{
        margin-bottom:0;
    }
    #payment_report_table .filter-form .form-group label{
        font-size:11px;
        margin-bottom:1px;
        display:block;
    }
    #payment_report_table .filter-form .form-control{
        height:30px;
        padding:4px 8px;
        font-size:12px;
    }
    #payment_report_table .filter-form .btn{
        margin-top:18px;
    }
    #payment_report_table_data.table-list th,
    #payment_report_table_data.table-list td{
        padding:6px 8px;
        text-align:center;
        font-size:12px;
        white-space:nowrap;
    }
    #payment_report_table_data.table-list th.first-col,
    #payment_report_table_data.table-list td.first-col{
        text-align:left;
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
    .status-due{ background:#f0ad4e; }
    .status-expired{ background:#d9534f; }
    .status-expiring_soon{ background:#f0ad4e; color:#333; }
    .btn-renew{
        padding:2px 10px;
        font-size:11px;
    }
</style>
@stop

@section('content')
    <div class="panel panel-default" id="payment_report_table">

        <div class="panel-heading">
            <div class="top-row">
                <div class="panel-title">
                    <i class="fa fa-credit-card"></i> Payment Report
                </div>

                @include('admin::Layouts.partials.table_print_export', [
                    'tableSelector' => '#payment_report_table_data',
                    'filename'      => 'payment_report_' . date('Y-m-d_H-i-s'),
                    'title'         => 'Payment Report',
                ])
            </div>

            <form class="panel-form" method="get" action="{{ route('reports.payment_report') }}">
                <div class="filter-form">
                    <div class="form-group">
                        <label>Search</label>
                        <input type="text" name="search_phrase" value="{{ $search }}" class="form-control" placeholder="Name / Plate / Email">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="all" {{ $status == 'all' ? 'selected' : '' }}>All Status</option>
                            <option value="paid" {{ $status == 'paid' ? 'selected' : '' }}>Paid</option>
                            <option value="due" {{ $status == 'due' ? 'selected' : '' }}>Due</option>
                            <option value="expired" {{ $status == 'expired' ? 'selected' : '' }}>Expired</option>
                            <option value="expiring_soon" {{ $status == 'expiring_soon' ? 'selected' : '' }}>Expiring Soon</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Month</label>
                        <select name="month" class="form-control">
                            <option value="">All Months</option>
                            @foreach ($months as $m)
                                <option value="{{ $m['value'] }}" {{ $month == $m['value'] ? 'selected' : '' }}>{{ $m['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-sm btn-main">Apply</button>
                    </div>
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
                        <th>Action</th>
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
                            <td>
                                @if($row['is_expired'] || $row['is_expiring_soon'])
                                    <a href="{{ route('device_plans.index', $row['device_id']) }}" class="btn btn-xs btn-warning btn-renew">
                                        <i class="fa fa-refresh"></i> Renew
                                    </a>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="no-data" colspan="9">{!! trans('admin.no_data') !!}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="nav-pagination">
            {!! $items->render() !!}
        </div>
    </div>
@stop

@section('javascript')
<script>
    $(function () {
        var $input    = $('#device_search');
        var $hidden   = $('#device_id');
        var list      = document.getElementById('device_list');
        var previous  = $hidden ? $hidden.val() : '';

        if ($input.length) {
            $input.data('label', $input.val());

            $input.on('change', function () {
                var value = $input.val().trim();
                var id    = '';

                if (value) {
                    var matched = false;

                    if (list) {
                        for (var i = 0; i < list.options.length; i++) {
                            if (list.options[i].value === value) {
                                id      = list.options[i].getAttribute('data-device-id') || '';
                                matched = true;
                                break;
                            }
                        }
                    }

                    if (!matched) {
                        $input.val($input.data('label'));
                        return;
                    }
                }

                if (id !== previous) {
                    previous = id;
                    $hidden.val(id).closest('form').submit();
                }
            });

            $input.closest('form').on('submit', function () {
                if (!$input.val().trim()) {
                    $hidden.val('');
                }
            });
        }
    });
</script>
@stop
