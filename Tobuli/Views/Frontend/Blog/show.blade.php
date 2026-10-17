@extends('front::Blog.layout')

@php
    $siteName = Appearance::getSetting('server_name') ?: config('app.name');
    $canonical = $post->canonical_url ?: $post->url;
@endphp

@section('seo_title', $post->seo_title)
@section('seo_description', $post->seo_description)
@section('seo_keywords', $post->meta_keywords)
@section('seo_canonical', $canonical)
@section('seo_image', $post->image_url)
@section('seo_type', 'article')
@section('seo_robots', $post->noindex ? 'noindex,follow' : 'index,follow,max-image-preview:large')

@section('seo_og_extra')
    @if ($post->published_at)
        <meta property="article:published_time" content="{{ $post->published_at->toIso8601String() }}">
    @endif
    <meta property="article:modified_time" content="{{ $post->updated_at->toIso8601String() }}">
@stop

@section('seo_jsonld')
    <script type="application/ld+json">
        {!! json_encode(array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
            'headline' => \Illuminate\Support\Str::limit($post->title, 110, ''),
            'description' => $post->seo_description,
            'image' => $post->image_url,
            'datePublished' => optional($post->published_at)->toIso8601String(),
            'dateModified' => $post->updated_at->toIso8601String(),
            'author' => ['@type' => 'Organization', 'name' => $siteName],
            'publisher' => ['@type' => 'Organization', 'name' => $siteName],
        ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
    </script>
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => route('blog.index')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $post->url],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
    </script>
@stop

@section('content')
    <main class="container" style="margin-top:30px">
        <div class="row">
            <div class="col-md-10 col-md-offset-1">
                <ol class="breadcrumb">
                    <li><a href="{{ url('/') }}">Home</a></li>
                    <li><a href="{{ route('blog.index') }}">Blog</a></li>
                    <li class="active">{{ $post->title }}</li>
                </ol>

                <article class="article">
                    <h1>{{ $post->title }}</h1>
                    <div class="post-meta">
                        <time datetime="{{ optional($post->published_at)->toIso8601String() }}">{{ optional($post->published_at)->format('F d, Y') }}</time>
                        &middot; {{ $post->reading_minutes }} min read
                    </div>

                    @if ($post->image_url)
                        <img class="hero-img" src="{{ $post->image_url }}" alt="{{ $post->title }}">
                    @endif

                    <div class="content">{!! $post->content !!}</div>
                </article>

                @if ($related->count())
                    <h3>More from the blog</h3>
                    <div class="row">
                        @foreach ($related as $item)
                            <div class="col-sm-4">
                                <article class="post-card">
                                    @if ($item->image_url)
                                        <a href="{{ $item->url }}"><img src="{{ $item->image_url }}" alt="{{ $item->title }}" loading="lazy"></a>
                                    @endif
                                    <div class="body">
                                        <h2><a href="{{ $item->url }}">{{ $item->title }}</a></h2>
                                    </div>
                                </article>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </main>
@stop
