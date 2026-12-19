@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon event-edit"></i> {{ trans('global.edit') }}
@stop

@section('body')
    {!! Form::open(['route' => ['admin.tutorials.update', $item->id], 'method' => 'PUT']) !!}
        @include('Admin.Tutorials.form')
    {!! Form::close() !!}
@stop
