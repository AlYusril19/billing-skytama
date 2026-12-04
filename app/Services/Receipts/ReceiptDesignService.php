<?php

namespace App\Services\Receipts;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Configuration\ConfigurationService;
use App\Services\PublicCatalog\PublicCatalogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Desain struk thermal 58mm (32 karakter / 384 titik) yang diatur admin di web dan dipakai oleh:
 * APK (kolektif & kasir, ESC/POS lewat Bluetooth) dan struk 58mm web (loket kasir & kwitansi admin).
 *
 * Disimpan sebagai satu konfigurasi JSON (`receipt_design`). Logo diunggah sekali lalu diubah di
 * server menjadi gambar hitam-putih 1-bit (raster ESC/POS GS v 0) + pratinjau PNG, sehingga HP hanya
 * mengirim byte ke printer — juga saat offline (desain ikut tersimpan di HP saat sinkron).
 */
class ReceiptDesignService
{
    public const CONFIG_KEY = 'receipt_design';

    public const PAPER_DOTS = 384;   // area cetak 58mm (48mm × 8 titik/mm)

    public const WIDTH_CHARS = 32;   // font A normal

    public const LOGO_WIDTHS = ['small' => 160, 'medium' => 256, 'large' => 352];

    public const LOGO_MAX_HEIGHT = 200;

    public const SEPARATORS = ['-' => 'Garis putus (- - -)', '=' => 'Garis ganda (= = =)', '.' => 'Titik (. . .)', '*' => 'Bintang (* * *)', '~' => 'Gelombang (~ ~ ~)'];

    public const LABEL_KEYS = [
        'date' => 'Tanggal', 'customer' => 'Pelanggan', 'method' => 'Cara bayar', 'total' => 'TOTAL',
        'paid' => 'DIBAYAR', 'cash' => 'Tunai', 'change' => 'Kembali', 'remaining' => 'Sisa tagihan',
        'officer_cashier' => 'Kasir', 'officer_collector' => 'Petugas', 'unpaid' => 'TAGIHAN BELUM DIBAYAR',
    ];

    public function __construct(
        private ConfigurationService $config,
        private AuditLogger $audit,
    ) {}

    /** Desain bawaan: lebih "hidup" dari sebelumnya (judul blok hitam, total besar, jarak antarbagian). */
    public function defaults(): array
    {
        $company = app(PublicCatalogService::class)->company();
        $header = array_values(array_filter([
            $company['address'] ?? null,
            ($company['phone'] ?? null) ? 'Telp/WA '.$company['phone'] : null,
        ]));

        return [
            'logo_enabled' => false,
            'logo_path' => null,
            'logo_width' => 'medium',
            'logo_dither' => false,
            'logo_raster' => null,   // {width: titik, height, bytes_per_row, data: base64}
            'logo_preview' => null,  // data:image/png;base64 hitam-putih (persis hasil cetak)
            'shop_name' => $company['name'] ?? 'SKYTAMA',
            'shop_name_style' => 'large',
            'header_lines' => implode("\n", $header),
            'title' => 'KWITANSI PEMBAYARAN',
            'title_style' => 'inverted',
            'separator' => '-',
            'total_style' => 'large',
            'labels' => self::LABEL_KEYS,
            'footer_lines' => "Terima kasih.\nSimpan struk ini sebagai bukti\npembayaran yang sah.",
            'footer_provisional' => 'Kwitansi sementara: sah setelah setoran disahkan kantor.',
            'version' => null,
            'updated_at' => null,
        ];
    }

    /** Desain aktif (tersimpan digabung dengan bawaan). */
    public function get(): array
    {
        return Cache::remember('receipt-design', 300, function () {
            $saved = json_decode((string) $this->config->get(self::CONFIG_KEY, ''), true) ?: [];
            $design = array_replace($this->defaults(), array_intersect_key($saved, $this->defaults()));
            $design['labels'] = array_replace(self::LABEL_KEYS, array_intersect_key((array) ($saved['labels'] ?? []), self::LABEL_KEYS));

            return $design;
        });
    }

    /** Untuk APK: tanpa path file server. */
    public function forDevice(): array
    {
        return collect($this->get())->except(['logo_path', 'logo_preview'])->all();
    }

    /**
     * @param  array<string, mixed>  $data  sudah tervalidasi (lihat rules())
     */
    public function save(array $data, ?UploadedFile $logo, bool $removeLogo, User $actor): array
    {
        $old = $this->get();
        $design = array_replace($old, array_intersect_key($data, array_flip([
            'logo_enabled', 'logo_width', 'logo_dither', 'shop_name', 'shop_name_style', 'header_lines', 'title',
            'title_style', 'separator', 'total_style', 'footer_lines', 'footer_provisional',
        ])));
        $design['labels'] = array_replace(self::LABEL_KEYS, array_filter(array_intersect_key((array) ($data['labels'] ?? []), self::LABEL_KEYS), 'filled'));
        foreach (['header_lines', 'footer_lines'] as $k) {
            $design[$k] = $this->cleanLines((string) $design[$k], 6);
        }

        if ($removeLogo) {
            $old['logo_path'] && Storage::disk('public')->delete($old['logo_path']);
            $design = array_replace($design, ['logo_enabled' => false, 'logo_path' => null, 'logo_raster' => null, 'logo_preview' => null]);
        }
        if ($logo) {
            $path = $logo->storeAs('receipts', 'logo-'.Str::random(12).'.'.$logo->guessExtension(), 'public');
            $old['logo_path'] && $old['logo_path'] !== $path && Storage::disk('public')->delete($old['logo_path']);
            $design['logo_path'] = $path;
            $design['logo_enabled'] = true;
        }
        // Konversi ulang bila logo / lebar / dithering berubah.
        if ($design['logo_path'] && ($logo || $old['logo_width'] !== $design['logo_width'] || (bool) $old['logo_dither'] !== (bool) $design['logo_dither'] || ! $design['logo_raster'])) {
            [$design['logo_raster'], $design['logo_preview']] = $this->rasterize(
                Storage::disk('public')->path($design['logo_path']), self::LOGO_WIDTHS[$design['logo_width']] ?? 256, (bool) $design['logo_dither']);
        }

        $design['updated_at'] = now()->toIso8601String();
        $design['version'] = substr(md5(json_encode(collect($design)->except(['version', 'updated_at', 'logo_preview'])->all())), 0, 12);
        $this->config->set(self::CONFIG_KEY, json_encode($design), 'receipt', 'json', 'Desain struk thermal 58mm (APK & web)');
        Cache::forget('receipt-design');

        $changed = collect(['shop_name', 'shop_name_style', 'header_lines', 'title', 'title_style', 'separator', 'total_style', 'footer_lines', 'footer_provisional', 'logo_enabled', 'logo_width', 'logo_dither', 'logo_path', 'labels'])
            ->filter(fn ($k) => $old[$k] != $design[$k])->values()->all();
        $this->audit->record('configuration.receipt_design_updated', 'configurations', null,
            array_intersect_key($old, array_flip($changed)), array_intersect_key($design, array_flip($changed)),
            'Desain struk 58mm diubah', ['version' => $design['version']], $actor);

        return $design;
    }

    public static function rules(): array
    {
        $label = ['nullable', 'string', 'max:24'];

        return [
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'logo_enabled' => ['nullable', 'boolean'],
            'logo_width' => ['required', 'in:'.implode(',', array_keys(self::LOGO_WIDTHS))],
            'logo_dither' => ['nullable', 'boolean'],
            'shop_name' => ['required', 'string', 'max:64'],
            'shop_name_style' => ['required', 'in:large,normal'],
            'header_lines' => ['nullable', 'string', 'max:400'],
            'title' => ['required', 'string', 'max:32'],
            'title_style' => ['required', 'in:inverted,large,bold'],
            'separator' => ['required', 'in:'.implode(',', array_keys(self::SEPARATORS))],
            'total_style' => ['required', 'in:large,bold'],
            'footer_lines' => ['nullable', 'string', 'max:400'],
            'footer_provisional' => ['nullable', 'string', 'max:160'],
            'labels' => ['array'],
        ] + collect(array_keys(self::LABEL_KEYS))->mapWithKeys(fn ($k) => ['labels.'.$k => $label])->all();
    }

    /** Maks. N baris, tiap baris dipangkas; teks non-ASCII diganti agar aman di printer. */
    private function cleanLines(string $text, int $max): string
    {
        return collect(preg_split('/\r\n|\r|\n/', $text))->map(fn ($l) => Str::limit(trim(Str::ascii($l)), 96, ''))
            ->filter(fn ($l) => $l !== '')->take($max)->implode("\n");
    }

    /**
     * Logo → raster 1-bit lebar kelipatan 8 (≤384 titik), latar transparan dianggap putih.
     *
     * @return array{0: array{width: int, height: int, bytes_per_row: int, data: string}, 1: string}
     */
    public function rasterize(string $file, int $targetWidth, bool $dither): array
    {
        $src = @imagecreatefromstring((string) file_get_contents($file));
        if (! $src) {
            throw ValidationException::withMessages(['logo' => 'Logo tidak bisa dibaca. Gunakan PNG/JPG.']);
        }
        $w = min($targetWidth, self::PAPER_DOTS);
        $h = (int) max(1, round(imagesy($src) * $w / imagesx($src)));
        if ($h > self::LOGO_MAX_HEIGHT) {
            $w = (int) max(8, round($w * self::LOGO_MAX_HEIGHT / $h));
            $h = self::LOGO_MAX_HEIGHT;
        }
        $w = (int) (ceil($w / 8) * 8);

        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagecopyresampled($img, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));

        // Kecerahan per titik → hitam/putih (opsional Floyd–Steinberg untuk foto/gradasi).
        $lum = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $lum[$y][$x] = 0.299 * (($c >> 16) & 0xFF) + 0.587 * (($c >> 8) & 0xFF) + 0.114 * ($c & 0xFF);
            }
        }
        $bytesPerRow = intdiv($w, 8);
        $bits = array_fill(0, $bytesPerRow * $h, 0);
        $out = imagecreate($w, $h);
        $white = imagecolorallocate($out, 255, 255, 255);
        $black = imagecolorallocate($out, 0, 0, 0);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $old = $lum[$y][$x];
                $on = $old < 128;
                if ($dither) {
                    $err = $old - ($on ? 0 : 255);
                    if ($x + 1 < $w) $lum[$y][$x + 1] += $err * 7 / 16;
                    if ($y + 1 < $h) {
                        if ($x > 0) $lum[$y + 1][$x - 1] += $err * 3 / 16;
                        $lum[$y + 1][$x] += $err * 5 / 16;
                        if ($x + 1 < $w) $lum[$y + 1][$x + 1] += $err * 1 / 16;
                    }
                }
                if ($on) {
                    $bits[$y * $bytesPerRow + intdiv($x, 8)] |= 0x80 >> ($x % 8);
                    imagesetpixel($out, $x, $y, $black);
                } else {
                    imagesetpixel($out, $x, $y, $white);
                }
            }
        }
        ob_start();
        imagepng($out);
        $png = (string) ob_get_clean();

        return [
            ['width' => $w, 'height' => $h, 'bytes_per_row' => $bytesPerRow, 'data' => base64_encode(pack('C*', ...$bits))],
            'data:image/png;base64,'.base64_encode($png),
        ];
    }
}
