<?php

namespace Landing\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Simpan gambar upload landing ke disk publik: storage/app/public/landing/<folder>/.
 *
 * - Nama file acak (nama asli tidak dipakai).
 * - Validasi tipe/ukuran dilakukan di FormRequest (lihat rules()).
 * - Bila ekstensi GD tersedia, gambar diperkecil ke lebar maksimal dan
 *   disimpan ulang (metadata EXIF ikut terbuang). Tanpa GD, file disimpan apa adanya.
 */
class ImageStore
{
    /** Aturan validasi gambar yang dipakai semua form landing. */
    public static function rules(bool $required = false): array
    {
        $upload = config('landing.upload');

        return [
            $required ? 'required' : 'nullable',
            'file',
            'image',
            'mimes:'.implode(',', $upload['mimes']),
            'max:'.$upload['max_kb'],
            'dimensions:max_width='.$upload['max_dimension'].',max_height='.$upload['max_dimension'],
        ];
    }

    public static function messages(string $attribute = 'image'): array
    {
        $upload = config('landing.upload');

        return [
            $attribute.'.image' => 'File harus berupa gambar.',
            $attribute.'.mimes' => 'Format gambar harus '.strtoupper(implode(', ', array_diff($upload['mimes'], ['jpeg']))).'.',
            $attribute.'.max' => 'Ukuran gambar maksimal '.($upload['max_kb'] / 1024).' MB.',
            $attribute.'.dimensions' => 'Dimensi gambar maksimal '.$upload['max_dimension'].' piksel.',
            $attribute.'.required' => 'Gambar wajib diunggah.',
        ];
    }

    public function store(UploadedFile $file, string $folder): string
    {
        $disk = Storage::disk(config('landing.upload.disk'));
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $path = 'landing/'.$folder.'/'.now()->format('Y/m').'/'.Str::random(32).'.'.$extension;

        $optimized = $this->optimize($file->getRealPath(), $extension, $this->maxWidth($folder));
        $disk->put($path, $optimized ?? file_get_contents($file->getRealPath()));

        return $path;
    }

    public function delete(?string $path): void
    {
        if (filled($path) && str_starts_with($path, 'landing/')) {
            Storage::disk(config('landing.upload.disk'))->delete($path);
        }
    }

    private function maxWidth(string $folder): int
    {
        $widths = config('landing.upload.resize_width');

        return (int) ($widths[$folder] ?? $widths['default']);
    }

    /** Perkecil & encode ulang dengan GD. null = GD tidak tersedia / gagal (pakai file asli). */
    private function optimize(string $source, string $extension, int $maxWidth): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($source));
        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        if ($width > $maxWidth) {
            $resized = imagescale($image, $maxWidth);
            imagedestroy($image);
            $image = $resized;
        }

        ob_start();
        $ok = match ($extension) {
            'png' => (imagesavealpha($image, true) && imagepng($image, null, 7)),
            'webp' => function_exists('imagewebp') && imagewebp($image, null, 82),
            default => imagejpeg($image, null, 82),
        };
        $data = ob_get_clean();
        imagedestroy($image);

        return $ok && $data !== '' ? $data : null;
    }
}
