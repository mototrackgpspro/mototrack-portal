@extends('Frontend.Layouts.modal')

@section('title', 'Edit blog post')

@section('body')
    {!! Form::open(['route' => ['admin.blog_posts.update', $item->id], 'method' => 'PUT', 'files' => true]) !!}
    @include('Admin.BlogPosts.form')
    {!! Form::close() !!}
@stop
