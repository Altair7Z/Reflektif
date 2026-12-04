<?php

namespace App\Support;

use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class JournalContent
{
    /**
     * Tag HTML aman yang diizinkan untuk konten jurnal rich-text.
     *
     * @var array<int, string>
     */
    private const array ALLOWED_TAGS = [
        'p',
        'br',
        'b',
        'strong',
        'i',
        'em',
        'u',
        's',
        'del',
        'h1',
        'h2',
        'h3',
        'ul',
        'ol',
        'li',
        'blockquote',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    /**
     * Membersihkan input konten jurnal: mempertahankan teks polos apa adanya,
     * serta mensterilkan HTML lewat Symfony HtmlSanitizer agar bebas XSS & atribut berbahaya.
     */
    public static function sanitize(?string $raw): string
    {
        // Ubah non-breaking space bawaan editor WYSIWYG menjadi spasi normal agar kata membungkus sesuai batas lebar halaman
        $rawText = str_replace(["\u{00A0}", '&nbsp;'], ' ', (string) $raw);
        $trimmed = trim($rawText);

        if ($trimmed === '') {
            return '';
        }

        // Pertahankan teks polos tanpa tag HTML agar konten lama & plain text tidak berubah
        if (! preg_match('/<[a-zA-Z\/!][^>]*>/', $rawText)) {
            return $trimmed;
        }

        $prepared = self::normalizeQuillLists($rawText);
        $cleanHtml = trim(str_replace(["\u{00A0}", '&nbsp;'], ' ', self::sanitizer()->sanitize($prepared)));

        return self::toPlainText($cleanHtml) === '' ? '' : $cleanHtml;
    }

    /**
     * Mengembalikan HTML aman untuk dirender dengan { ! ! ... ! ! } pada halaman baca jurnal.
     */
    public static function toSafeHtml(?string $stored): string
    {
        $sanitized = self::sanitize($stored);
        if ($sanitized === '') {
            return '';
        }

        if (! preg_match('/<(?:p|br|b|strong|i|em|u|s|del|h[1-3]|ul|ol|li|blockquote)\b/i', $sanitized)) {
            return nl2br(e($sanitized), false);
        }

        return $sanitized;
    }

    /**
     * Mengonversi konten tersimpan menjadi HTML awal untuk editor Quill.
     */
    public static function toEditableHtml(?string $stored): string
    {
        $sanitized = self::sanitize($stored);
        if ($sanitized === '') {
            return '';
        }

        if (preg_match('/<(?:p|br|b|strong|i|em|u|s|del|h[1-3]|ul|ol|li|blockquote)\b/i', $sanitized)) {
            return $sanitized;
        }

        $lines = preg_split("/\r\n|\r|\n/", $sanitized) ?: [$sanitized];

        return implode('', array_map(
            static fn (string $line): string => trim($line) === '' ? '<p><br></p>' : '<p>'.e($line).'</p>',
            $lines
        ));
    }

    /**
     * Mengonversi konten HTML maupun teks polos menjadi teks bersih untuk AI & pratinjau.
     */
    public static function toPlainText(?string $stored): string
    {
        $text = (string) $stored;
        if (trim($text) === '') {
            return '';
        }

        $withBreaks = preg_replace('/<\/(?:p|div|h[1-6]|li|blockquote)>|<br\s*\/?>/i', "\n", $text) ?? $text;
        $decoded = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = str_replace("\u{00A0}", ' ', $decoded);

        return trim(preg_replace("/\n{3,}/", "\n\n", $normalized) ?? $normalized);
    }

    /**
     * Ringkasan singkat bebas tag HTML untuk kartu daftar & modal pratinjau.
     */
    public static function excerpt(?string $stored, int $limit = 140): string
    {
        $plain = self::toPlainText($stored);

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $plain) ?? $plain), $limit);
    }

    /**
     * Instance Symfony HtmlSanitizer reusable dengan whitelist tag pemformatan aman tanpa atribut.
     */
    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer !== null) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(100_000)
            ->blockElement('div')
            ->blockElement('span')
            ->blockElement('a');

        foreach (self::ALLOWED_TAGS as $tag) {
            $config = $config->allowElement($tag);
        }

        return self::$sanitizer = new HtmlSanitizer($config);
    }

    /**
     * Membuang marker UI Quill (span.ql-ui) dan menormalkan <ol><li data-list="bullet"> ke <ul> semantik.
     */
    private static function normalizeQuillLists(string $html): string
    {
        $cleaned = preg_replace('/<span\b[^>]*\bql-ui\b[^>]*>.*?<\/span>/is', '', $html) ?? $html;

        if (! str_contains($cleaned, 'data-list')) {
            return $cleaned;
        }

        return preg_replace_callback('/<ol\b[^>]*>(.*?)<\/ol>/is', static function (array $olMatch): string {
            if (! preg_match_all('/<li\b([^>]*)>(.*?)<\/li>/is', $olMatch[1], $items, PREG_SET_ORDER)) {
                return $olMatch[0];
            }

            $result = '';
            $currentTag = null;
            $buffer = '';

            foreach ($items as $item) {
                $tag = preg_match('/\bdata-list\s*=\s*["\']?bullet["\']?/i', $item[1]) ? 'ul' : 'ol';

                if ($currentTag !== null && $currentTag !== $tag) {
                    $result .= "<{$currentTag}>{$buffer}</{$currentTag}>";
                    $buffer = '';
                }

                $currentTag = $tag;
                $buffer .= '<li>'.$item[2].'</li>';
            }

            return $currentTag !== null ? $result."<{$currentTag}>{$buffer}</{$currentTag}>" : '';
        }, $cleaned) ?? $cleaned;
    }
}
