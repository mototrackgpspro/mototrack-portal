<?php
// MotoTrack: patch older dompdf Helpers.php for PHP 8.1+/8.5 compatibility
// (1) file_get_contents($uri, null, ...) -> false
// (2) record_warnings() must not throw Exception on E_DEPRECATED / E_USER_DEPRECATED
$candidates = [
    __DIR__ . '/../vendor/dompdf/dompdf/src/Helpers.php',
    getcwd() . '/vendor/dompdf/dompdf/src/Helpers.php',
];
$file = null;
foreach ($candidates as $c) {
    if (is_file($c)) { $file = $c; break; }
}
if (!$file) {
    exit(0);
}
$src = file_get_contents($file);
$orig = $src;
$src = str_replace(
    'file_get_contents($uri, null, $context',
    'file_get_contents($uri, false, $context',
    $src
);
$src = str_replace(
    'if (!($errno & (E_WARNING | E_NOTICE | E_USER_NOTICE | E_USER_WARNING)))',
    'if (!($errno & (E_WARNING | E_NOTICE | E_USER_NOTICE | E_USER_WARNING | E_DEPRECATED | E_USER_DEPRECATED)))',
    $src
);
if ($src !== $orig) {
    file_put_contents($file, $src);
    echo "Patched {$file} for PHP 8.5\n";
} else {
    echo "Already patched: {$file}\n";
}
