@extends('front::Blog.layout')

@php
    $siteName = Appearance::getSetting('server_name') ?: config('app.name');
    $pageTitle = $posts->currentPage() > 1 ? 'Blog - Page ' . $posts->currentPage() : 'Blog';
    $desc = 'News, guides and tips on GPS vehicle tracking and fleet management from ' . $siteName . '.';
@endphp

@section('seo_title', $pageTitle)
@section('seo_description', $desc)
@section('seo_canonical', $posts->currentPage() > 1 ? $posts->url($posts->currentPage()) : route('blog.index'))
@section('seo_robots', $posts->currentPage() > 1 ? 'noindex,follow' : 'index,follow,max-image-preview:large')

@section('seo_links')
    @if ($posts->previousPageUrl())
        <link rel="prev" href="{{ $posts->previousPageUrl() }}">
    @endif
    @if ($posts->nextPageUrl())
        <link rel="next" href="{{ $posts->nextPageUrl() }}">
    @endif
@stop

@section('seo_jsonld')
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Blog',
            'name' => $siteName . ' Blog',
            'description' => $desc,
            'url' => route('blog.index'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
    </script>
@stop

@section('content')
    <section class="blog-hero">
        <div class="container">
            <h1>Blog</h1>
            <p>{{ $desc }}</p>
        </div>
    </section>

    <main class="container">
        <div class="row">
            @forelse ($posts as $post)
                <div class="col-sm-6 col-md-4">
                    <article class="post-card">
                        @if ($post->image_url)
                            <a href="{{ $post->url }}"><img src="{{ $post->image_url }}" alt="{{ $post->title }}" loading="lazy"></a>
                        @endif
                        <div class="body">
                            <div class="post-meta">
                                <time datetime="{{ optional($post->published_at)->toIso8601String() }}">{{ optional($post->published_at)->format('M d, Y') }}</time>
                                &middot; {{ $post->reading_minutes }} min read
                            </div>
                            <h2><a href="{{ $post->url }}">{{ $post->title }}</a></h2>
                            <p>{{ \Illuminate\Support\Str::limit($post->excerpt ?: strip_tags($post->content), 140) }}</p>
                            <a href="{{ $post->url }}">Read more &rarr;</a>
                        </div>
                    </article>
                </div>
            @empty
                <div class="col-xs-12"><p class="text-center text-muted">No posts yet. Please check back soon.</p></div>
            @endforelse
        </div>

        <div class="text-center">{{ $posts->links() }}</div>
    </main>
@stop
