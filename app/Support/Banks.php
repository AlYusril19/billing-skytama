<?php

namespace App\Support;

/**
 * Daftar bank asal transfer — satu sumber untuk form, validasi, filter & laporan.
 * Kode disimpan di payments.sender_bank; "OTHER" + sender_bank_name untuk bank lain.
 * Menambah bank cukup di sini.
 */
final class Banks
{
    public const OTHER = 'OTHER';

    /** kode => nama (urut abjad nama saat ditampilkan) */
    public const LIST = [
        'BCA' => 'BCA',
        'BNI' => 'BNI',
        'BRI' => 'BRI',
        'BSI' => 'BSI (Bank Syariah Indonesia)',
        'BTN' => 'BTN',
        'CIMB' => 'CIMB Niaga',
        'DANAMON' => 'Danamon',
        'JAGO' => 'Bank Jago',
        'JATIM' => 'Bank Jatim',
        'MANDIRI' => 'Mandiri',
        'MEGA' => 'Bank Mega',
        'OCBC' => 'OCBC',
        'PERMATA' => 'Permata',
        'SEABANK' => 'SeaBank',
        'DANA' => 'DANA (e-wallet)',
        'GOPAY' => 'GoPay (e-wallet)',
        'OVO' => 'OVO (e-wallet)',
        'SHOPEEPAY' => 'ShopeePay (e-wallet)',
    ];

    /** @return array<string, string> kode => nama, urut abjad, "Lainnya" di akhir */
    public static function options(): array
    {
        $list = self::LIST;
        asort($list, SORT_NATURAL | SORT_FLAG_CASE);

        return $list + [self::OTHER => 'Lainnya'];
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::options());
    }

    public static function label(?string $code, ?string $otherName = null): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        if ($code === self::OTHER) {
            return $otherName ? $otherName.' (lainnya)' : 'Lainnya';
        }

        return self::LIST[$code] ?? $code;
    }
}
