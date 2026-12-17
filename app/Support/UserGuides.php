<?php

namespace App\Support;

use App\Models\Collector;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Daftar panduan pengguna (docs/user-guide/*.md) dan siapa yang melihatnya.
 * Halaman /panduan hanya menampilkan panduan yang sesuai hak akses user;
 * superadmin melihat semuanya.
 */
class UserGuides
{
    /**
     * key => [judul, untuk siapa, ikon, file, permission (salah satu; null = semua), khusus petugas kolektif aktif].
     *
     * @var array<string, array{title: string, audience: string, icon: string, file: string, can: ?list<string>, collector?: bool}>
     */
    public const GUIDES = [
        'mulai' => ['title' => 'Mulai di sini', 'audience' => 'Semua pengguna', 'icon' => 'bx-rocket',
            'file' => '01-mulai.md', 'can' => null],
        'kasir' => ['title' => 'Kasir & layanan pelanggan', 'audience' => 'Operator / kasir: pelanggan, layanan, terima pembayaran', 'icon' => 'bx-money',
            'file' => '02-kasir.md', 'can' => ['payments.create', 'customers.create']],
        'loket' => ['title' => 'Kasir loket (tunai)', 'audience' => 'Kasir: terima pembayaran tunai, cetak kwitansi 58mm, laporan kas harian', 'icon' => 'bx-store-alt',
            'file' => '11-loket-kasir.md', 'can' => ['cashier.operate', 'cashier.report']],
        'admin' => ['title' => 'Admin penagihan', 'audience' => 'Admin: generate tagihan, suspend, kompensasi, deposit, laporan', 'icon' => 'bx-receipt',
            'file' => '03-admin.md', 'can' => ['billing-periods.manage', 'billings.suspension', 'compensations.approve']],
        'keuangan' => ['title' => 'Keuangan: verifikasi & rekonsiliasi', 'audience' => 'Finance: cocokkan pembayaran dengan mutasi bank', 'icon' => 'bx-check-shield',
            'file' => '04-keuangan.md', 'can' => ['payments.verify', 'payments.reconcile', 'payments.view']],
        'petugas' => ['title' => 'Petugas kolektif (lapangan)', 'audience' => 'Petugas penagihan: tugas harian, kwitansi, app offline', 'icon' => 'bx-walk',
            'file' => '05-petugas-kolektif.md', 'can' => ['collection.tasks'], 'collector' => true],
        'koordinator' => ['title' => 'Koordinator penagihan kolektif', 'audience' => 'Mengatur petugas, PIC desa, penugasan, pengesahan setoran', 'icon' => 'bx-group',
            'file' => '06-koordinator-kolektif.md', 'can' => ['collection.assign', 'collection.collectors', 'collection.approve-payment', 'collection.report']],
        'jaringan' => ['title' => 'Jaringan & teknisi', 'audience' => 'Pantau router MikroTik, PPPoE, suspend & restore', 'icon' => 'bx-network-chart',
            'file' => '07-jaringan.md', 'can' => ['network.view']],
        'website' => ['title' => 'Mengelola website (landing page)', 'audience' => 'Pengelola konten website publik', 'icon' => 'bx-globe',
            'file' => '08-website.md', 'can' => ['landing.view']],
        'superadmin' => ['title' => 'Superadmin: akses & pengaturan', 'audience' => 'Mengatur role, akses user, konfigurasi, audit, migrasi saldo awal', 'icon' => 'bx-shield-quarter',
            'file' => '09-superadmin.md', 'can' => ['access.roles', 'access.users']],
        'notifikasi' => ['title' => 'Notifikasi, diskusi & pesan', 'audience' => 'Semua pengguna: lonceng, Pusat Notifikasi, approval, komentar @mention, chat privat', 'icon' => 'bx-bell',
            'file' => '12-notifikasi.md', 'can' => null],
        'masalah' => ['title' => 'Kalau ada kendala', 'audience' => 'Semua pengguna: pertanyaan yang sering muncul', 'icon' => 'bx-help-circle',
            'file' => '10-kendala.md', 'can' => null],
    ];

    private const ACCENTS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ý' => 'y',
    ];

    public static function path(string $file): string
    {
        return base_path('docs/user-guide/'.$file);
    }

    public static function allows(?User $user, array $guide): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isSuperAdmin() || $guide['can'] === null) {
            return true;
        }
        if (! empty($guide['collector']) && ! Collector::where('user_id', $user->id)->where('is_active', true)->exists()) {
            return false;
        }

        return $user->canAny($guide['can']);
    }

    /** @return array<string, array> panduan yang boleh dibaca user, urut sesuai daftar */
    public static function for(?User $user): array
    {
        return array_filter(self::GUIDES, fn (array $guide) => self::allows($user, $guide));
    }

    /** key panduan berdasarkan nama file (untuk tautan antar-panduan `02-kasir.md#...`). */
    public static function keyForFile(string $file): ?string
    {
        foreach (self::GUIDES as $key => $guide) {
            if ($guide['file'] === $file) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Isi satu panduan: HTML (judul diberi id/anchor), daftar isi (## dan ###), dan bagian-bagian teksnya.
     * Tautan antar-panduan belum diolah (lihat render()); hasil di-cache per file + waktu ubah.
     *
     * @return array{html: string, toc: list<array{id: string, text: string, level: int}>, sections: list<array{id: string, heading: string, level: int, text: string}>, words: int}
     */
    public static function document(string $key): array
    {
        static $memo = [];
        $path = self::path(self::GUIDES[$key]['file']);
        $stamp = $key.'|'.@filemtime($path);

        return $memo[$stamp] ??= self::parse((string) @file_get_contents($path), self::GUIDES[$key]['title']);
    }

    /** @return array{html: string, toc: list<array>, sections: list<array>, words: int} */
    public static function parse(string $markdown, string $title): array
    {
        // Isi panduan ditulis tim sendiri, tetapi tetap tanpa HTML mentah.
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        $used = [];
        $toc = [];
        $html = preg_replace_callback('#<h([1-4])>(.*?)</h\1>#s', function (array $m) use (&$used, &$toc) {
            $text = self::plain($m[2]);
            $base = Str::slug($text) ?: 'bagian';
            $id = $base;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = $base.'-'.$n;
            }
            $used[$id] = true;
            if (in_array((int) $m[1], [2, 3], true)) {
                $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];
            }

            return '<h'.$m[1].' id="'.$id.'">'.$m[2].'</h'.$m[1].'>';
        }, $html);

        // Bagian = teks di antara dua judul (## / ###). Teks sebelum judul pertama ikut bagian pembuka.
        $sections = [];
        $current = ['id' => '', 'heading' => $title, 'level' => 1, 'text' => ''];
        $parts = preg_split('#(<h[1-3] id="[^"]*">.*?</h[1-3]>)#s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        foreach ($parts as $part) {
            if (preg_match('#^<h([1-3]) id="([^"]*)">(.*?)</h[1-3]>$#s', $part, $m)) {
                if ($m[1] === '1') {
                    continue; // judul halaman = judul panduan
                }
                $sections[] = $current;
                $current = ['id' => $m[2], 'heading' => self::plain($m[3]), 'level' => (int) $m[1], 'text' => ''];

                continue;
            }
            $current['text'] = trim($current['text'].' '.self::plain($part));
        }
        $sections[] = $current;
        $sections = array_values(array_filter($sections, fn (array $s) => $s['id'] !== '' || $s['text'] !== ''));

        $words = str_word_count(self::plain($html));

        return compact('html', 'toc', 'sections', 'words');
    }

    /**
     * HTML siap tampil untuk user: tautan `NN-nama.md#anchor` diarahkan ke halaman panduannya,
     * atau menjadi teks biasa bila panduan tujuan tidak boleh dibaca user (tidak membocorkan 403).
     */
    public static function render(string $key, ?User $user): array
    {
        $doc = self::document($key);
        $doc['html'] = preg_replace_callback('#<a href="([^"]*)">(.*?)</a>#s', function (array $m) use ($user) {
            if (! preg_match('#^(\d{2}-[a-z0-9-]+\.md)(\#[A-Za-z0-9_-]*)?$#', html_entity_decode($m[1]), $link)) {
                return $m[0];
            }
            $target = self::keyForFile($link[1]);
            if ($target === null || ! self::allows($user, self::GUIDES[$target])) {
                return '<span class="guide-link-off">'.$m[2].'</span>';
            }

            return '<a href="'.e(route('guide.show', $target).($link[2] ?? '')).'">'.$m[2].'</a>';
        }, $doc['html']);
        // Tabel lebar bisa digeser di HP.
        $doc['html'] = preg_replace(['#<table>#', '#</table>#'], ['<div class="guide-table"><table>', '</table></div>'], $doc['html']);

        return $doc;
    }

    /**
     * Indeks pencarian: semua bagian dari panduan yang boleh dibaca user saja.
     *
     * @return list<array{guide: string, id: string, heading: string, level: int, text: string}>
     */
    public static function searchIndex(?User $user): array
    {
        $index = [];
        foreach (array_keys(self::for($user)) as $key) {
            foreach (self::document($key)['sections'] as $section) {
                $index[] = ['guide' => $key] + $section;
            }
        }

        return $index;
    }

    /**
     * Cari di panduan yang boleh dibaca user. Semua kata harus ada (judul panduan, subjudul, atau isi).
     * Aturan nilai sama dengan public/assets/js/guide.js agar hasil web tanpa JS = hasil langsung.
     *
     * @return list<array{guide: string, id: string, heading: string, level: int, snippet: string, score: int}>
     */
    public static function search(?User $user, string $query, int $limit = 50): array
    {
        $terms = self::terms($query);
        if ($terms === []) {
            return [];
        }
        $phrase = implode(' ', $terms);
        $results = [];
        foreach (self::searchIndex($user) as $section) {
            $title = self::fold(self::GUIDES[$section['guide']]['title']);
            $heading = self::fold($section['heading']);
            $text = self::fold($section['text']);
            $score = 0;
            foreach ($terms as $term) {
                $inHeading = str_contains($heading, $term);
                $inTitle = str_contains($title, $term);
                $count = substr_count($text, $term);
                if (! $inHeading && ! $inTitle && $count === 0) {
                    continue 2;
                }
                $score += ($inHeading ? 8 : 0) + ($inTitle ? 3 : 0) + min($count, 5);
            }
            if (count($terms) > 1) {
                $score += (str_contains($heading, $phrase) ? 10 : 0) + (str_contains($text, $phrase) ? 4 : 0);
            }
            $results[] = [
                'guide' => $section['guide'], 'id' => $section['id'], 'heading' => $section['heading'],
                'level' => $section['level'], 'snippet' => self::snippet($section['text'], $terms), 'score' => $score,
            ];
        }
        usort($results, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }

    /** Apakah frasa utuh disebut di panduan yang boleh dibaca user (untuk topik cepat). */
    public static function mentions(?User $user, string $phrase): bool
    {
        $phrase = self::fold($phrase);
        foreach (self::searchIndex($user) as $section) {
            if (str_contains(self::fold($section['heading'].' '.$section['text']), $phrase)) {
                return true;
            }
        }

        return false;
    }

    /** Kata kunci: huruf kecil, tanpa aksen, minimal 2 huruf, maksimal 8 kata. @return list<string> */
    public static function terms(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', self::fold(Str::limit($query, 100, '')), -1, PREG_SPLIT_NO_EMPTY);

        return array_slice(array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) >= 2))), 0, 8);
    }

    /** Potongan isi di sekitar kata pertama yang cocok (teks biasa, belum di-escape). */
    public static function snippet(string $text, array $terms, int $before = 60, int $length = 180): string
    {
        $folded = self::fold($text);
        $pos = null;
        foreach ($terms as $term) {
            $at = mb_strpos($folded, $term);
            if ($at !== false && ($pos === null || $at < $pos)) {
                $pos = $at;
            }
        }
        $start = max(0, ($pos ?? 0) - $before);
        if ($start > 0 && ($space = mb_strpos($text, ' ', $start)) !== false && $space < ($pos ?? $start + 1)) {
            $start = $space + 1;
        }
        $snippet = mb_substr($text, $start, $length);
        if ($start + $length < mb_strlen($text)) {
            $snippet = preg_replace('/\s+\S*$/u', '', $snippet).' …';
        }

        return ($start > 0 ? '… ' : '').$snippet;
    }

    /** Teks aman-HTML dengan kata kunci dibungkus <mark> (pencocokan tanpa beda huruf besar/aksen). */
    public static function highlight(string $text, array $terms): string
    {
        $chars = mb_str_split($text);
        $folded = mb_str_split(self::fold($text));
        if (count($chars) !== count($folded)) {
            return e($text);
        }
        $haystack = implode('', $folded);
        $marked = array_fill(0, count($chars), false);
        foreach ($terms as $term) {
            $length = mb_strlen($term);
            for ($at = mb_strpos($haystack, $term); $at !== false; $at = mb_strpos($haystack, $term, $at + $length)) {
                for ($i = $at; $i < $at + $length; $i++) {
                    $marked[$i] = true;
                }
            }
        }
        $html = '';
        $open = false;
        foreach ($chars as $i => $char) {
            if ($marked[$i] !== $open) {
                $html .= $marked[$i] ? '<mark>' : '</mark>';
                $open = $marked[$i];
            }
            $html .= e($char);
        }

        return $html.($open ? '</mark>' : '');
    }

    /** Huruf kecil + tanpa aksen, panjang tetap sama (dipakai untuk mencocokkan & menyorot). */
    public static function fold(string $text): string
    {
        // Tanpa ext-intl: peta aksen umum, satu huruf diganti satu huruf.
        return strtr(mb_strtolower($text), self::ACCENTS);
    }

    private static function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('#<[^>]+>#', ' $0 ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $text = preg_replace('/\s+/u', ' ', $text);

        // Spasi dari tag yang dibuang tidak boleh muncul sebelum tanda baca / setelah kurung buka.
        return trim(preg_replace(['/ ([.,;:!?)\]”])/u', '/([(\[“]) /u'], ['$1', '$1'], $text));
    }
}
