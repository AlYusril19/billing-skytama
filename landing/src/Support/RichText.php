<?php

namespace Landing\Support;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\HtmlString;

/**
 * Konten kaya (HTML dari editor TinyMCE) untuk landing page.
 *
 * - clean(): sanitasi whitelist dengan HTMLPurifier — dipanggil saat menyimpan
 *   (FormRequest) DAN saat menampilkan (render), jadi data lama/impor pun aman.
 *   Tag/atribut di luar daftar dibuang; script, style, iframe, on*="...",
 *   dan URL javascript:/data: tidak pernah lolos.
 * - Konten lama berupa teks biasa (tanpa tag) tetap didukung: ditampilkan
 *   sebagai paragraf dengan escaping penuh.
 */
final class RichText
{
    /** Tag & atribut yang diizinkan (format HTMLPurifier). */
    public const ALLOWED = 'p[style],br,h2[style],h3[style],h4[style],strong,b,em,i,u,s,sub,sup,'
        .'blockquote,ul,ol[start],li,hr,a[href|title|target|rel],img[src|alt|width|height|title],'
        .'table[style],thead,tbody,tr,th[colspan|rowspan|style],td[colspan|rowspan|style],caption,span[style]';

    private static ?HTMLPurifier $purifier = null;

    /** Nama elemen HTML yang menandai teks sebagai HTML (termasuk yang berbahaya, agar ikut disanitasi). */
    private const HTML_TAGS = 'p|br|hr|div|span|h[1-6]|strong|b|em|i|u|s|strike|del|ins|sub|sup|small|mark|blockquote|pre|code|'
        .'ul|ol|li|dl|dt|dd|a|img|picture|source|figure|figcaption|table|thead|tbody|tfoot|tr|th|td|caption|col|colgroup|'
        .'script|style|iframe|frame|frameset|object|embed|applet|svg|math|form|input|button|select|textarea|link|meta|base|'
        .'video|audio|canvas|template|details|summary|section|article|header|footer|nav|main|aside|html|head|body|font|center|marquee';

    /**
     * Ada tag HTML di teks? Teks biasa lama (mis. "harga <promo>") tidak dianggap HTML,
     * sehingga tetap tampil utuh dengan escaping penuh.
     */
    public static function isHtml(?string $value): bool
    {
        return $value !== null
            && preg_match('#<\s*/?\s*('.self::HTML_TAGS.')(\s|/|>)#i', $value) === 1;
    }

    /** Sanitasi untuk disimpan. Teks biasa dibiarkan apa adanya (di-escape saat tampil). */
    public static function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! self::isHtml($value)) {
            return trim($value) === '' ? null : $value;
        }

        $html = trim(self::purifier()->purify($value));

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") === ''
            && ! str_contains($html, '<img') ? null : $html;
    }

    /** HTML aman untuk Blade ({{ }} tidak meng-escape HtmlString). */
    public static function render(?string $value): HtmlString
    {
        if (blank($value)) {
            return new HtmlString('');
        }
        if (self::isHtml($value)) {
            return new HtmlString((string) self::clean($value));
        }

        $paragraphs = array_filter(array_map('trim', preg_split('/\R{2,}/', $value)));

        return new HtmlString(implode("\n", array_map(fn ($p) => '<p>'.nl2br(e($p), false).'</p>', $paragraphs)));
    }

    /**
     * Isi awal editor (string biasa, di-escape lagi oleh Blade di dalam textarea).
     * Teks lama tanpa tag diubah jadi paragraf <p> agar pemisahan paragrafnya tidak hilang.
     */
    public static function forEditor(?string $value): string
    {
        return (string) self::render($value);
    }

    /** Teks polos (untuk ringkasan, meta description, API "paragraphs"). */
    public static function plainText(?string $value): string
    {
        if (blank($value)) {
            return '';
        }
        $text = self::isHtml($value)
            ? strip_tags((string) preg_replace('#<(br|/p|/h[1-6]|/li|/blockquote|/tr)\b[^>]*>#i', "$0\n\n", self::purifier()->purify($value)))
            : $value;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t]+/', ' ', str_replace("\u{00A0}", ' ', $text)));
    }

    /** @return list<string> paragraf teks polos */
    public static function paragraphs(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', self::plainText($value)))));
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier) {
            return self::$purifier;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $config->set('HTML.Allowed', self::ALLOWED);
        $config->set('CSS.AllowedProperties', ['text-align', 'width', 'height', 'border-collapse']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('AutoFormat.RemoveEmpty.RemoveNbsp', true);

        $cache = storage_path('framework/cache/htmlpurifier');
        if (is_dir($cache) || @mkdir($cache, 0775, true)) {
            $config->set('Cache.SerializerPath', $cache);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }

        return self::$purifier = new HTMLPurifier($config);
    }
}
