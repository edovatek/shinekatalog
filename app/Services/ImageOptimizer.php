<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ImageOptimizer
{
    public function store(UploadedFile $upload, string $disk, string $directory, string $kind, array $presentation = []): array
    {
        [$sourceWidth, $sourceHeight, $type] = getimagesize($upload->getRealPath()) ?: [0, 0, 0];
        if ($sourceWidth < 1 || $sourceHeight < 1) {
            throw new RuntimeException('The uploaded file is not a readable image.');
        }
        if ($sourceWidth > 6000 || $sourceHeight > 6000 || ($sourceWidth * $sourceHeight) > 36_000_000) {
            throw new RuntimeException('Images may be up to 6000 × 6000 pixels.');
        }
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Image conversion requires the PHP GD extension.');
        }

        $source = match ($type) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($upload->getRealPath()),
            IMAGETYPE_PNG => imagecreatefrompng($upload->getRealPath()),
            IMAGETYPE_WEBP => imagecreatefromwebp($upload->getRealPath()),
            default => false,
        };
        if (! $source) {
            throw new RuntimeException('Only JPG, PNG, and WebP uploads can be converted.');
        }

        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = @exif_read_data($upload->getRealPath())['Orientation'] ?? 1;
            $source = match ($orientation) {
                3 => imagerotate($source, 180, 0),
                6 => imagerotate($source, -90, 0),
                8 => imagerotate($source, 90, 0),
                default => $source,
            };
            $sourceWidth = imagesx($source);
            $sourceHeight = imagesy($source);
        }

        [$targetWidth, $targetHeight, $mode] = match ($kind) {
            'hero' => [1800, 1000, 'cover'],
            'logo' => [800, 800, 'contain'],
            default => [1200, 1200, 'contain'],
        };
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        $background = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $background);

        if ($kind === 'product') $mode = ($presentation['fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
        $scale = ($mode === 'cover'
            ? max($targetWidth / $sourceWidth, $targetHeight / $sourceHeight)
            : min($targetWidth / $sourceWidth, $targetHeight / $sourceHeight)) * ($kind==='product' ? (float)($presentation['zoom']??1) : 1);
        $drawWidth = max(1, (int) round($sourceWidth * $scale));
        $drawHeight = max(1, (int) round($sourceHeight * $scale));
        $offsetX = (int) round(($targetWidth - $drawWidth) * (float)($presentation['focal_x']??50) / 100);
        $offsetY = (int) round(($targetHeight - $drawHeight) * (float)($presentation['focal_y']??50) / 100);
        imagecopyresampled($canvas, $source, $offsetX, $offsetY, 0, 0, $drawWidth, $drawHeight, $sourceWidth, $sourceHeight);

        $format = function_exists('imageavif') ? 'avif' : 'webp';
        $temporary = tempnam(sys_get_temp_dir(), 'shinekatalog-'.$format.'-');
        $encoded = $temporary && ($format === 'avif' ? imageavif($canvas, $temporary, 82) : imagewebp($canvas, $temporary, 82));
        if (! $encoded) {
            imagedestroy($source);
            imagedestroy($canvas);
            throw new RuntimeException('The image could not be converted to a web-optimized format.');
        }

        $path = trim($directory, '/').'/'.Str::uuid().'.'.$format;
        try {
            $stream = fopen($temporary, 'rb');
            if (! $stream || ! Storage::disk($disk)->put($path, $stream, ['ContentType' => 'image/'.$format, 'CacheControl' => 'public, max-age=31536000, immutable'])) {
                throw new RuntimeException('The optimized image could not be stored.');
            }
            if (is_resource($stream)) fclose($stream);
        } finally {
            imagedestroy($source);
            imagedestroy($canvas);
            @unlink($temporary);
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'url' => Storage::disk($disk)->url($path),
            'format' => $format,
            'width' => $targetWidth,
            'height' => $targetHeight,
            'size_bytes' => Storage::disk($disk)->size($path),
        ];
    }

    public function deleteManagedReference(?string $reference, ?string $disk = null): void
    {
        if (! $reference) return;
        $disk ??= config('shinekatalog.media_disk', 'public');
        $path = $reference;
        if (filter_var($reference, FILTER_VALIDATE_URL)) {
            $base = rtrim(Storage::disk($disk)->url(''), '/').'/';
            if (! str_starts_with($reference, $base)) return;
            $path = ltrim(substr($reference, strlen($base)), '/');
        }
        if (str_starts_with($path, 'storage/')) $path = substr($path, 8);
        if (str_starts_with($path, 'stores/')) Storage::disk($disk)->delete($path);
    }
}
