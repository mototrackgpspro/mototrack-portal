@php
    $siteName = Appearance::getSetting('server_name') ?: config('app.name');
    $seoTitle = trim($__env->yieldContent('seo_title')) ?: $siteName;
    $seoTitle = $seoTitle === $siteName ? $siteName : $seoTitle . ' | ' . $siteName;
    $seoDescription = trim($__env->yieldContent('seo_description'));
    $seoCanonical = trim($__env->yieldContent('seo_canonical')) ?: url()->current();
    $seoImage = trim($__env->yieldContent('seo_image'));
    $seoType = trim($__env->yieldContent('seo_type')) ?: 'website';
    $seoRobots = trim($__env->yieldContent('seo_robots')) ?: 'index,follow,max-image-preview:large';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $seoTitle }}</title>
    @if ($seoDescription !== '')
        <meta name="description" content="{{ $seoDescription }}">
    @endif
    @if (trim($__env->yieldContent('seo_keywords')) !== '')
        <meta name="keywords" content="@yield('seo_keywords')">
    @endif
    <meta name="robots" content="{{ $seoRobots }}">
    <link rel="canonical" href="{{ $seoCanonical }}">
    @yield('seo_links')

    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:type" content="{{ $seoType }}">
    <meta property="og:title" content="{{ $seoTitle }}">
    @if ($seoDescription !== '')
        <meta property="og:description" content="{{ $seoDescription }}">
    @endif
    <meta property="og:url" content="{{ $seoCanonical }}">
    @if ($seoImage !== '')
        <meta property="og:image" content="{{ $seoImage }}">
    @endif
    @yield('seo_og_extra')

    <meta name="twitter:card" content="{{ $seoImage !== '' ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    @if ($seoDescription !== '')
        <meta name="twitter:description" content="{{ $seoDescription }}">
    @endif
    @if ($seoImage !== '')
        <meta name="twitter:image" content="{{ $seoImage }}">
    @endif

    <link rel="shortcut icon" href="{{ Appearance::getAssetFileUrl('favicon') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/3.3.5/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">

    <style>
        :root { --navy-dark:#0d2b52; --navy:#123a6b; --blue-accent:#2f7bd1; --border-grey:#e3e7ee; --text-dark:#23324a; --text-mute:#7c8aa0; }
        body { background:#f2f4f7; color:var(--text-dark); font-family:"Helvetica Neue", Arial, sans-serif; }
        .blog-nav { background:var(--navy-dark); padding:14px 0; }
        .blog-nav a { color:#fff; text-decoration:none; }
        .blog-nav .brand { font-size:20px; font-weight:700; }
        .blog-nav .links a { margin-left:20px; opacity:.85; }
        .blog-nav .links a:hover { opacity:1; }
        .blog-hero { background:var(--navy); color:#fff; padding:40px 0; margin-bottom:30px; }
        .blog-hero h1 { margin:0 0 8px; font-size:34px; }
        .blog-hero p { margin:0; opacity:.85; }
        .post-card { background:#fff; border:1px solid var(--border-grey); border-radius:6px; margin-bottom:24px; overflow:hidden; height:100%; }
        .post-card img { width:100%; height:180px; object-fit:cover; display:block; background:#dfe5ee; }
        .post-card .body { padding:16px; }
        .post-card h2 { font-size:19px; margin:0 0 8px; line-height:1.3; }
        .post-card h2 a { color:var(--navy-dark); }
        .post-meta { color:var(--text-mute); font-size:13px; margin-bottom:10px; }
        .article { background:#fff; border:1px solid var(--border-grey); border-radius:6px; padding:30px; margin-bottom:30px; }
        .article h1 { margin-top:0; font-size:32px; color:var(--navy-dark); }
        .article .content { font-size:17px; line-height:1.75; }
        .article .content img { max-width:100%; height:auto; }
        .article .hero-img { width:100%; max-height:420px; object-fit:cover; border-radius:4px; margin:10px 0 24px; }
        .breadcrumb { background:transparent; padding:0; margin-bottom:16px; }
        .blog-footer { padding:30px 0; color:var(--text-mute); text-align:center; font-size:13px; }
        @media (max-width:767px) { .article { padding:18px; } .article h1 { font-size:26px; } }
    </style>
    @yield('seo_jsonld')
    @include('front::Blog.tracking_head')
</head>
<body>
@include('front::Blog.tracking_body')
<header class="blog-nav">
    <div class="container">
        <div class="clearfix">
            <a class="brand pull-left" href="{{ url('/') }}">{{ $siteName }}</a>
            <div class="links pull-right">
                <a href="{{ route('blog.index') }}">Blog</a>
                <a href="{{ route('home') }}">Login</a>
            </div>
        </div>
    </div>
</header>

@yield('content')

<footer class="blog-footer">
    <div class="container">&copy; {{ date('Y') }} {{ $siteName }}</div>
</footer>
</body>
</html>
