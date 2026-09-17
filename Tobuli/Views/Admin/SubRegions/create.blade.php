@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon event-add"></i> {{ trans('global.add_new') }}
@stop

@section('body')
    {!! Form::open(['route' => 'admin.sub_regions.store', 'method' => 'POST']) !!}
    {!! Form::hidden('id') !!}

    <div class="row">
        <div class="col-sm-12">
            <div class="form-group">
                {!! Form::label("title", trans("validation.attributes.title") . ':') !!}
                {!! Form::text("title", null, ['class' => 'form-control']) !!}
            </div>
        </div>
        <div class="col-sm-12">
            <div class="form-group">
                {!! Form::label("region_id", trans("admin.region") . ':') !!}
                {!! Form::select("region_id", $regions ?? [], null, ['class' => 'form-control']) !!}
            </div>
        </div>
    </div>

    {!! Form::close() !!}
@stop
