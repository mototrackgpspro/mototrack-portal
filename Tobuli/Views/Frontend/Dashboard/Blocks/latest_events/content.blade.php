<table class="table dash-list">
    <tbody>
    @foreach($events as $key => $event)
        <tr>
            <td class="text-left">{{ $event['title'] }}</td>
            <td class="text-right"><b class="dash-badge">{{ $event['count'] ?? 0 }} <small>{{ trans('front.times') }}</small></b></td>
        </tr>
    @endforeach
    </tbody>
</table>