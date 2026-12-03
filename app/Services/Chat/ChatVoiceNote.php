<?php

namespace App\Services\Chat;

use DomainException;
use Illuminate\Http\UploadedFile;

/**
 * Pesan suara (VN) chat.
 *
 * Kompresi dilakukan saat merekam di browser (chat.js): mono, Opus 16 kbps di WebM/Ogg
 * (Chrome, Edge, Firefox, Android) atau AAC bitrate rendah di MP4 (Safari/iPhone), sehingga
 * 1 menit ≈ 120 KB. Server tidak punya ffmpeg, jadi di sini file DIPERIKSA, bukan diubah:
 * format harus benar-benar audio (cek "magic bytes"), durasi ≤ MAX_SECONDS, ukuran ≤ MAX_BYTES,
 * dan rata-rata bitrate ≤ MAX_KBPS. File yang "bengkak" (direkam tanpa kompresi) ditolak.
 */
class ChatVoiceNote
{
    public const MAX_SECONDS = 300;

    public const MAX_BYTES = 1536 * 1024;

    /** Batas rata-rata bitrate (kbps) per format, + ruang header container. Opus direkam 16 kbps;
     *  AAC (Safari/iPhone) tidak bisa serendah itu, jadi diberi batas lebih longgar. */
    public const MAX_KBPS = ['audio/webm' => 40, 'audio/ogg' => 40, 'audio/mp4' => 72];

    private const HEADER_ALLOWANCE = 24 * 1024;

    /** @return array{data: string, mime: string, extension: string, size: int, duration: int} */
    public function accept(UploadedFile $file, int $duration): array
    {
        $data = (string) file_get_contents((string) $file->getRealPath());
        $size = strlen($data);

        if ($duration < 1 || $duration > self::MAX_SECONDS) {
            throw new DomainException('Pesan suara maksimal '.intdiv(self::MAX_SECONDS, 60).' menit.');
        }
        if ($size < 64 || $size > self::MAX_BYTES) {
            throw new DomainException('Ukuran pesan suara tidak wajar. Rekam ulang.');
        }
        [$mime, $extension] = $this->detect($data);

        if ($size > $duration * self::MAX_KBPS[$mime] * 125 + self::HEADER_ALLOWANCE) {
            throw new DomainException('Pesan suara tidak terkompres (terlalu besar untuk durasinya). Perbarui browser lalu rekam ulang.');
        }

        return ['data' => $data, 'mime' => $mime, 'extension' => $extension, 'size' => $size, 'duration' => $duration];
    }

    /** @return array{0: string, 1: string} */
    private function detect(string $data): array
    {
        return match (true) {
            str_starts_with($data, "\x1A\x45\xDF\xA3") => ['audio/webm', 'webm'],
            str_starts_with($data, 'OggS') => ['audio/ogg', 'ogg'],
            substr($data, 4, 4) === 'ftyp' => ['audio/mp4', 'm4a'],
            default => throw new DomainException('Format pesan suara tidak dikenali.'),
        };
    }
}
