{{-- expects $devices, $from, $to; optional $withAll, $types, $type --}}
<form method="GET" class="staff-filter" style="margin-bottom:12px">
    <div class="form-group" style="min-width:260px">
        <label>Vehicle</label>
        <select name="device_id" class="form-control" {{ empty($withAll) ? 'required' : '' }}>
            <option value="">{{ empty($withAll) ? '-- Select vehicle --' : 'All vehicles' }}</option>
            @foreach ($devices as $id => $label)
                <option value="{{ $id }}" {{ (string) request('device_id') === (string) $id ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    @isset($types)
        <div class="form-group" style="min-width:200px">
            <label>Event type</label>
            <select name="type" class="form-control">
                <option value="">All types</option>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}" {{ $type === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endisset
    <div class="form-group"><label>From</label><input type="datetime-local" name="from" value="{{ $from }}" class="form-control"></div>
    <div class="form-group"><label>To</label><input type="datetime-local" name="to" value="{{ $to }}" class="form-control"></div>
    <button class="btn btn-primary" type="submit">Show</button>
</form>
