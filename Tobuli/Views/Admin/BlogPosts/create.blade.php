@extends('Frontend.Layouts.modal')

@section('title', 'Add blog post')

@section('body')
    {!! Form::open(['route' => 'admin.blog_posts.store', 'method' => 'POST', 'files' => true]) !!}
    @include('Admin.BlogPosts.form')
    {!! Form::close() !!}
@stop
