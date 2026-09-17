@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon event-edit"></i> {{ trans('global.edit') }}
@stop

@section('body')
    {!! Form::open(['route' => ['admin.regions.update', $item->id], 'method' => 'PUT']) !!}
    {!! Form::hidden('id', $item->id) !!}

    <div class="row">
        <div class="col-sm-12">
            <div class="form-group">
                {!! Form::label("title", trans("validation.attributes.title") . ':') !!}
                {!! Form::text("title", $item->title, ['class' => 'form-control']) !!}
            </div>
        </div>
    </div>

    {!! Form::close() !!}
@stop
