@extends('admin::Layouts.default')

@section('styles')
<style>
    #subacc {
        --sa-red: #dc2626;
        --sa-red-dark: #b91c1c;
        --sa-navy: #0f172a;
        --sa-muted: #64748b;
        --sa-border: #e2e8f0;
        --sa-soft: #f8fafc;
        --sa-ok: #16a34a;
        color: var(--sa-navy);
        padding-bottom: 28px;
    }
    #subacc .sa-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        background: #fff;
        border: 1px solid var(--sa-border);
        border-radius: 14px;
        padding: 18px 22px;
        margin-bottom: 18px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    #subacc .sa-header h2 {
        margin: 0 0 4px;
        font-size: 20px;
        font-weight: 700;
        color: var(--sa-navy);
    }
    #subacc .sa-header p {
        margin: 0;
        font-size: 13px;
        color: var(--sa-muted);
    }
    #subacc .btn-sa-primary {
        background: var(--sa-red);
        color: #fff;
        border: 0;
        border-radius: 9px;
        padding: 9px 16px;
        font-weight: 600;
        font-size: 13.5px;
    }
    #subacc .btn-sa-primary:hover,
    #subacc .btn-sa-primary:focus {
        background: var(--sa-red-dark);
        color: #fff;
    }
    #subacc .sa-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }
    @media (max-width: 900px) {
        #subacc .sa-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    #subacc .sa-stat {
        background: #fff;
        border: 1px solid var(--sa-border);
        border-radius: 12px;
        padding: 14px 16px;
    }
    #subacc .sa-stat .lbl {
        font-size: 11.5px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .4px;
        color: var(--sa-muted);
    }
    #subacc .sa-stat .val {
        font-size: 24px;
        font-weight: 700;
        margin-top: 4px;
        color: var(--sa-navy);
    }
    #subacc .sa-card {
        background: #fff;
        border: 1px solid var(--sa-border);
        border-radius: 14px;
        margin-bottom: 20px;
        overflow: hidden;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    #subacc .sa-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 18px;
        border-bottom: 1px solid var(--sa-border);
        background: var(--sa-soft);
    }
    #subacc .sa-card-head h4 {
        margin: 0;
        font-size: 15px;
        font-weight: 700;
    }
    #subacc .sa-card-head small {
        color: var(--sa-muted);
        font-size: 12px;
    }
    #subacc .table {
        margin-bottom: 0;
    }
    #subacc .table > thead > tr > th {
        background: #f8fafc;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .3px;
        border-bottom: 1px solid var(--sa-border);
        padding: 11px 14px;
    }
    #subacc .table > tbody > tr > td {
        vertical-align: middle;
        padding: 12px 14px;
        border-top: 1px solid #f1f5f9;
        font-size: 13.5px;
    }
    #subacc .sa-badge {
        display: inline-block;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 600;
    }
    #subacc .sa-badge-ok { background: #dcfce7; color: #166534; }
    #subacc .sa-badge-off { background: #fee2e2; color: #991b1b; }
    #subacc .sa-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #eff6ff;
        color: #1e40af;
        border: 1px solid #bfdbfe;
        border-radius: 999px;
        padding: 3px 9px;
        font-size: 12px;
        font-weight: 600;
        margin: 2px 4px 2px 0;
    }
    #subacc .sa-chip form { display: inline; margin: 0; }
    #subacc .sa-chip button {
        border: 0;
        background: none;
        color: #1e40af;
        font-weight: 700;
        padding: 0 2px;
        line-height: 1;
        cursor: pointer;
    }
    #subacc .sa-chip button:hover { color: var(--sa-red); }
    #subacc .sa-dev-check-list {
        max-height: 260px;
        overflow-y: auto;
        border: 1px solid var(--sa-border);
        border-radius: 10px;
        padding: 6px;
        background: #fff;
    }
    #subacc .sa-dev-check {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 10px;
        border-radius: 8px;
        margin: 0;
        font-weight: 500;
        cursor: pointer;
    }
    #subacc .sa-dev-check:hover { background: #f8fafc; }
    #subacc .sa-dev-check input { margin: 0; width: 16px; height: 16px; }
    #subacc .sa-empty {
        padding: 32px 18px;
        text-align: center;
        color: var(--sa-muted);
    }
    #subacc .sa-move-form {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    #subacc .sa-move-form select {
        height: 32px;
        font-size: 12.5px;
        padding: 4px 8px;
        min-width: 185px;
    }
</style>
@stop

@section('content')
@php
    $activeCount = $subAccounts->where('active', 1)->count();
    $assignedVehicleCount = collect($deviceAssignments)->filter(function ($list) { return count($list) > 0; })->count();
@endphp

<div id="subacc">
    <div class="sa-header">
        <div>
            <h2><i class="fa fa-users" style="color:#dc2626;margin-right:8px;"></i>Sub Accounts</h2>
            <p>Create sub-accounts and assign or move your vehicles between them. Billing stays strictly with your main account — sub-accounts can only view assigned vehicles, tracking, and reports.</p>
        </div>
        <button type="button" class="btn btn-sa-primary" data-toggle="modal" data-target="#createSubAccountModal">
            <i class="fa fa-plus"></i> Create Sub Account
        </button>
    </div>

    @if (session('sub_success'))
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <i class="fa fa-check-circle"></i> {{ session('sub_success') }}
        </div>
    @endif

    @if (session('sub_error'))
        <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <i class="fa fa-exclamation-triangle"></i> {{ session('sub_error') }}
        </div>
    @endif

    <div class="sa-stats">
        <div class="sa-stat">
            <div class="lbl">Sub Accounts</div>
            <div class="val">{{ $subAccounts->count() }}</div>
        </div>
        <div class="sa-stat">
            <div class="lbl">Active Sub Accounts</div>
            <div class="val" style="color:#16a34a;">{{ $activeCount }}</div>
        </div>
        <div class="sa-stat">
            <div class="lbl">My Fleet Vehicles</div>
            <div class="val">{{ $devices->count() }}</div>
        </div>
        <div class="sa-stat">
            <div class="lbl">Vehicles Shared to Sub Accounts</div>
            <div class="val" style="color:#2563eb;">{{ $assignedVehicleCount }}</div>
        </div>
    </div>

    {{-- Sub Accounts List --}}
    <div class="sa-card">
        <div class="sa-card-head">
            <h4>Sub Accounts List</h4>
            <small>Sub-accounts can log in on the web portal or MotoTrack mobile app using their phone number (or username) and password.</small>
        </div>

        @if ($subAccounts->isEmpty())
            <div class="sa-empty">
                <i class="fa fa-user-plus" style="font-size:28px;color:#cbd5e1;display:block;margin-bottom:8px;"></i>
                No sub-accounts yet. Click <strong>Create Sub Account</strong> to add your first sub-account.
            </div>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Phone / Login</th>
                            <th>Status</th>
                            <th>Assigned Vehicles</th>
                            <th style="width:240px;text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subAccounts as $sub)
                            @php
                                $subName = trim((string) optional($sub->client)->first_name . ' ' . (string) optional($sub->client)->last_name);
                                if ($subName === '') {
                                    $subName = $sub->phone_number ?: ($sub->username ?: ('Sub #' . $sub->id));
                                }
                                $subDevIds = $sub->devices->pluck('id')->map(function ($v) { return (int) $v; })->all();
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $subName }}</strong>
                                    <div style="font-size:11.5px;color:#64748b;">Tracking &amp; Reports Only</div>
                                </td>
                                <td>
                                    <div><i class="fa fa-phone" style="color:#64748b;width:14px;"></i> {{ $sub->phone_number ?: '—' }}</div>
                                    @if ($sub->username)
                                        <div style="font-size:12px;color:#64748b;"><i class="fa fa-user" style="width:14px;"></i> {{ $sub->username }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($sub->active)
                                        <span class="sa-badge sa-badge-ok">Active</span>
                                    @else
                                        <span class="sa-badge sa-badge-off">Disabled</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($sub->devices->isEmpty())
                                        <span style="color:#94a3b8;font-size:12.5px;">No vehicles assigned</span>
                                    @else
                                        @foreach ($sub->devices as $d)
                                            <span class="sa-chip">
                                                <i class="fa fa-car"></i> {{ $d->name }}
                                                <form method="POST" action="{{ route('sub_accounts.move_device') }}" onsubmit="return confirm('Remove {{ addslashes($d->name) }} from {{ addslashes($subName) }}?');">
                                                    @csrf
                                                    <input type="hidden" name="device_id" value="{{ $d->id }}">
                                                    <input type="hidden" name="from_sub_account_id" value="{{ $sub->id }}">
                                                    <input type="hidden" name="to_sub_account_id" value="0">
                                                    <button type="submit" title="Remove from this sub-account">&times;</button>
                                                </form>
                                            </span>
                                        @endforeach
                                    @endif
                                </td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <button type="button"
                                            class="btn btn-xs btn-primary js-assign-btn"
                                            data-id="{{ $sub->id }}"
                                            data-name="{{ $subName }}"
                                            data-devices="{{ json_encode($subDevIds) }}">
                                        <i class="fa fa-car"></i> Vehicles
                                    </button>
                                    <button type="button"
                                            class="btn btn-xs btn-default js-edit-btn"
                                            data-id="{{ $sub->id }}"
                                            data-name="{{ $subName }}"
                                            data-phone="{{ $sub->phone_number }}"
                                            data-username="{{ $sub->username }}"
                                            data-active="{{ (int) $sub->active }}">
                                        <i class="fa fa-pencil"></i> Edit
                                    </button>
                                    <form method="POST" action="{{ route('sub_accounts.destroy', $sub->id) }}" style="display:inline;" onsubmit="return confirm('Delete sub-account {{ addslashes($subName) }}? Your vehicles will stay safely in your main account.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-danger">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Vehicle Assignment & Quick Move Table --}}
    <div class="sa-card">
        <div class="sa-card-head">
            <h4>Vehicle Assignment &amp; Quick Transfer</h4>
            <small>Assign any vehicle to a sub-account, move it to another sub-account, or remove it from all sub-accounts.</small>
        </div>

        @if ($devices->isEmpty())
            <div class="sa-empty">No vehicles found in your main account.</div>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Status &amp; Last Update</th>
                            <th>Monthly Plan</th>
                            <th>Currently Assigned Sub-Account(s)</th>
                            <th style="width:320px;">Assign / Move to Sub-Account</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($devices as $dev)
                            @php
                                $assignedSubs = $deviceAssignments[(int) $dev->id] ?? [];
                                $firstSubId = count($assignedSubs) === 1 ? (int) $assignedSubs[0]->id : 0;
                                $statusKey = $dev->getStatus();
                                $isOnline = in_array($statusKey, [\Tobuli\Entities\Device::STATUS_ONLINE, \Tobuli\Entities\Device::STATUS_ACK, \Tobuli\Entities\Device::STATUS_ENGINE], true);
                                $rawTime = optional($dev->traccar)->server_time ?: optional($dev->traccar)->time;
                                $lastUpdate = ($rawTime && strpos((string) $rawTime, '0000-00-00') !== 0)
                                    ? \Carbon\Carbon::parse($rawTime)->format('d M Y h:i A')
                                    : 'No data yet';
                                $planLabels = $dev->plans->map(function ($p) {
                                    $price = $p->price !== null ? rtrim(rtrim(number_format((float) $p->price, 2, '.', ''), '0'), '.') : null;
                                    return $p->title . ($price !== null ? ' (' . $price . ' TK)' : '');
                                })->filter()->values()->all();
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $dev->name }}</strong>
                                    @if ($dev->plate_number && $dev->plate_number !== $dev->name)
                                        <div style="font-size:12px;color:#64748b;">{{ $dev->plate_number }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($isOnline)
                                        <span class="sa-badge sa-badge-ok">Online</span>
                                    @else
                                        <span class="sa-badge sa-badge-off">Offline</span>
                                    @endif
                                    <div style="font-size:12px;color:#64748b;margin-top:3px;">
                                        <i class="fa fa-clock-o"></i> {{ $lastUpdate }}
                                    </div>
                                </td>
                                <td>
                                    @if (!empty($planLabels))
                                        <span style="font-weight:600;color:#1e293b;">{{ implode(', ', $planLabels) }}</span>
                                    @else
                                        <span style="color:#94a3b8;font-size:12.5px;">Standard</span>
                                    @endif
                                    @if (!$dev->isCorporate() && $dev->expiration_date && strpos((string) $dev->expiration_date, '0000-00-00') !== 0)
                                        <div style="font-size:11.5px;color:#64748b;margin-top:2px;">
                                            Exp: {{ \Carbon\Carbon::parse($dev->expiration_date)->format('d M Y') }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if (empty($assignedSubs))
                                        <span style="color:#94a3b8;font-size:12.5px;">Main account only</span>
                                    @else
                                        @foreach ($assignedSubs as $asub)
                                            @php
                                                $aname = trim((string) optional($asub->client)->first_name . ' ' . (string) optional($asub->client)->last_name) ?: $asub->phone_number;
                                            @endphp
                                            <span class="sa-chip">
                                                <i class="fa fa-user"></i> {{ $aname }}
                                                <form method="POST" action="{{ route('sub_accounts.move_device') }}">
                                                    @csrf
                                                    <input type="hidden" name="device_id" value="{{ $dev->id }}">
                                                    <input type="hidden" name="from_sub_account_id" value="{{ $asub->id }}">
                                                    <input type="hidden" name="to_sub_account_id" value="0">
                                                    <button type="submit" title="Remove from {{ $aname }}">&times;</button>
                                                </form>
                                            </span>
                                        @endforeach
                                    @endif
                                </td>
                                <td>
                                    @if ($subAccounts->isEmpty())
                                        <span style="color:#94a3b8;font-size:12px;">Create a sub-account first</span>
                                    @else
                                        <form method="POST" action="{{ route('sub_accounts.move_device') }}" class="sa-move-form">
                                            @csrf
                                            <input type="hidden" name="device_id" value="{{ $dev->id }}">
                                            <input type="hidden" name="from_sub_account_id" value="0">
                                            <select name="to_sub_account_id" class="form-control">
                                                <option value="0">-- Main account only (Unassign) --</option>
                                                @foreach ($subAccounts as $sub)
                                                    @php
                                                        $sname = trim((string) optional($sub->client)->first_name . ' ' . (string) optional($sub->client)->last_name) ?: $sub->phone_number;
                                                    @endphp
                                                    <option value="{{ $sub->id }}" {{ $firstSubId === (int) $sub->id ? 'selected' : '' }}>
                                                        {{ $sname }} ({{ $sub->phone_number }})
                                                    </option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn btn-xs btn-sa-primary" style="padding:6px 12px;">Apply</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

{{-- Create Sub Account Modal --}}
<div class="modal fade" id="createSubAccountModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content" style="border-radius:12px;overflow:hidden;">
            <form method="POST" action="{{ route('sub_accounts.store') }}">
                @csrf
                <div class="modal-header" style="background:#f8fafc;">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" style="font-weight:700;"><i class="fa fa-user-plus" style="color:#dc2626;margin-right:6px;"></i>Create Sub Account</h4>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Full Name <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="name" class="form-control" required maxlength="100" placeholder="e.g. Md. Mamun" value="{{ old('name') }}">
                    </div>
                    <div class="form-group">
                        <label>Phone Number (Login) <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="phone_number" class="form-control" required maxlength="20" placeholder="e.g. 01757999987 or +880 1757-999987" value="{{ old('phone_number') }}">
                    </div>
                    <div class="form-group">
                        <label>Username <small class="text-muted">(optional)</small></label>
                        <input type="text" name="username" class="form-control" maxlength="60" placeholder="Optional login username" value="{{ old('username') }}">
                    </div>
                    <div class="form-group">
                        <label>Password <span style="color:#dc2626;">*</span></label>
                        <input type="password" name="password" class="form-control" required minlength="6" placeholder="Minimum 6 characters">
                    </div>
                    @if ($devices->isNotEmpty())
                        <div class="form-group" style="margin-bottom:0;">
                            <label>Assign Vehicles <small class="text-muted">(optional — can be changed anytime)</small></label>
                            <div class="sa-dev-check-list">
                                @foreach ($devices as $dev)
                                    <label class="sa-dev-check">
                                        <input type="checkbox" name="device_ids[]" value="{{ $dev->id }}">
                                        <span><strong>{{ $dev->name }}</strong>@if ($dev->plate_number && $dev->plate_number !== $dev->name) <small class="text-muted">({{ $dev->plate_number }})</small>@endif</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sa-primary">Create Sub Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Edit Sub Account Modal --}}
<div class="modal fade" id="editSubAccountModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content" style="border-radius:12px;overflow:hidden;">
            <form method="POST" id="editSubAccountForm" action="">
                @csrf
                @method('PUT')
                <div class="modal-header" style="background:#f8fafc;">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" style="font-weight:700;"><i class="fa fa-pencil" style="color:#dc2626;margin-right:6px;"></i>Edit Sub Account</h4>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Full Name <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="name" id="edit_name" class="form-control" required maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Phone Number (Login) <span style="color:#dc2626;">*</span></label>
                        <input type="text" name="phone_number" id="edit_phone" class="form-control" required maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Username <small class="text-muted">(optional)</small></label>
                        <input type="text" name="username" id="edit_username" class="form-control" maxlength="60">
                    </div>
                    <div class="form-group">
                        <label>New Password <small class="text-muted">(leave blank to keep current password)</small></label>
                        <input type="password" name="password" id="edit_password" class="form-control" minlength="6" placeholder="Leave blank to keep unchanged">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label>Status</label>
                        <select name="active" id="edit_active" class="form-control">
                            <option value="1">Active (can log in)</option>
                            <option value="0">Disabled (login blocked)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sa-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Assign Vehicles Modal --}}
<div class="modal fade" id="assignVehiclesModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content" style="border-radius:12px;overflow:hidden;">
            <form method="POST" id="assignVehiclesForm" action="">
                @csrf
                <div class="modal-header" style="background:#f8fafc;">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" style="font-weight:700;"><i class="fa fa-car" style="color:#2563eb;margin-right:6px;"></i>Assign Vehicles — <span id="assignSubName"></span></h4>
                </div>
                <div class="modal-body">
                    <p style="font-size:13px;color:#64748b;margin-top:0;">Tick the vehicles this sub-account can track and view reports for. Your main account always keeps access and billing.</p>
                    <div class="sa-dev-check-list">
                        @foreach ($devices as $dev)
                            <label class="sa-dev-check">
                                <input type="checkbox" class="js-assign-dev-cb" name="device_ids[]" value="{{ $dev->id }}">
                                <span><strong>{{ $dev->name }}</strong>@if ($dev->plate_number && $dev->plate_number !== $dev->name) <small class="text-muted">({{ $dev->plate_number }})</small>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="checkbox" style="margin-top:12px;margin-bottom:0;">
                        <label style="font-weight:600;color:#334155;">
                            <input type="checkbox" name="move_exclusive" value="1">
                            Move selected vehicles away from other sub-accounts (exclusive assignment)
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sa-primary">Save Vehicle Assignment</button>
                </div>
            </form>
        </div>
    </div>
</div>
@stop

@section('javascript')
<script>
(function () {
    var baseUpdateUrl = "{{ url('sub-accounts') }}";

    $(document).on('click', '.js-edit-btn', function () {
        var $b = $(this);
        $('#editSubAccountForm').attr('action', baseUpdateUrl + '/' + $b.data('id'));
        $('#edit_name').val($b.data('name') || '');
        $('#edit_phone').val($b.data('phone') || '');
        $('#edit_username').val($b.data('username') || '');
        $('#edit_password').val('');
        $('#edit_active').val(String($b.data('active')));
        $('#editSubAccountModal').modal('show');
    });

    $(document).on('click', '.js-assign-btn', function () {
        var $b = $(this);
        var ids = $b.data('devices') || [];
        if (typeof ids === 'string') {
            try { ids = JSON.parse(ids); } catch (e) { ids = []; }
        }
        $('#assignVehiclesForm').attr('action', baseUpdateUrl + '/' + $b.data('id') + '/devices');
        $('#assignSubName').text($b.data('name') || '');
        $('.js-assign-dev-cb').each(function () {
            var val = parseInt($(this).val(), 10);
            $(this).prop('checked', ids.indexOf(val) !== -1);
        });
        $('#assignVehiclesForm input[name="move_exclusive"]').prop('checked', false);
        $('#assignVehiclesModal').modal('show');
    });
})();
</script>
@stop
