<?php

namespace App\Models;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MenuImage
{
    public const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'jpe' => 'image/jpeg', 'jfif' => 'image/jpeg',
        'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif',
        'bmp' => 'image/bmp', 'ico' => 'image/vnd.microsoft.icon',
    ];

    private const THUMB_SIZE = 192;

    public static function mime(string $name): ?string
    {
        return self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
    }

    public static function response(string $path, string $name, bool $thumb = false): StreamedResponse
    {
        $disk = Storage::disk('local');
        $mime = self::mime($name);
        $localPath = $disk->path($path);
        $info = $mime ? @getimagesize($localPath) : false;
        abort_unless($info && $info['mime'] === $mime, 404);
        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        if ($thumb && ($thumbnail = self::thumbnail($localPath, $info))) {
            return response()->stream(static function () use ($thumbnail): void {
                imagepng($thumbnail);
            }, 200, $headers + ['Content-Type' => 'image/png', 'Content-Disposition' => 'inline']);
        }

        return $disk->response($path, $name, $headers + ['Content-Type' => $mime]);
    }

    /** @param array{0:int,1:int,mime:string} $info */
    public static function thumbnail(string $path, array $info): ?GdImage
    {
        [$width, $height] = $info;
        $longest = max($width, $height);
        $reader = match ($info['mime']) {
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
            'image/gif' => 'imagecreatefromgif',
            'image/avif' => 'imagecreatefromavif',
            'image/bmp' => 'imagecreatefrombmp',
            default => null,
        };
        if (! $reader || ! function_exists($reader) || $longest <= self::THUMB_SIZE || min($width, $height) < 1) {
            return null;
        }

        // Fall back to streaming the original when decoding it would exhaust the PHP worker.
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        $budget = $limit > 0 ? $limit - memory_get_usage(true) : PHP_INT_MAX;
        if ($width * $height * 8 + filesize($path) + 8388608 > min($budget, 268435456)) {
            return null;
        }
        if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = @exif_read_data($path, 'IFD0')['Orientation'] ?? 1;
            if ($orientation !== 1) {
                return null;
            }
        }

        $original = @$reader($path);
        if (! $original) {
            return null;
        }
        $w = max(1, (int) round($width * self::THUMB_SIZE / $longest));
        $h = max(1, (int) round($height * self::THUMB_SIZE / $longest));
        $thumbnail = imagecreatetruecolor($w, $h);
        imagealphablending($thumbnail, false);
        imagesavealpha($thumbnail, true);
        imagecopyresampled($thumbnail, $original, 0, 0, 0, 0, $w, $h, $width, $height);

        return $thumbnail;
    }
}
