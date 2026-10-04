<?php

namespace Tobuli\Helpers;

use Illuminate\Support\Facades\Cache;

/**
 * Logo for the public payment pages.
 *
 * Source: the logo uploaded in Appearance, else the company logo, else the default one. Uploaded logos often
 * carry a wide transparent margin (the artwork can fill only a third of the image), which leaves a small logo
 * floating in a big empty area. The margin is trimmed once and the result is cached; if the file cannot be
 * trimmed (SVG, very large, no GD) the original is used unchanged.
 */
class PaymentLogo
{
    // do not decode huge images on a public page
    const MAX_PIXELS = 4000000;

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

        return ($path ? self::trimmed($path) : null) ?: $url;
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

    /** data: URI of the logo without its transparent / white margin, or null to use the original. */
    private static function trimmed(string $path): ?string
    {
        if (!is_file($path) || !function_exists('imagecreatefromstring')) {
            return null;
        }

        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true)) {
            return null;
        }

        return Cache::remember('payment-logo:v1:' . md5($path . '|' . filemtime($path)), 30 * 86400, function () use ($path) {
            try {
                return self::trim($path);
            } catch (\Throwable $e) {
                return null;
            }
        });
    }

    private static function trim(string $path): ?string
    {
        $size = @getimagesize($path);

        if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }

        list($w, $h) = $size;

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
            return null;
        }

        // a little breathing room around the artwork
        $pad  = max(2, (int) round(max($maxX - $minX, $maxY - $minY) * 0.03));
        $minX = max(0, $minX - $pad);         $minY = max(0, $minY - $pad);
        $maxX = min($w - 1, $maxX + $pad);    $maxY = min($h - 1, $maxY + $pad);

        $cw = $maxX - $minX + 1;
        $ch = $maxY - $minY + 1;

        // nothing worth trimming
        if ($cw * $ch > 0.9 * $w * $h) {
            return null;
        }

        $crop = imagecrop($im, ['x' => $minX, 'y' => $minY, 'width' => $cw, 'height' => $ch]);

        if (!$crop) {
            return null;
        }

        imagesavealpha($crop, true);

        ob_start();
        imagepng($crop);
        $png = ob_get_clean();

        return $png ? 'data:image/png;base64,' . base64_encode($png) : null;
    }
}
