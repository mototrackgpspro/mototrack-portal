<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        body { margin: 0; padding: 20px 18px 40px; font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
               font-size: 16px; line-height: 1.6; color: #1f2937; background: #ffffff; }
        h1, h2, h3 { color: #111827; line-height: 1.25; }
        h1 { font-size: 24px; margin: 0 0 16px; }
        h2 { font-size: 20px; margin-top: 24px; }
        a { color: #ff4f01; }
        img { max-width: 100%; height: auto; }
        table { max-width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #e5e7eb; padding: 6px 8px; }
        @media (prefers-color-scheme: dark) {
            body { color: #e5e7eb; background: #0e131a; }
            h1, h2, h3 { color: #f9fafb; }
            td, th { border-color: #374151; }
        }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    {{-- Admin > Pages text (HTML), else resources/views/legal/{slug}.blade.php --}}
    @if (trim($content) !== '')
        {!! $content !!}
    @else
        <p>This page has not been written yet.</p>
    @endif
</body>
</html>
