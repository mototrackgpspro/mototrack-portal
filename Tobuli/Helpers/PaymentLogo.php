<?php

namespace Tobuli\Helpers;

use Illuminate\Support\Facades\Cache;

/**
 * Logo for the public payment pages and the ownership certificate.
 *
 * Source: the logo uploaded in Appearance, else the company logo, else the default one. Uploaded logos often
 * carry a wide transparent margin (the artwork can fill only a third of the image), which leaves a small logo
 * floating in a big empty area. The margin is trimmed once, the result is shrunk to a sensible size and cached;
 * if the file cannot be trimmed (SVG, no GD, not enough memory) the original is used unchanged.
 */
class PaymentLogo
{
    // largest image decoded on a request (running out of memory is a fatal error that cannot be caught).
    // Bigger files, like the stock 8000 x 4500 logo, use a pre-trimmed copy next to them: <name>-trimmed.png
    const MAX_PIXELS = 4000000;

    // the trimmed logo is never wider than this: plenty for a page, small to embed
    const MAX_WIDTH = 900;

    public static function url(): ?string
    {
        $path = null;
        $url  = null;

        if (\Appearance::assetFileExists('logo-main')) {
            $path = \Appearance::getAssetFilePath('logo-main');
            $url  = \Appearance::getAssetFileUrl('logo-main');
        } elseif ($logo = settings('main_settings.logo')) {
            $url  = $logo;
            $path = self::localPath($logo);
        } elseif (is_file(public_path('images/logo.png'))) {
            $path = public_path('images/logo.png');
            $url  = asset('images/logo.png');
        }

        if (!$url) {
            return null;
        }

        return ($path ? self::trimFile($path) : null) ?: $url;
    }

    /** File inside public/ for a logo URL, or null when it is not a local file. */
    private static function localPath(string $logo): ?string
    {
        $path = parse_url($logo, PHP_URL_PATH);
        $root = realpath(public_path());
        $file = $path ? realpath(public_path(ltrim($path, '/'))) : false;

        if (!$file || !$root || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
            return null;
        }

        return $file;
    }

    /** data: URI of the logo file without its transparent / white margin, or null to use the original. */
    public static function trimFile(string $path): ?string
    {
        if (!is_file($path) || !function_exists('imagecreatefromstring')) {
            return null;
        }

        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true)) {
            return null;
        }

        return Cache::remember('payment-logo:v3:' . md5($path . '|' . filemtime($path)), 30 * 86400, function () use ($path) {
            try {
                return self::pretrimmed($path) ?: self::trim($path);
            } catch (\Throwable $e) {
                return null;
            }
        });
    }

    /** data: URI of the ready-made <name>-trimmed.png next to a logo file, if there is one. */
    private static function pretrimmed(string $path): ?string
    {
        $copy = preg_replace('/\.(png|jpe?g)$/i', '-trimmed.png', $path);

        if (!$copy || $copy === $path || !is_file($copy) || filesize($copy) > 1048576) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode(file_get_contents($copy));
    }

    private static function trim(string $path): ?string
    {
        $size = @getimagesize($path);

        if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        list($w, $h) = $size;

        // a decoded truecolor image takes ~4 bytes a pixel; the crop and copies need some more
        $needed   = (int) ($w * $h * 5.5) + 64 * 1048576;
        $previous = ini_get('memory_limit');
        $raised   = false;

        if (!self::hasMemory($previous, $needed)) {
            if (@ini_set('memory_limit', (string) $needed) === false) {
                return null;
            }

            $raised = true;
        }

        try {
            return self::cropAndEncode($path, $w, $h);
        } finally {
            if ($raised) {
                @ini_set('memory_limit', (string) $previous);
            }
        }
    }

    private static function cropAndEncode(string $path, int $w, int $h): ?string
    {
        $im = @imagecreatefromstring((string) file_get_contents($path));

        if (!$im) {
            return null;
        }

        // sample at most ~250k pixels
        $step = max(1, (int) floor(sqrt($w * $h / 250000)));
        $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;

        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $rgba = imagecolorat($im, $x, $y);
                $a = ($rgba >> 24) & 0x7F;           // 0 = opaque, 127 = transparent
                $r = ($rgba >> 16) & 255;
                $g = ($rgba >> 8) & 255;
                $b = $rgba & 255;

                if ($a < 100 && !($r > 245 && $g > 245 && $b > 245)) {
                    $minX = min($minX, $x); $maxX = max($maxX, $x);
                    $minY = min($minY, $y); $maxY = max($maxY, $y);
                }
            }
        }

        if ($maxX < 0) {
            imagedestroy($im);

            return null;
        }

        // a little breathing room around the artwork (and the sampling step)
        $pad  = max(2, $step, (int) round(max($maxX - $minX, $maxY - $minY) * 0.03));
        $minX = max(0, $minX - $pad);         $minY = max(0, $minY - $pad);
        $maxX = min($w - 1, $maxX + $pad);    $maxY = min($h - 1, $maxY + $pad);

        $cw = $maxX - $minX + 1;
        $ch = $maxY - $minY + 1;

        // nothing worth trimming
        if ($cw * $ch > 0.9 * $w * $h) {
            imagedestroy($im);

            return null;
        }

        $crop = imagecrop($im, ['x' => $minX, 'y' => $minY, 'width' => $cw, 'height' => $ch]);
        imagedestroy($im);

        if (!$crop) {
            return null;
        }

        if ($cw > self::MAX_WIDTH) {
            imagesavealpha($crop, true);
            $scaled = imagescale($crop, self::MAX_WIDTH, -1, IMG_BICUBIC);

            if ($scaled) {
                imagedestroy($crop);
                $crop = $scaled;
            }
        }

        imagealphablending($crop, false);
        imagesavealpha($crop, true);

        ob_start();
        imagepng($crop);
        $png = ob_get_clean();
        imagedestroy($crop);

        return $png ? 'data:image/png;base64,' . base64_encode($png) : null;
    }

    /** Does the current PHP memory_limit (as written in php.ini) leave $needed bytes? -1 means no limit. */
    private static function hasMemory($limit, int $needed): bool
    {
        $limit = trim((string) $limit);

        if ($limit === '-1') {
            return true;
        }

        $bytes = (int) $limit;

        switch (strtolower(substr($limit, -1))) {
            case 'g': $bytes *= 1024;
            case 'm': $bytes *= 1024;
            case 'k': $bytes *= 1024;
        }

        return $bytes >= $needed;
    }
}
