<table class="table dash-list">
    <tbody>
    <tr>
        <td class="text-left">{{ trans('front.count') }}</td>
        <td class="text-right"><b class="dash-badge">{{ $task_count }}</b></td>
    </tr>
    @foreach($statuses as $key => $status)
        <tr>
            <td class="text-left">{{ trans($status) }}</td>
            <td class="text-right"><b class="dash-badge is-muted">{{ $status_counts[$key] }}</b></td>
        </tr>
    @endforeach
    @if(count($latests) > 0)
        <tr class="dash-list-head">
            <td class="text-left"><b>{{ trans('front.latest') }}</b></td>
            <td class="text-right"><b>{{ trans('validation.attributes.status') }}</b></td>
        </tr>
        @foreach($latests as $task)
            <tr>
                <td class="text-left">{{ $task->title }}</td>
                <td class="text-right"><span class="dash-status">{{ $task->status_name }}</span></td>
            </tr>
        @endforeach
    @endif
    </tbody>
</table>