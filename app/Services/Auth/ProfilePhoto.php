<?php

namespace App\Services\Auth;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * Siapkan foto profil sebelum dikirim ke Gudang: dipotong persegi di tengah, sisi 600 px, JPEG
 * (Gudang hanya menerima jpeg/png/gif maks 2 MB). Re-encode sekaligus membuang EXIF (lokasi GPS)
 * dan memutar foto sesuai orientasi kamera. Sama dengan hasil crop di web Teknisi.
 */
class ProfilePhoto
{
    public const SIDE = 600;

    public const MAX_KB = 2000; // sedikit di bawah batas 2048 KB Gudang

    /** @throws InvalidArgumentException pesan yang bisa ditampilkan ke user */
    public static function prepare(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_BMP], true)) {
            throw new InvalidArgumentException('Format foto tidak didukung (pakai JPG, PNG, WebP, atau GIF).');
        }
        if ($info[0] * $info[1] > 50_000_000) {
            throw new InvalidArgumentException('Resolusi foto terlalu besar.');
        }

        $memory = ini_get('memory_limit');
        @ini_set('memory_limit', '512M');
        try {
            $src = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
                IMAGETYPE_PNG => @imagecreatefrompng($path),
                IMAGETYPE_WEBP => @imagecreatefromwebp($path),
                IMAGETYPE_GIF => @imagecreatefromgif($path),
                IMAGETYPE_BMP => @imagecreatefrombmp($path),
            };
            if (! $src) {
                throw new InvalidArgumentException('Foto rusak atau tidak bisa dibaca.');
            }

            if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $rotate = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($path)['Orientation'] ?? 1)] ?? 0;
                if ($rotate) {
                    $rotated = imagerotate($src, $rotate, 0);
                    imagedestroy($src);
                    $src = $rotated;
                }
            }

            // potong persegi di tengah (avatar selalu 1:1)
            $w = imagesx($src);
            $h = imagesy($src);
            $side = min($w, $h);
            $out = min(self::SIDE, $side);
            $dst = imagecreatetruecolor($out, $out);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $out, $out, $side, $side);
            imagedestroy($src);

            $quality = 85;
            do {
                ob_start();
                imagejpeg($dst, null, $quality);
                $jpeg = (string) ob_get_clean();
                $quality -= 15;
            } while (strlen($jpeg) > self::MAX_KB * 1024 && $quality >= 40);
            imagedestroy($dst);
        } finally {
            @ini_set('memory_limit', $memory);
        }

        return $jpeg;
    }
}
