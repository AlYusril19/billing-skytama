<?php

namespace App\Console\Commands;

use App\Services\Appearance\ThemeService;
use Illuminate\Console\Command;

/**
 * Membuat public/assets/css/theme.css (tema pengguna, lihat App\Services\Appearance\ThemeService).
 * Jalankan ulang setelah mengubah salah satu sumber di SHEETS atau <style> di VIEWS. Hasilnya di-commit;
 * tidak perlu dijalankan di server.
 *
 * Cara kerja: semua deklarasi warna dari CSS sumber disalin dengan urutan yang sama, lalu warnanya diganti
 * variabel. Ungu bawaan menjadi warna pilihan pengguna; warna lain mendapat pasangan mode gelap yang
 * dihitung otomatis. Dengan begitu halaman tidak perlu diubah satu per satu.
 */
class BuildThemeCss extends Command
{
    protected $signature = 'theme:css {--output= : Tulis ke berkas lain (dipakai test)}';

    protected $description = 'Buat ulang public/assets/css/theme.css dari CSS Sneat, CSS aplikasi, dan <style> halaman';

    private const SHEETS = [
        'assets/vendor/css/core.css',
        'assets/vendor/css/theme-default.css',
        'assets/vendor/libs/select2/select2.min.css',
        'assets/vendor/libs/select2/select2-bootstrap-5-theme.min.css',
        'assets/css/live.css',
        'assets/css/guide.css',
    ];

    /** Halaman dengan warna di <style> sendiri. Dokumen cetak (invoice, kwitansi) sengaja tidak masuk. */
    public const VIEWS = [
        'billings/payment-matrix',
        'billings/_dashboard-customers',
        'collection/locations/index',
        'collection/partials/select2',
        'configurations/cashier-offices',
        'layouts/partials/profil-rekan',
        'mitra-portal/guide',
    ];

    private const COLOR_PROPERTY = '/^(color|background(-color|-image)?|border(-(top|right|bottom|left|color|block|inline))*(-color)?|box-shadow|fill|stroke|outline(-color)?|text-decoration-color|--[\w-]+)$/';

    /** Turunan ungu bawaan (105,108,255): nama variabel, atau kadar tembus pandangnya. */
    private const PRIMARY = [
        '#696cff' => 'p', '#5f61e6' => 'pd', '#5a5dd9' => 'pd', '#595cd9' => 'pd', '#5456cc' => 'pd', '#4f51bf' => 'pd', '#4b4dbf' => 'pd',
        '#e7e7ff' => .16, '#e1e2ff' => .18, '#e0e1ff' => .2, '#d1d4f1' => .18, '#c3c4ff' => .38, '#a5a7ff' => .55, '#f5f5ff' => .07, '#878aff' => .8,
    ];

    /** @var array<string, array{0: string, 1: string}> nama variabel => [terang, gelap] */
    private array $variables = [];

    public function handle(): int
    {
        $css = '';
        foreach (self::SHEETS as $sheet) {
            $css .= $this->block($this->clean(file_get_contents(public_path($sheet))), '');
        }
        foreach (self::VIEWS as $view) {
            preg_match_all('#<style>(.*?)</style>#s', file_get_contents(resource_path("views/{$view}.blade.php")), $styles);
            // <style> di isi halaman dimuat setelah theme.css, jadi perlu selector yang lebih kuat
            $css .= $this->block($this->clean(implode("\n", $styles[1])), 'html ');
        }

        $light = $dark = '';
        ksort($this->variables);
        foreach ($this->variables as $name => [$lightValue, $darkValue]) {
            $light .= "$name:$lightValue;";
            $dark .= "$name:$darkValue;";
        }

        $manual = file_get_contents(resource_path('css/theme-extra.css'));
        $manual = str_replace(['/*LIGHT*/', '/*DARK*/'], [$light, $dark], preg_replace('#/\*(?!LIGHT|DARK).*?\*/#s', '', $manual));
        $manual = trim(preg_replace(['/\s+/', '/\s*([{};,])\s*/', '/:\s+/', '/;}/'], [' ', '$1', ':', '}'], $manual));
        [$definitions, $overrides] = explode('@split;', $manual);

        $output = "/* Dibuat oleh `php artisan theme:css`. Jangan diubah langsung: ubah resources/css/theme-extra.css. */\n"
            .$definitions."\n".$css."\n".$overrides."\n";
        file_put_contents($this->option('output') ?: public_path('assets/css/theme.css'), $output);
        $this->info(sprintf('theme.css %d KB (gzip %d KB), %d warna', strlen($output) / 1024, strlen(gzencode($output)) / 1024, count($this->variables)));

        return self::SUCCESS;
    }

    private function clean(string $css): string
    {
        return preg_replace(['#/\*.*?\*/#s', '/@charset[^;]+;/'], '', str_replace("\r\n", "\n", $css));
    }

    private function block(string $css, string $prefix): string
    {
        $output = '';
        $offset = 0;
        $length = strlen($css);
        while (($open = strpos($css, '{', $offset)) !== false) {
            $head = trim(substr($css, $offset, $open - $offset));
            $depth = 1;
            for ($end = $open + 1; $end < $length && $depth; $end++) {
                $depth += $css[$end] === '{' ? 1 : ($css[$end] === '}' ? -1 : 0);
            }
            $body = substr($css, $open + 1, $end - $open - 2);
            $offset = $end;
            if (str_starts_with($head, '@media') || str_starts_with($head, '@supports')) {
                $inner = str_contains($head, 'print') ? '' : $this->block($body, $prefix);
                $output .= $inner === '' ? '' : $head.'{'.$inner.'}';
            } elseif ($head !== '' && $head[0] !== '@' && ! str_contains($head, '[dir=rtl]') && ! str_contains($head, 'dark-style')) {
                $output .= $this->rule($head, $body, $prefix);
            }
        }

        return $output;
    }

    private function rule(string $selector, string $body, string $prefix): string
    {
        $declarations = [];
        // titik koma di dalam url(data:...) bukan pemisah
        foreach (preg_split('/;(?![^(]*\))/', $body) as $declaration) {
            [$property, $value] = array_map('trim', explode(':', $declaration, 2) + ['', '']);
            if ($value === '' || ! preg_match(self::COLOR_PROPERTY, $property) || str_contains($value, '--th-')) {
                continue;
            }
            // deklarasi tanpa warna tidak perlu disalin
            if (! preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|var\(|transparent|currentColor|inherit|none|unset|initial/i', $value)
                || preg_match('/font|size|line-height|gradient|gutter/', $property)) {
                continue;
            }
            $declarations[] = $property.':'.$this->value($property, $value);
        }
        if (! $declarations) {
            return '';
        }
        $selector = preg_replace(['/\s+/', '/\s*([,>+~])\s*/'], [' ', '$1'], $selector);
        if ($prefix !== '') {
            $selector = $prefix.preg_replace('/,(?![^(]*\))/', ','.$prefix, $selector);
        }

        return $selector.'{'.implode(';', $declarations).'}';
    }

    private function value(string $property, string $value): string
    {
        $role = match (true) {
            str_contains($property, 'shadow') => 's',
            (bool) preg_match('/border|outline|-line$/', $property) => 'g',
            (bool) preg_match('/^background|bg/', $property) => 'l',
            default => 't',
        };
        if (str_starts_with($property, '--bs-') && str_ends_with($property, '-rgb')) {
            return $property === '--bs-primary-rgb' ? 'var(--th-p)' : $value;
        }
        // variabel milik halaman bisa dipakai sebagai latar maupun tulisan
        $solid = str_starts_with($property, '--') && ! str_starts_with($property, '--bs-');

        return preg_replace_callback('/url\([^)]*\)|#[0-9a-f]{3,8}\b|rgba?\([\d\s.,%]+\)/i', function ($match) use ($role, $solid) {
            return str_starts_with($match[0], 'url') ? $match[0] : $this->color(strtolower($match[0]), $role, $solid);
        }, preg_replace('/\s+/', ' ', $value));
    }

    private function color(string $color, string $role, bool $solid): string
    {
        [$r, $g, $b, $alpha] = $this->parse($color);
        $hex = sprintf('#%02x%02x%02x', $r, $g, $b);
        if (isset(self::PRIMARY[$hex])) {
            $shade = self::PRIMARY[$hex];
            if (is_float($shade)) {
                return "rgba(var(--th-p),$shade)";
            }
            if ($alpha < 1) {
                return "rgba(var(--th-$shade),$alpha)";
            }

            return $role === 't' && ! $solid ? 'var(--th-primary-text)' : "rgb(var(--th-$shade))";
        }
        // ungu pucat lain = ungu bawaan dicampur putih: hitung kadarnya
        $amount = (255 - $r) / 150;
        if ($alpha >= 1 && $b > 235 && $amount > .06 && max($r, $g, $b) - min($r, $g, $b) > 10 && abs($r - $g) < 6) {
            return 'rgba(var(--th-p),'.round($amount, 2).')';
        }
        $dark = $this->dark([$r, $g, $b], $alpha, $role);
        $original = $alpha < 1 ? "rgba($r,$g,$b,$alpha)" : $hex;
        if ($dark === null || $dark === $original) {
            return $original;
        }
        $name = '--'.$role.substr($hex, 1).($alpha < 1 ? '-'.round($alpha * 1000) : '');
        $this->variables[$name] = [$original, $dark];

        return "var($name)";
    }

    /** Padanan warna di mode gelap menurut perannya: t(eks), l(atar), g(aris), s(bayangan). null = tidak berubah. */
    private function dark(array $rgb, float $alpha, string $role): ?string
    {
        [$r, $g, $b] = $rgb;
        $lightness = ($r * .299 + $g * .587 + $b * .114) / 255;
        $saturation = max($rgb) - min($rgb);
        $neutral = $saturation < 60 && ! ($lightness > .75 && $saturation > 22);
        if ($role === 's') {
            return $neutral && $lightness < .7
                ? 'rgba(0,0,0,'.round(min(.6, $alpha * 1.6), 2).')'
                : ($lightness > .95 && $alpha >= 1 ? '#2b2f42' : null);
        }
        if ($alpha < 1) { // lapisan tembus pandang: gelap di atas terang menjadi terang di atas gelap
            if ($role === 'l' && $neutral && $lightness < .5 && $alpha >= .4) {
                return $lightness < .2 && $alpha > .8 ? null : 'rgba(8,11,20,'.min(.7, $alpha + .1).')'; // penutup layar tetap gelap
            }
            if ($neutral && $lightness < .5) {
                return 'rgba('.($role === 't' ? '214,221,236' : '170,182,214').','.($role === 'g' ? round(min(1, $alpha * 1.3), 2) : $alpha).')';
            }

            return $role === 'l' && $neutral && $lightness > .9 && $alpha > .85 ? 'rgba(43,47,66,.95)' : null;
        }
        if ($neutral) {
            return match ($role) {
                't' => $lightness > .85 ? null : ($lightness < .4 ? '#d9dfec' : ($lightness < .52 ? '#b4bed0' : ($lightness < .6 ? '#9da9be' : '#8b97ad'))),
                'l' => $lightness > .985 ? '#2b2f42' : ($lightness > .955 ? '#202434' : ($lightness > .8 ? '#383d54' : null)),
                default => $lightness > .985 ? '#2b2f42' : ($lightness > .7 ? '#434960' : null),
            };
        }
        // warna status pucat (label, alert): jadi rona tipis di atas kartu gelap
        if ($lightness > .78 && $role !== 't') {
            $tint = fn ($channel, $base) => (int) round($base * .8 + max(0, 255 - (255 - $channel) * 4) * .2);

            return sprintf('#%02x%02x%02x', $tint($r, 43), $tint($g, 47), $tint($b, 66));
        }
        // tulisan berwarna status: dimudakan sampai terbaca di atas label gelap
        if ($role === 't') {
            $color = $rgb;
            while (ThemeService::contrast($color, [64, 62, 78]) < 5.2) {
                $color = array_map(fn ($v) => min(255, (int) ceil($v + (255 - $v) * .08)), $color);
            }

            return sprintf('#%02x%02x%02x', ...$color);
        }

        return null;
    }

    /** @return array{0: int, 1: int, 2: int, 3: float} */
    private function parse(string $color): array
    {
        if ($color[0] === '#') {
            $hex = substr($color, 1);
            $hex = strlen($hex) < 5 ? preg_replace('/(.)/', '$1$1', $hex) : $hex;

            return [
                hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)),
                strlen($hex) > 6 ? round(hexdec(substr($hex, 6, 2)) / 255, 2) : 1.0,
            ];
        }
        preg_match_all('/[\d.]+/', $color, $parts);

        return [(int) $parts[0][0], (int) $parts[0][1], (int) $parts[0][2], (float) ($parts[0][3] ?? 1)];
    }
}
