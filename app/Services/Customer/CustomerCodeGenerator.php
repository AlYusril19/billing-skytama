<?php

namespace App\Services\Customer;

use App\Models\Customer;
use App\Services\Configuration\ConfigurationService;
use App\Services\Receipts\ReceiptPrintGuard;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Kode pelanggan dengan format yang diatur admin (menu Konfigurasi → Kode Pelanggan).
 *
 * Pola memakai token:
 *   {PREFIX} prefix  · {TAHUN} 2026 · {TH} 26 · {BULAN} 12 · {NOMOR} nomor urut (wajib)
 * Contoh: "{PREFIX}-{TH}{BULAN}-{NOMOR}" + prefix "SKY", 4 digit → SKY-2612-0001.
 *
 * Nomor urut disimpan di tabel code_sequences (dikunci per transaksi, aman untuk input
 * bersamaan) dan bisa direset tahunan/bulanan. Kode yang sudah dipakai tidak pernah
 * diberikan lagi; kode pelanggan lama tidak diubah saat format diganti.
 */
class CustomerCodeGenerator
{
    public const SEQUENCE = 'customer_code';

    public const TOKENS = [
        '{PREFIX}' => 'prefix',
        '{TAHUN}' => 'tahun 4 digit (2026)',
        '{TH}' => 'tahun 2 digit (26)',
        '{BULAN}' => 'bulan 2 digit (01–12)',
        '{NOMOR}' => 'nomor urut (wajib)',
    ];

    public const RESETS = ['never', 'yearly', 'monthly'];

    /** Batas panjang kode (kolom login portal menerima maks. 30 karakter). */
    public const MAX_LENGTH = 30;

    public const DEFAULTS = [
        'customer_code_prefix' => 'CUS',
        'customer_code_format' => '{PREFIX}{NOMOR}',
        'customer_code_digits' => '6',
        'customer_code_start' => '1',
        'customer_code_reset' => 'never',
    ];

    public function __construct(private ConfigurationService $config) {}

    /** Kode berikutnya; menaikkan nomor urut. Panggil di dalam transaksi pembuatan customer. */
    public function next(?CarbonInterface $at = null): string
    {
        $settings = $this->settings();
        $at ??= now(ReceiptPrintGuard::OFFICE_TIMEZONE);
        $scope = self::scope($settings['reset'], $at);

        return DB::transaction(function () use ($settings, $at, $scope) {
            $row = DB::table('code_sequences')->where('name', self::SEQUENCE)->where('scope', $scope)->lockForUpdate()->first();
            if (! $row) {
                DB::table('code_sequences')->insertOrIgnore(['name' => self::SEQUENCE, 'scope' => $scope, 'last_value' => 0, 'created_at' => now(), 'updated_at' => now()]);
                $row = DB::table('code_sequences')->where('name', self::SEQUENCE)->where('scope', $scope)->lockForUpdate()->first();
            }

            $number = max((int) $row->last_value + 1, $settings['start']);
            $code = self::build($settings, $at, $number);
            // Lewati kode yang sudah ada (mis. format diganti kembali ke pola lama).
            while (Customer::withTrashed()->where('customer_code', $code)->exists()) {
                $code = self::build($settings, $at, ++$number);
            }

            DB::table('code_sequences')->where('id', $row->id)->update(['last_value' => $number, 'updated_at' => now()]);

            return $code;
        });
    }

    /** Perkiraan kode berikutnya tanpa menaikkan nomor (untuk pratinjau di Konfigurasi). */
    public function preview(?array $override = null, ?CarbonInterface $at = null): string
    {
        $settings = $override ? self::normalize($override) : $this->settings();
        $at ??= now(ReceiptPrintGuard::OFFICE_TIMEZONE);
        $last = (int) DB::table('code_sequences')->where('name', self::SEQUENCE)->where('scope', self::scope($settings['reset'], $at))->value('last_value');

        return self::build($settings, $at, max($last + 1, $settings['start']));
    }

    /** Nomor terakhir per jenis pengulangan pada waktu sekarang (untuk pratinjau langsung di form). */
    public function lastNumbers(?CarbonInterface $at = null): array
    {
        $at ??= now(ReceiptPrintGuard::OFFICE_TIMEZONE);
        $rows = DB::table('code_sequences')->where('name', self::SEQUENCE)->pluck('last_value', 'scope');

        return collect(self::RESETS)->mapWithKeys(fn ($r) => [$r => (int) ($rows[self::scope($r, $at)] ?? 0)])->all();
    }

    /** @return array{prefix: string, format: string, digits: int, start: int, reset: string} */
    public function settings(): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = $this->config->get($key, $default);
        }

        return self::normalize($values);
    }

    /** @return array{prefix: string, format: string, digits: int, start: int, reset: string} */
    public static function normalize(array $values): array
    {
        $get = fn ($key) => $values[$key] ?? self::DEFAULTS[$key];
        $format = strtoupper(trim((string) $get('customer_code_format')));

        return [
            'prefix' => strtoupper(trim((string) $get('customer_code_prefix'))),
            'format' => str_contains($format, '{NOMOR}') ? $format : self::DEFAULTS['customer_code_format'],
            'digits' => max(1, min(10, (int) $get('customer_code_digits'))),
            'start' => max(1, (int) $get('customer_code_start')),
            'reset' => in_array($get('customer_code_reset'), self::RESETS, true) ? $get('customer_code_reset') : 'never',
        ];
    }

    public static function build(array $settings, CarbonInterface $at, int $number): string
    {
        return strtr($settings['format'], [
            '{PREFIX}' => $settings['prefix'],
            '{TAHUN}' => $at->format('Y'),
            '{TH}' => $at->format('y'),
            '{BULAN}' => $at->format('m'),
            '{NOMOR}' => str_pad((string) $number, $settings['digits'], '0', STR_PAD_LEFT),
        ]);
    }

    public static function scope(string $reset, CarbonInterface $at): string
    {
        return match ($reset) {
            'yearly' => $at->format('Y'),
            'monthly' => $at->format('Y-m'),
            default => '',
        };
    }

    /**
     * Pesan kesalahan untuk kombinasi pengaturan, atau null bila sah.
     * Dipakai validasi Konfigurasi.
     */
    public static function problem(array $values): ?string
    {
        $format = strtoupper(trim((string) ($values['customer_code_format'] ?? '')));
        if (! str_contains($format, '{NOMOR}')) {
            return 'Pola kode wajib memuat {NOMOR}.';
        }
        if (substr_count($format, '{NOMOR}') > 1) {
            return 'Pola kode hanya boleh memuat satu {NOMOR}.';
        }
        $rest = str_replace(array_keys(self::TOKENS), '', $format);
        if (preg_match('/[^A-Z0-9\-\/._]/', $rest)) {
            return 'Pola kode hanya boleh berisi token, huruf, angka, dan tanda - / . _';
        }
        if (str_contains($format, '{PREFIX}') && trim((string) ($values['customer_code_prefix'] ?? '')) === '') {
            return 'Prefix kosong tetapi pola memakai {PREFIX}.';
        }

        $settings = self::normalize($values);
        // Nomor terpanjang yang masuk akal: digit atau panjang nomor awal.
        $sample = self::build($settings, now(), max($settings['start'], (int) str_repeat('9', $settings['digits'])));
        if (strlen($sample) > self::MAX_LENGTH) {
            return 'Kode terlalu panjang (maks. '.self::MAX_LENGTH.' karakter), contoh: '.$sample.'.';
        }

        return null;
    }
}
