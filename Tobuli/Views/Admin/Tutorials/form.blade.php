{!! Form::hidden('id', $item->id ?? null) !!}

<div class="row">
    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('title', trans('validation.attributes.title') . ':') !!}
            {!! Form::text('title', $item->title ?? null, ['class' => 'form-control']) !!}
        </div>
    </div>
</div>

<div class="row">
    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('youtube_url', 'YouTube link:') !!}
            {!! Form::text('youtube_url', $item->youtube_url ?? null, ['class' => 'form-control', 'placeholder' => 'https://youtu.be/xxxxxxxxxxx']) !!}
        </div>
    </div>
</div>

<div class="row">
    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('description', 'Short text (optional):') !!}
            {!! Form::textarea('description', $item->description ?? null, ['class' => 'form-control', 'rows' => 3]) !!}
        </div>
    </div>
</div>

<div class="row">
    <div class="col-sm-12">
        <div class="form-group">
            {!! Form::label('order', trans('validation.attributes.order') . ':') !!}
            {!! Form::text('order', $item->order ?? null, ['class' => 'form-control']) !!}
        </div>
    </div>
</div>

<div class="form-group">
    <div class="checkbox">
        {!! Form::checkbox('active', 1, $item->active ?? 1) !!}
        {!! Form::label('active', trans('validation.attributes.active')) !!}
    </div>
</div>
