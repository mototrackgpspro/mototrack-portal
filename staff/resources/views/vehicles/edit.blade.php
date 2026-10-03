@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
@stop

@section('content')
    <p><a href="{{ route('staff.vehicles.index') }}">&larr; Back to vehicles</a></p>

    <div class="panel panel-default">
        <div class="panel-heading">
            <div class="panel-title">Edit vehicle: {{ $device->name }}</div>
        </div>
        <div class="panel-body">
            @if ($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <p class="staff-muted">You can change only the vehicle icon and the plate number.</p>

            <form method="POST" action="{{ route('staff.vehicles.update', $device->id) }}">
                @csrf
                @method('PUT')

                <div class="form-group" style="max-width:360px">
                    <label for="plate_number">Plate number</label>
                    <input type="text" id="plate_number" name="plate_number" maxlength="50" class="form-control"
                           value="{{ old('plate_number', $device->plate_number) }}">
                </div>

                <div class="form-group">
                    <label>Icon</label>
                    <div class="staff-icons">
                        @foreach ($icons as $icon)
                            <label title="#{{ $icon->id }}">
                                <input type="radio" name="icon_id" value="{{ $icon->id }}" {{ (int) old('icon_id', $device->icon_id) === (int) $icon->id ? 'checked' : '' }}>
                                <img src="{{ asset($icon->path) }}" alt="">
                            </label>
                        @endforeach
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Save</button>
                <a href="{{ route('staff.vehicles.index') }}" class="btn btn-default">Cancel</a>
            </form>
        </div>
    </div>
@stop
