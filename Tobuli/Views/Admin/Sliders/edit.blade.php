@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon event-edit"></i> {{ trans('global.edit') }}
@stop

@section('body')
    {!! Form::open(['route' => ['admin.sliders.update', $item->id], 'method' => 'PUT']) !!}
        @include('Admin.Sliders.form')
    {!! Form::close() !!}
@stop