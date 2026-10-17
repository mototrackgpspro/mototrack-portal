@extends('Admin.Layouts.default')

@section('styles')
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/plugins/bootstrap-wysihtml5/bootstrap-wysihtml5.css') }}"/>
@stop

@section('content')
    <div class="panel panel-default" id="table_blog_posts">

        <input type="hidden" name="sorting[sort_by]" value="{{ $items->sorting['sort_by'] }}" data-filter>
        <input type="hidden" name="sorting[sort]" value="{{ $items->sorting['sort'] }}" data-filter>

        <div class="panel-heading">
            <ul class="nav nav-tabs nav-icons pull-right">
                @if (auth()->user()->perm('blog', 'edit'))
                    <li role="presentation">
                        <a href="javascript:" type="button" data-modal="blog_posts_tracking" data-url="{{ route('admin.blog_posts.tracking') }}">
                            <i class="icon settings" title="Tracking tags"></i>
                        </a>
                    </li>
                    <li role="presentation">
                        <a href="javascript:" type="button" data-modal="blog_posts_create" data-url="{{ route('admin.blog_posts.create') }}">
                            <i class="icon add" title="{{ trans('admin.add_new') }}"></i>
                        </a>
                    </li>
                @endif
            </ul>

            <div class="panel-title">Blog</div>

            <div class="panel-form">
                <div class="form-group search">
                    {!! Form::text('search_phrase', null, ['class' => 'form-control', 'placeholder' => trans('admin.search_it'), 'data-filter' => 'true']) !!}
                </div>
            </div>
        </div>

        <div class="panel-body" data-table>
            @include('Admin.BlogPosts.table')
        </div>
    </div>
@stop

@section('javascript')
    <script src="{{ asset('assets/plugins/bootstrap-wysihtml5/wysihtml5-0.3.0.js') }}" type="text/javascript"></script>
    <script src="{{ asset('assets/plugins/bootstrap-wysihtml5/bootstrap-wysihtml5.js') }}" type="text/javascript"></script>

    <script>
        tables.set_config('table_blog_posts', {
            url: '{{ route("admin.blog_posts.table") }}',
            delete_url: '{{ route("admin.blog_posts.destroy") }}'
        });
        function blog_posts_edit_modal_callback() {
            tables.get('table_blog_posts');
        }
        function blog_posts_create_modal_callback() {
            tables.get('table_blog_posts');
        }
    </script>
@stop
