<?php

namespace Landing\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Landing\Models\Setting;

/**
 * Pengaturan khusus landing (tabel landing_settings).
 *
 * Nama, alamat, telepon, email & logo perusahaan TIDAK disimpan di sini —
 * dibaca dari Konfigurasi Billing lewat PublicCatalogService.
 *
 * Isian daftar (keunggulan, area, testimoni) ditulis satu item per baris;
 * kolom dalam satu baris dipisah tanda "|".
 */
class LandingSettings
{
    public const CACHE_KEY = 'landing:settings';

    /** key => [label, default, jenis input] */
    public const FIELDS = [
        // Kontak
        'whatsapp_admin' => ['Nomor WhatsApp Admin', '', 'phone'],
        'whatsapp_sales' => ['Nomor WhatsApp Sales', '', 'phone'],
        'use_whatsapp_gateway' => ['Kirim konfirmasi pendaftaran lewat WhatsApp Gateway bila aktif', '1', 'boolean'],
        'office_hours' => ['Jam kantor', 'Senin – Sabtu, 08:00 – 16:30', 'text'],
        'support_hours' => ['Layanan gangguan', '24 jam / 7 hari', 'text'],
        'maps_embed_url' => ['URL embed Google Maps kantor', '', 'url'],
        // Hero & profil
        'hero_title' => ['Judul hero (bila belum ada banner)', 'Internet Cepat & Stabil sampai ke Desa', 'text'],
        'hero_subtitle' => ['Subjudul hero', 'Bersama kami mewujudkan internet cepat dan terjangkau untuk desa-desa, membawa kemajuan ke ujung jari Anda.', 'textarea'],
        'about_title' => ['Judul profil singkat', 'Penyedia internet lokal yang dekat dengan Anda', 'text'],
        'about_text' => ['Isi profil singkat', "SKYTAMA (Skynet Media Utama) adalah penyedia layanan internet yang berbasis di Gondang, Mojokerto. Kami membangun jaringan sendiri hingga ke pelosok desa agar rumah, sekolah, dan usaha kecil dapat terhubung dengan internet yang cepat, stabil, dan terjangkau.\n\nTim teknisi kami siap membantu pemasangan dan penanganan gangguan setiap hari.", 'textarea'],
        'advantages' => ['Keunggulan (Judul | Keterangan, satu per baris)', "Unlimited tanpa FUP | Pakai sepuasnya tanpa batasan kuota.\nKoneksi stabil | Jaringan fiber dan radio yang dipantau setiap hari.\nTeknisi lokal | Tim kami dekat dengan lokasi Anda, gangguan ditangani cepat.\nHarga terjangkau | Paket mulai ratusan ribu per bulan, tanpa biaya tersembunyi.", 'lines'],
        'coverage_areas' => ['Area jangkauan (satu desa/kecamatan per baris)', "Kalikatir, Gondang\nGondang, Mojokerto", 'lines'],
        'coverage_note' => ['Catatan area jangkauan', 'Alamat Anda belum tercantum? Hubungi kami untuk pengecekan jaringan di lokasi Anda.', 'textarea'],
        'testimonials' => ['Testimoni (Nama | Lokasi | Isi, satu per baris, opsional)', '', 'lines'],
        // Media sosial
        'social_facebook' => ['URL Facebook', '', 'url'],
        'social_instagram' => ['URL Instagram', '', 'url'],
        'social_tiktok' => ['URL TikTok', '', 'url'],
        'social_youtube' => ['URL YouTube', '', 'url'],
        // SEO
        'seo_title' => ['Judul SEO halaman utama', 'SKYTAMA — Internet Cepat & Terjangkau untuk Desa', 'text'],
        'seo_description' => ['Deskripsi SEO', 'Layanan internet unlimited SKYTAMA untuk rumah, UMKM, dan sekolah di Mojokerto. Cek paket, area jangkauan, dan daftar pasang baru secara online.', 'textarea'],
    ];

    public const GROUPS = [
        'Kontak & WhatsApp' => ['whatsapp_admin', 'whatsapp_sales', 'use_whatsapp_gateway', 'office_hours', 'support_hours', 'maps_embed_url'],
        'Hero & Profil' => ['hero_title', 'hero_subtitle', 'about_title', 'about_text', 'advantages'],
        'Area Jangkauan & Testimoni' => ['coverage_areas', 'coverage_note', 'testimonials'],
        'Media Sosial' => ['social_facebook', 'social_instagram', 'social_tiktok', 'social_youtube'],
        'SEO' => ['seo_title', 'seo_description'],
    ];

    /** @return array<string, string> semua key, nilai tersimpan atau default */
    public function all(): array
    {
        $stored = Cache::remember(self::CACHE_KEY, (int) config('landing.cache_seconds'), fn () => Setting::pluck('value', 'key')->all());

        $values = [];
        foreach (self::FIELDS as $key => [, $default]) {
            $values[$key] = array_key_exists($key, $stored) ? (string) $stored[$key] : $default;
        }

        return $values;
    }

    public function get(string $key): string
    {
        return $this->all()[$key] ?? '';
    }

    public function enabled(string $key): bool
    {
        return $this->get($key) === '1';
    }

    /** @return list<string> */
    public function lines(string $key): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', $this->get($key)))));
    }

    /**
     * Baris "a | b | c" → list kolom.
     *
     * @return list<list<string>>
     */
    public function rows(string $key, int $columns): array
    {
        return array_map(
            fn (string $line) => array_pad(array_map('trim', explode('|', $line, $columns)), $columns, ''),
            $this->lines($key)
        );
    }

    /** @param  array<string, mixed>  $values */
    public function update(array $values): void
    {
        DB::transaction(function () use ($values) {
            foreach (array_intersect_key($values, self::FIELDS) as $key => $value) {
                $setting = Setting::firstOrNew(['key' => $key]);
                $setting->value = is_bool($value) ? ($value ? '1' : '0') : trim((string) $value);
                if ($setting->isDirty('value') || ! $setting->exists) {
                    $setting->save();
                }
            }
        });

        Cache::forget(self::CACHE_KEY);
    }
}
