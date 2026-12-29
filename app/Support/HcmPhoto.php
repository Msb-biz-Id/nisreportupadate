<?php

namespace App\Support;

/** Pasfoto karyawan: selalu JPEG 3x4 supaya tampil sama di profil, daftar, dan PDF. */
class HcmPhoto
{
    public const RATIO = 3 / 4;

    private const MAX_WIDTH = 600;

    /** Kembalikan JPEG 3x4, atau null bila gambar tidak bisa diproses. */
    public static function toPortrait(string $path): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        [$width, $height] = @getimagesize($path) ?: [0, 0];
        if (! $width || ! $height || $width * $height > 24_000_000) {
            return null;
        }

        $source = @imagecreatefromstring((string) @file_get_contents($path));
        if (! $source) {
            return null;
        }

        // Foto dari halaman "Atur Foto" sudah 3x4; yang lain dipotong di tengah, agak ke atas supaya wajah aman
        $cropWidth = min($width, (int) round($height * self::RATIO));
        $cropHeight = min($height, (int) round($width / self::RATIO));
        $x = intdiv($width - $cropWidth, 2);
        $y = (int) round(($height - $cropHeight) * 0.2);

        $targetWidth = max(1, min(self::MAX_WIDTH, $cropWidth));
        $targetHeight = max(1, (int) round($targetWidth / self::RATIO));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, $x, $y, $targetWidth, $targetHeight, $cropWidth, $cropHeight);

        ob_start();
        imagejpeg($canvas, null, 88);

        return ob_get_clean() ?: null;
    }
}
