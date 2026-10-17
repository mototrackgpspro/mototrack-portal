<div class="table_error"></div>

<div class="table-responsive">
    <table class="table table-list" data-toggle="multiCheckbox">
        <thead>
        <tr>
            {!! tableHeaderCheckall(['delete_url' => trans('admin.delete_selected')]) !!}
            {!! tableHeaderSort($items->sorting, 'title') !!}
            {!! tableHeaderSort($items->sorting, 'slug') !!}
            {!! tableHeaderSort($items->sorting, 'status') !!}
            {!! tableHeaderSort($items->sorting, 'published_at') !!}
            {!! tableHeader('admin.actions', 'style="text-align: right;"') !!}
        </tr>
        </thead>
        <tbody>
        @php /** @var \Tobuli\Entities\BlogPost $item */ @endphp
        @forelse ($items->getCollection() as $item)
            <tr>
                <td>
                    <div class="checkbox">
                        <input type="checkbox" value="{!! $item->id !!}">
                        <label></label>
                    </div>
                </td>
                <td>{{ $item->title }}</td>
                <td>{{ $item->slug }}</td>
                <td>
                    @if ($item->is_live)
                        <span class="label label-success">Published</span>
                    @elseif ($item->status === 'published')
                        <span class="label label-info">Scheduled</span>
                    @else
                        <span class="label label-default">Draft</span>
                    @endif
                </td>
                <td>{{ $item->published_at ? $item->published_at->format('Y-m-d H:i') : '-' }}</td>
                <td class="actions">
                    <div class="btn-group dropdown droparrow" data-position="fixed">
                        <i class="btn icon edit" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true"></i>
                        <ul class="dropdown-menu">
                            @if ($item->is_live)
                                <li>
                                    <a href="{{ route('blog.show', $item->slug) }}" target="_blank">{{ trans('front.preview') }}</a>
                                </li>
                            @endif
                            @if (auth()->user()->perm('blog', 'edit'))
                                <li>
                                    <a href="javascript:" data-modal="blog_posts_edit" data-url="{{ route('admin.blog_posts.edit', $item->id) }}">
                                        {{ trans('global.edit') }}
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td class="no-data" colspan="6">
                    {!! trans('admin.no_data') !!}
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

@include("Admin.Layouts.partials.pagination")
