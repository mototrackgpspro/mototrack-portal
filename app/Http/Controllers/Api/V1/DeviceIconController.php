<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * A device picture coloured with a status colour, as a PNG, for the mobile app's map markers.
 *
 * The web map colours a picture in the browser (window.mtTintIcon in Frontend/Layouts/loged.blade.php): a layer of the
 * status colour, masked by the picture, with `mix-blend-mode: color`. Phones cannot do that inside a map marker, so this
 * endpoint does the same blend here with the W3C "color" blend formula, so the app shows exactly what the web shows.
 *
 * GET /api/device-icon?path=images/device_icons/rotating/2.png&color=%2316a34a
 *   path:  the picture's path inside public/images (the path part of the vehicle's icon_url)
 *   color: #rgb, #rrggbb or a CSS colour name (green, red, yellow, ...)
 * Public (no login), like the pictures themselves. Results are cached on disk and by the phone.
 */
class DeviceIconController extends Controller
{
    const CACHE_DIR = 'device-icon-tint';

    /** CSS colour names a device status colour can have in the portal settings. */
    const NAMED_COLORS = [
        'black' => [0, 0, 0], 'white' => [255, 255, 255], 'gray' => [128, 128, 128], 'grey' => [128, 128, 128],
        'red' => [255, 0, 0], 'green' => [0, 128, 0], 'blue' => [0, 0, 255], 'yellow' => [255, 255, 0],
        'orange' => [255, 165, 0], 'purple' => [128, 0, 128], 'pink' => [255, 192, 203], 'brown' => [165, 42, 42],
        'lime' => [0, 255, 0], 'cyan' => [0, 255, 255], 'aqua' => [0, 255, 255], 'magenta' => [255, 0, 255],
        'fuchsia' => [255, 0, 255], 'navy' => [0, 0, 128], 'teal' => [0, 128, 128], 'olive' => [128, 128, 0],
        'maroon' => [128, 0, 0], 'silver' => [192, 192, 192], 'gold' => [255, 215, 0],
    ];

    public function show(Request $request)
    {
        $file = $this->iconFile((string) $request->query('path', ''));
        $color = $this->parseColor((string) $request->query('color', ''));

        if (!$file || !$color) {
            return response()->json(['status' => 0, 'message' => 'Icon not found'], 404);
        }

        $cacheFile = storage_path('app/' . self::CACHE_DIR . '/'
            . md5($file . '|' . implode(',', $color) . '|' . filemtime($file) . '|v2') . '.png');

        if (!is_file($cacheFile)) {
            $image = $this->tint($file, $color);

            if (!$image) {
                return response()->json(['status' => 0, 'message' => 'Icon not found'], 404);
            }

            if (!is_dir(dirname($cacheFile))) {
                @mkdir(dirname($cacheFile), 0775, true);
            }

            // write to a temporary name first, so a half-written file is never served
            $temporary = $cacheFile . '.' . uniqid() . '.tmp';
            imagepng($image, $temporary);
            imagedestroy($image);
            @rename($temporary, $cacheFile);

            if (!is_file($cacheFile)) {
                return response()->json(['status' => 0, 'message' => 'Icon not found'], 404);
            }
        }

        return response()->file($cacheFile, [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    /** The picture file, only when it is inside public/images (never any other file of the server). */
    protected function iconFile(string $path)
    {
        $path = ltrim(parse_url($path, PHP_URL_PATH) ?: '', '/');

        if ($path === '') {
            return null;
        }

        $root = realpath(public_path('images'));
        $file = realpath(public_path($path));

        if (!$root || !$file || !is_file($file) || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        return in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) ? $file : null;
    }

    /** @return int[]|null [r, g, b] 0..255 */
    protected function parseColor(string $color)
    {
        $color = strtolower(trim($color));

        if (isset(self::NAMED_COLORS[$color])) {
            return self::NAMED_COLORS[$color];
        }

        if (preg_match('/^#([0-9a-f]{3})$/', $color, $match)) {
            return array_map(function ($digit) {
                return hexdec($digit . $digit);
            }, str_split($match[1]));
        }

        if (preg_match('/^#([0-9a-f]{6})$/', $color, $match)) {
            return array_map('hexdec', str_split($match[1], 2));
        }

        return null;
    }

    /**
     * The picture with a layer of $color on top, blended with `mix-blend-mode: color` and masked by the picture itself,
     * inside an isolated group: the same steps the browser takes for the web map icon.
     * @return resource|\GdImage|null
     */
    protected function tint(string $file, array $color)
    {
        $source = @imagecreatefromstring(file_get_contents($file));

        if (!$source) {
            return null;
        }

        imagepalettetotruecolor($source);

        $width = imagesx($source);
        $height = imagesy($source);

        $output = imagecreatetruecolor($width, $height);
        imagealphablending($output, false);
        imagesavealpha($output, true);

        $layer = [$color[0] / 255, $color[1] / 255, $color[2] / 255];

        // White, black and greys have no hue: the "color" blend would turn every one of them into the same grey picture.
        // They are mixed into the picture instead (white = pale picture, black = dark picture), so offline (white) and
        // power cut (black) still look different.
        $isGrey = $color[0] === $color[1] && $color[1] === $color[2];
        $greyMix = $layer[0] > 0.5 ? 0.55 : 0.7;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixel = imagecolorsforindex($source, imagecolorat($source, $x, $y));
                $alpha = 1 - $pixel['alpha'] / 127; // the picture's own opacity, also the layer's mask

                if ($alpha <= 0) {
                    imagesetpixel($output, $x, $y, imagecolorallocatealpha($output, 0, 0, 0, 127));
                    continue;
                }

                $backdrop = [$pixel['red'] / 255, $pixel['green'] / 255, $pixel['blue'] / 255];

                if ($isGrey) {
                    $rgb = [];
                    for ($i = 0; $i < 3; $i++) {
                        $rgb[] = (int) round(($backdrop[$i] + ($layer[$i] - $backdrop[$i]) * $greyMix) * 255);
                    }
                    imagesetpixel($output, $x, $y, imagecolorallocatealpha($output, $rgb[0], $rgb[1], $rgb[2], $pixel['alpha']));
                    continue;
                }
                $blended = $this->setLum($layer, $this->lum($backdrop));

                // W3C compositing: the layer (opacity = mask) blended over the picture, then source-over
                $resultAlpha = $alpha + $alpha * (1 - $alpha);
                $rgb = [];

                for ($i = 0; $i < 3; $i++) {
                    $layerColor = (1 - $alpha) * $layer[$i] + $alpha * $blended[$i];
                    $premultiplied = $alpha * $layerColor + (1 - $alpha) * $alpha * $backdrop[$i];
                    $rgb[] = (int) round(max(0, min(1, $premultiplied / $resultAlpha)) * 255);
                }

                $gdAlpha = (int) round((1 - min(1, $resultAlpha)) * 127);
                imagesetpixel($output, $x, $y, imagecolorallocatealpha($output, $rgb[0], $rgb[1], $rgb[2], $gdAlpha));
            }
        }

        imagedestroy($source);

        return $output;
    }

    protected function lum(array $c)
    {
        return 0.3 * $c[0] + 0.59 * $c[1] + 0.11 * $c[2];
    }

    protected function setLum(array $c, $lum)
    {
        $d = $lum - $this->lum($c);

        return $this->clipColor([$c[0] + $d, $c[1] + $d, $c[2] + $d]);
    }

    protected function clipColor(array $c)
    {
        $l = $this->lum($c);
        $n = min($c);
        $x = max($c);

        if ($n < 0) {
            foreach ($c as $i => $value) {
                $c[$i] = $l + (($value - $l) * $l) / ($l - $n);
            }
        }

        if ($x > 1) {
            foreach ($c as $i => $value) {
                $c[$i] = $l + (($value - $l) * (1 - $l)) / ($x - $l);
            }
        }

        return $c;
    }
}
