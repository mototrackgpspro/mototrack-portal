@extends('Admin.Layouts.default')

@section('styles')
    @include('staff::partials.styles')
@stop

@section('content')
    <div class="panel panel-default">
        <div class="panel-heading"><div class="panel-title">Event History</div></div>
        <div class="panel-body">
            @include('staff::history.filter', ['withAll' => true])

            <div class="table-responsive">
                <table class="table table-list">
                    <thead>
                    <tr><th>Time</th><th>Vehicle</th><th>Type</th><th>Details</th><th>Speed</th><th>Location</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td style="white-space:nowrap">{{ $r['time'] }}</td>
                            <td>{{ $r['device'] }}</td>
                            <td>{{ $r['type'] }}</td>
                            <td>{{ $r['message'] }}</td>
                            <td>{{ $r['speed'] }} km/h</td>
                            <td>
                                @if ($r['lat'] || $r['lng'])
                                    <a target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $r['lat'] }},{{ $r['lng'] }}">{{ $r['address'] ?: ($r['lat'] . ', ' . $r['lng']) }}</a>
                                @else - @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="no-data">{!! trans('admin.no_data') !!}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            {{ $events->links() }}
        </div>
    </div>
@stop
