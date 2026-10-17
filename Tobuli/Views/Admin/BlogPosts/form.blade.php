@php /** @var \Tobuli\Entities\BlogPost $item */ @endphp
<div class="row">
    <div class="col-sm-8">
        <div class="form-group">
            {!! Form::label('title', 'Title*:') !!}
            {!! Form::text('title', $item->title, ['class' => 'form-control']) !!}
        </div>
    </div>
    <div class="col-sm-4">
        <div class="form-group">
            {!! Form::label('status', 'Status*:') !!}
            {!! Form::select('status', ['draft' => 'Draft', 'published' => 'Published'], $item->status, ['class' => 'form-control']) !!}
        </div>
    </div>

    <div class="col-sm-8">
        <div class="form-group">
            {!! Form::label('slug', 'Slug (URL, auto-generated if empty):') !!}
            {!! Form::text('slug', $item->slug, ['class' => 'form-control']) !!}
        </div>
    </div>
    <div class="col-sm-4">
        <div class="form-group">
            {!! Form::label('published_at', 'Publish date (future = scheduled):') !!}
            {!! Form::input('datetime-local', 'published_at', $item->published_at ? $item->published_at->format('Y-m-d\TH:i') : null, ['class' => 'form-control']) !!}
        </div>
    </div>

    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('excerpt', 'Excerpt (shown in the blog list):') !!}
            {!! Form::textarea('excerpt', $item->excerpt, ['class' => 'form-control', 'rows' => 3]) !!}
        </div>
    </div>

    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('content', 'Content*:') !!}
            {!! Form::textarea('content', $item->content, ['class' => 'form-control wysihtml5', 'style' => 'height:350px']) !!}
        </div>
    </div>

    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('image', 'Featured image (also used for social sharing):') !!}
            @if ($item->image_url)
                <div style="margin-bottom:8px">
                    <img src="{{ $item->image_url }}" alt="" style="max-height:90px">
                    <div class="checkbox">
                        {!! Form::checkbox('remove_image', 1, false, ['id' => 'remove_image']) !!}
                        {!! Form::label('remove_image', 'Remove image') !!}
                    </div>
                </div>
            @endif
            {!! Form::file('image', ['class' => 'form-control', 'accept' => 'image/*']) !!}
        </div>
    </div>

    <div class="col-sm-12"><h4>SEO</h4></div>

    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('meta_title', 'Meta title (max 70, defaults to title):') !!}
            {!! Form::text('meta_title', $item->meta_title, ['class' => 'form-control', 'maxlength' => 70]) !!}
        </div>
    </div>
    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('meta_description', 'Meta description (recommended 120-160 characters):') !!}
            {!! Form::textarea('meta_description', $item->meta_description, ['class' => 'form-control', 'rows' => 2, 'maxlength' => 320]) !!}
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group">
            {!! Form::label('meta_keywords', 'Meta keywords (comma separated):') !!}
            {!! Form::text('meta_keywords', $item->meta_keywords, ['class' => 'form-control']) !!}
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group">
            {!! Form::label('canonical_url', 'Canonical URL (empty = post URL):') !!}
            {!! Form::text('canonical_url', $item->canonical_url, ['class' => 'form-control', 'placeholder' => 'https://']) !!}
        </div>
    </div>
    <div class="col-sm-12">
        <div class="form-group">
            <div class="checkbox">
                {!! Form::hidden('noindex', 0) !!}
                {!! Form::checkbox('noindex', 1, $item->noindex, ['id' => 'noindex']) !!}
                {!! Form::label('noindex', 'Hide from search engines (noindex) and exclude from sitemap') !!}
            </div>
        </div>
    </div>
</div>

<script type="text/javascript">
    $('.wysihtml5').wysihtml5({"image": true});
</script>
