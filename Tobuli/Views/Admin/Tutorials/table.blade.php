<div class="table-error"></div>
<div class="table-responsive">
    <table class="table table-list" data-toggle="multiCheckbox">
        <thead>
        <tr>
            {!! tableHeaderCheckall(['delete_url' => trans('admin.delete_selected')]) !!}
            {!! tableHeaderSort($items->sorting, 'title') !!}
            {!! tableHeaderSort($items->sorting, 'youtube_url') !!}
            {!! tableHeaderSort($items->sorting, 'order') !!}
            {!! tableHeaderSort($items->sorting, 'active') !!}
            {!! tableHeader('admin.actions', 'style="text-align: right;"') !!}
        </tr>
        </thead>
        <tbody>
        @forelse ($items->getCollection() as $item)
            <tr>
                <td>
                    <div class="checkbox">
                        <input type="checkbox" value="{!! $item->id !!}">
                        <label></label>
                    </div>
                </td>
                <td>{{ $item->title ?? null }}</td>
                <td><a href="{{ $item->youtube_url }}" target="_blank" rel="noopener">{{ $item->youtube_url }}</a></td>
                <td>{{ $item->order ?? null }}</td>
                <td>
                    <i class="icon {{ $item->active ? 'tick' : 'cross' }}"></i>
                </td>
                <td class="actions">
                    <div class="btn-group dropdown droparrow" data-position="fixed">
                        <i class="btn icon edit" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true"></i>
                        <ul class="dropdown-menu">
                            <li><a href="javascript:" data-modal="tutorials_edit" data-url="{{ route('admin.tutorials.edit', $item->id) }}">
                                {{ trans('global.edit') }}
                            </a></li>
                        </ul>
                    </div>
                </td>
            </tr>
        @empty
            <tr class="">
                <td class="no-data" colspan="6">
                    {!! trans('admin.no_data') !!}
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

@include("Admin.Layouts.partials.pagination")
