@extends('Frontend.Layouts.modal')

@section('title', 'Blog tracking tags')

@section('body')
    {!! Form::open(['route' => 'admin.blog_posts.tracking_save', 'method' => 'PUT']) !!}
    <p class="text-muted">Tags are added to the public blog pages only (/blog and /blog/...). Leave a field empty to disable it.</p>

    <div class="form-group">
        {!! Form::label('gtm_id', 'Google Tag Manager ID:') !!}
        {!! Form::text('gtm_id', $settings['gtm_id'] ?? null, ['class' => 'form-control', 'placeholder' => 'GTM-XXXXXXX']) !!}
    </div>
    <div class="form-group">
        {!! Form::label('ga_id', 'Google Analytics (GA4) Measurement ID:') !!}
        {!! Form::text('ga_id', $settings['ga_id'] ?? null, ['class' => 'form-control', 'placeholder' => 'G-XXXXXXXXXX']) !!}
    </div>
    <div class="form-group">
        {!! Form::label('fb_pixel_id', 'Facebook Pixel ID:') !!}
        {!! Form::text('fb_pixel_id', $settings['fb_pixel_id'] ?? null, ['class' => 'form-control', 'placeholder' => '1234567890123456']) !!}
    </div>
    <div class="form-group">
        {!! Form::label('tiktok_pixel_id', 'TikTok Pixel ID:') !!}
        {!! Form::text('tiktok_pixel_id', $settings['tiktok_pixel_id'] ?? null, ['class' => 'form-control', 'placeholder' => 'CXXXXXXXXXXXXXXXXXXX']) !!}
    </div>
    {!! Form::close() !!}
@stop
