{{-- Certificate paper (A4): clean ivory sheet with a thin gold and navy frame, nothing else.
     Prints a data: URI for CSS `background-image: url(...)`, shared by certificate.blade.php and
     online-certificate.blade.php. Self-contained, so it also works in the PDF engine with local file access off. --}}
@php
    $navy  = '#0d2a4a';
    $gold  = '#b8862e';

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="794" height="1123" viewBox="0 0 794 1123" preserveAspectRatio="none">'
        . '<rect width="794" height="1123" fill="#fffdf8"/>'
        . '<rect x="26" y="26" width="742" height="1071" fill="none" stroke="' . $gold . '" stroke-width="1.6"/>'
        . '<rect x="33" y="33" width="728" height="1057" fill="none" stroke="' . $navy . '" stroke-width=".7"/>'
        . '</svg>';
@endphp
{!! 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg) !!}
