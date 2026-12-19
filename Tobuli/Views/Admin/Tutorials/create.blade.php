@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon event-add"></i> {{ trans('global.add_new') }}
@stop

@section('body')
    {!! Form::open(['route' => 'admin.tutorials.store', 'method' => 'POST']) !!}
        @include('Admin.Tutorials.form')
    {!! Form::close() !!}
@stop
