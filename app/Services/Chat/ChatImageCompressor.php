<?php

namespace App\Services\Chat;

use DomainException;
use GdImage;

/**
 * Kompres gambar chat sekecil mungkin dengan batas akhir MAX_BYTES (250 KB).
 *
 * Selalu di-encode ulang di server (walau browser sudah mengompres): menjamin batas ukuran,
 * membuang metadata EXIF (mis. lokasi GPS foto HP), dan memastikan file benar-benar gambar.
 * Format keluaran WebP (lebih kecil dari JPEG pada kualitas setara); JPEG bila GD tanpa WebP.
 * Strategi: sisi terpanjang ≤ MAX_SIDE, lalu turunkan kualitas bertahap; bila masih terlalu
 * besar, perkecil dimensi 20% dan ulangi. Tidak ada ukuran minimal untuk file masukan.
 */
class ChatImageCompressor
{
    public const MAX_BYTES = 250 * 1024;

    /** Target gambar: sisakan ruang untuk overhead enkripsi agar file di disk juga <= MAX_BYTES. */
    public const LIMIT = self::MAX_BYTES - ChatFileCipher::OVERHEAD;

    /** Sisi terpanjang awal (px) — cukup jelas untuk foto bukti/nota di layar HP. */
    public const MAX_SIDE = 1600;

    /** Batas piksel sumber agar memori GD aman (≈ 50 MP; foto HP biasa 12–50 MP). */
    public const MAX_SOURCE_PIXELS = 50_000_000;

    private const QUALITIES = [78, 68, 58, 48, 40];

    /** @return array{data: string, mime: string, extension: string, width: int, height: int, size: int} */
    public function compress(string $sourcePath): array
    {
        $info = @getimagesize($sourcePath);
        if (! $info || $info[0] < 1 || $info[1] < 1) {
            throw new DomainException('File bukan gambar yang bisa dibaca.');
        }
        if ($info[0] * $info[1] > self::MAX_SOURCE_PIXELS) {
            throw new DomainException('Resolusi gambar terlalu besar. Kirim ulang dari aplikasi yang mengecilkan foto.');
        }

        $previousLimit = ini_get('memory_limit');
        @ini_set('memory_limit', '512M');

        try {
            $image = @imagecreatefromstring((string) file_get_contents($sourcePath));
            if (! $image instanceof GdImage) {
                throw new DomainException('Format gambar tidak didukung. Gunakan JPG, PNG, WebP, atau GIF.');
            }
            $image = $this->orient($image, $sourcePath, $info[2] ?? null);

            return $this->encodeWithinLimit($image);
        } finally {
            @ini_set('memory_limit', (string) $previousLimit);
        }
    }

    /** @return array{data: string, mime: string, extension: string, width: int, height: int, size: int} */
    private function encodeWithinLimit(GdImage $source): array
    {
        $webp = function_exists('imagewebp');
        $side = min(self::MAX_SIDE, max(imagesx($source), imagesy($source)));

        while (true) {
            $frame = $this->resize($source, $side, ! $webp);
            foreach (self::QUALITIES as $quality) {
                $data = $this->encode($frame, $webp, $quality);
                if (strlen($data) <= self::LIMIT || ($side <= 160 && $quality === self::QUALITIES[array_key_last(self::QUALITIES)])) {
                    $result = [
                        'data' => $data,
                        'mime' => $webp ? 'image/webp' : 'image/jpeg',
                        'extension' => $webp ? 'webp' : 'jpg',
                        'width' => imagesx($frame),
                        'height' => imagesy($frame),
                        'size' => strlen($data),
                    ];
                    if ($result['size'] > self::LIMIT) {
                        throw new DomainException('Gambar tidak bisa dikompres di bawah 250 KB.');
                    }

                    return $result;
                }
            }
            $side = (int) floor($side * 0.8);
        }
    }

    private function resize(GdImage $source, int $maxSide, bool $flatten): GdImage
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $frame = imagecreatetruecolor($nw, $nh);
        if ($flatten) {
            imagefill($frame, 0, 0, imagecolorallocate($frame, 255, 255, 255)); // JPEG tanpa alpha → latar putih
        } else {
            imagealphablending($frame, false);
            imagesavealpha($frame, true);
            imagefill($frame, 0, 0, imagecolorallocatealpha($frame, 0, 0, 0, 127));
            imagealphablending($frame, true);
        }
        imagecopyresampled($frame, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $frame;
    }

    private function encode(GdImage $frame, bool $webp, int $quality): string
    {
        ob_start();
        $webp ? imagewebp($frame, null, $quality) : imagejpeg($frame, null, $quality);

        return (string) ob_get_clean();
    }

    /** Putar foto JPEG sesuai EXIF Orientation (foto HP) sebelum metadata dibuang. */
    private function orient(GdImage $image, string $path, ?int $type): GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
