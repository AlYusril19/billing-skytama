<?php

namespace App\Services\Appearance;

use App\Models\User;
use App\Models\UserTheme;
use Illuminate\Database\QueryException;

/**
 * Tema tampilan per pengguna: warna utama, terang/gelap, gaya kartu, menu samping, bar atas, lebar isi.
 *
 * - Disimpan di server (tabel user_themes), jadi ikut di semua perangkat. Pilihan bawaan = barisnya dihapus.
 * - Atribut dan warna ditulis server di <html>, sehingga halaman tidak berkedip saat dibuka.
 * - theme.css hanya dimuat pengguna yang memilih selain bawaan, dan hanya untuk layar (media="screen"),
 *   sehingga cetakan selalu memakai warna asli.
 */
class ThemeService
{
    public const DEFAULTS = [
        'mode' => 'light',
        'accent' => '#696cff',
        'card' => 'shadow',
        'sidebar' => 'auto',
        'navbar' => 'sticky',
        'width' => 'compact',
    ];

    public const OPTIONS = [
        'mode' => ['light' => 'Terang', 'dark' => 'Gelap', 'system' => 'Ikut perangkat'],
        'card' => ['shadow' => 'Berbayang', 'border' => 'Bergaris'],
        'sidebar' => ['auto' => 'Ikut mode', 'dark' => 'Gelap'],
        'navbar' => ['sticky' => 'Menempel', 'static' => 'Ikut bergulir', 'hidden' => 'Tersembunyi'],
        'width' => ['compact' => 'Ringkas', 'wide' => 'Lebar'],
    ];

    /** Warna siap pakai; pengguna juga boleh memilih warna sendiri. */
    public const ACCENTS = [
        '#696cff' => 'Ungu (bawaan)',
        '#0d9394' => 'Hijau toska',
        '#ffab1d' => 'Kuning',
        '#eb3d63' => 'Merah muda',
        '#2092ec' => 'Biru',
    ];

    private const WHITE = [255, 255, 255];

    private const BLACK = [0, 0, 0];

    /** Latar kartu mode gelap; harus sama dengan --th-card di resources/css/theme-extra.css. */
    public const DARK_CARD = [43, 47, 66];

    /** Kontras minimal tulisan putih di atas tombol; warna yang terlalu muda digelapkan otomatis. */
    private const BUTTON_CONTRAST = 4.0;

    /** @var array<int, array<string, string>> */
    private array $memo = [];

    /** @return array<string, string> pilihan pengguna, dilengkapi nilai bawaan */
    public function for(?User $user): array
    {
        if (! $user) {
            return self::DEFAULTS;
        }

        return $this->memo[$user->id] ??= $this->sanitize($this->stored($user));
    }

    /** @return array<string, string> */
    public function save(User $user, array $changes): array
    {
        $settings = $this->sanitize($changes + $this->for($user));

        if ($settings === self::DEFAULTS) {
            return $this->reset($user);
        }
        UserTheme::updateOrCreate(['user_id' => $user->id], ['settings' => $settings]);

        return $this->memo[$user->id] = $settings;
    }

    /** @return array<string, string> */
    public function reset(User $user): array
    {
        UserTheme::whereKey($user->id)->delete();

        return $this->memo[$user->id] = self::DEFAULTS;
    }

    public function isCustom(?User $user): bool
    {
        return $this->for($user) !== self::DEFAULTS;
    }

    /**
     * Atribut <html> untuk satu pilihan tema.
     *
     * @return array<string, string>
     */
    public function attributes(array $settings): array
    {
        $style = '';
        foreach (self::shades($settings['accent']) as $name => $rgb) {
            $style .= "--th-{$name}:".implode(',', $rgb).';';
        }

        return [
            'data-mode' => $settings['mode'],
            'data-card' => $settings['card'],
            'data-sidebar' => $settings['sidebar'],
            'data-navbar' => $settings['navbar'],
            'data-width' => $settings['width'],
            'style' => $style,
        ];
    }

    /**
     * Warna turunan yang tetap terbaca apa pun pilihan pengguna:
     * p = tombol, pd = tombol disorot, pt = tulisan di latar terang, ptd = tulisan di latar gelap.
     *
     * @return array<string, array<int, int>>
     */
    public static function shades(string $hex): array
    {
        $rgb = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $button = self::until($rgb, self::BLACK, self::WHITE, self::BUTTON_CONTRAST);

        return [
            'p' => $button,
            'pd' => self::mix($button, self::BLACK, .1),
            'pt' => self::until($button, self::BLACK, self::WHITE, 5.3),
            'ptd' => self::until($button, self::WHITE, self::DARK_CARD, 6.0),
        ];
    }

    /** Rasio kontras WCAG. */
    public static function contrast(array $a, array $b): float
    {
        $luminance = function (array $color) {
            [$r, $g, $b] = array_map(
                fn ($v) => ($v /= 255) <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4,
                $color,
            );

            return .2126 * $r + .7152 * $g + .0722 * $b;
        };
        [$x, $y] = [$luminance($a), $luminance($b)];

        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    /** Campur $rgb sedikit demi sedikit ke $target sampai kontrasnya terhadap $background cukup. */
    private static function until(array $rgb, array $target, array $background, float $min): array
    {
        for ($i = 0; $i <= 20; $i++) {
            $color = self::mix($rgb, $target, $i * .05);
            if (self::contrast($color, $background) >= $min) {
                return $color;
            }
        }

        return $target;
    }

    private static function mix(array $a, array $b, float $amount): array
    {
        return array_map(fn ($x, $y) => (int) round($x + ($y - $x) * $amount), $a, $b);
    }

    private function stored(User $user): array
    {
        try {
            return (array) UserTheme::find($user->id)?->settings;
        } catch (QueryException $e) {
            report($e); // mis. migration belum dijalankan: halaman tetap tampil dengan tema bawaan

            return [];
        }
    }

    /** Hanya nilai yang dikenal yang lolos, jadi aman ditulis ke atribut HTML. */
    private function sanitize(array $input): array
    {
        $settings = self::DEFAULTS;
        foreach (self::OPTIONS as $key => $allowed) {
            if (is_string($input[$key] ?? null) && isset($allowed[$input[$key]])) {
                $settings[$key] = $input[$key];
            }
        }
        if (is_string($input['accent'] ?? null) && preg_match('/\A#[0-9a-f]{6}\z/i', $input['accent'])) {
            $settings['accent'] = strtolower($input['accent']);
        }

        return $settings;
    }
}
