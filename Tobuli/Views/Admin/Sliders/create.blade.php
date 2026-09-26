@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon event-add"></i> {{ trans('global.add_new') }}
@stop

@section('body')
    {!! Form::open(['route' => 'admin.sliders.store', 'method' => 'POST']) !!}
        @include('Admin.Sliders.form')
    {!! Form::close() !!}
@stop