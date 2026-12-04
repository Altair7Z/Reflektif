<?php

namespace App\Support;

use Illuminate\Support\Str;

class AiOutputFormatter
{
    /**
     * Mengonversi respons teks/Markdown AI menjadi HTML WYSIWYG yang aman dirender.
     */
    public static function toSafeHtml(?string $raw): string
    {
        $normalized = trim(str_replace(["\r\n", "\r"], "\n", (string) $raw));
        if ($normalized === '') {
            return '';
        }

        $html = Str::markdown($normalized, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => [
                'soft_break' => "<br>\n",
            ],
        ]);

        // Pastikan tautan yang dihasilkan tetap aman saat dibuka pengguna
        $html = preg_replace_callback(
            '/<a\b([^>]*)>/i',
            static function (array $matches): string {
                $attrs = $matches[1];
                if (! preg_match('/\brel\s*=/i', $attrs)) {
                    $attrs .= ' rel="noopener noreferrer nofollow"';
                }

                return '<a'.$attrs.'>';
            },
            $html
        ) ?? $html;

        return trim($html);
    }

    /**
     * Mengambil ringkasan teks polos satu baris untuk header dropdown riwayat AI.
     */
    public static function preview(?string $raw, int $limit = 90): string
    {
        $plain = trim(preg_replace('/\s+/', ' ', strip_tags(self::toSafeHtml($raw))) ?? '');

        return Str::limit($plain, $limit);
    }
}
