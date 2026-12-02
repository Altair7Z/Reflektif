<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Str;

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

    /**
     * Elemen berbahaya yang dibuang seluruhnya beserta isinya.
     *
     * @var array<int, string>
     */
    private const array STRIP_WITH_CONTENT = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'math',
        'noscript',
        'template',
        'link',
        'meta',
        'form',
        'input',
        'textarea',
        'select',
        'button',
        'img',
        'video',
        'audio',
    ];

    /**
     * Membersihkan input konten jurnal: mempertahankan teks polos apa adanya,
     * serta mensterilkan HTML agar hanya menyimpan tag pemformatan aman tanpa atribut/script.
     */
    public static function sanitize(?string $raw): string
    {
        $rawText = (string) $raw;
        $trimmed = trim($rawText);

        if ($trimmed === '') {
            return '';
        }

        // Jika tidak ada pola tag HTML sama sekali, pertahankan teks polos apa adanya
        if (! preg_match('/<[a-zA-Z\/!][^>]*>/', $rawText)) {
            return $trimmed;
        }

        $previousErrorState = libxml_use_internal_errors(true);

        try {
            $source = new DOMDocument('1.0', 'UTF-8');
            $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'.$rawText.'</body></html>';
            $source->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);

            $output = new DOMDocument('1.0', 'UTF-8');
            $outRoot = $output->createElement('div');
            $output->appendChild($outRoot);

            $body = $source->getElementsByTagName('body')->item(0);
            if ($body !== null) {
                self::appendSanitizedChildren($body, $outRoot, $output);
            }

            $cleanHtml = '';
            foreach ($outRoot->childNodes as $child) {
                $cleanHtml .= (string) $output->saveHTML($child);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorState);
        }

        $cleanHtml = trim($cleanHtml);
        if (self::toPlainText($cleanHtml) === '') {
            return '';
        }

        return $cleanHtml;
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
     * Mengonversi konten tersimpan menjadi HTML awal untuk editor WYSIWYG.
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
        $paragraphs = array_map(function (string $line): string {
            return trim($line) === '' ? '<p><br></p>' : '<p>'.e($line).'</p>';
        }, $lines);

        return implode('', $paragraphs);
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

        $withBreaks = preg_replace(
            '/<\/(?:p|div|h[1-6]|li|blockquote)>|<br\s*\/?>/i',
            "\n",
            $text
        ) ?? $text;

        $stripped = strip_tags($withBreaks);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = str_replace("\u{00A0}", ' ', $decoded);
        $normalized = preg_replace("/\n{3,}/", "\n\n", $normalized) ?? $normalized;

        return trim($normalized);
    }

    /**
     * Ringkasan singkat bebas tag HTML untuk kartu daftar & modal pratinjau.
     */
    public static function excerpt(?string $stored, int $limit = 140): string
    {
        $plain = self::toPlainText($stored);
        $flat = preg_replace('/\s+/u', ' ', $plain) ?? $plain;

        return Str::limit(trim($flat), $limit);
    }

    private static function appendSanitizedChildren(DOMNode $sourceParent, DOMNode $targetParent, DOMDocument $output): void
    {
        foreach ($sourceParent->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $targetParent->appendChild($output->createTextNode((string) $child->nodeValue));

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::STRIP_WITH_CONTENT, true)) {
                continue;
            }

            // Browser contenteditable kerap menghasilkan <div> saat menekan Enter; normalkan ke <p> bila tidak membungkus block lain
            if ($tag === 'div') {
                if (self::containsBlockChild($child)) {
                    self::appendSanitizedChildren($child, $targetParent, $output);
                } else {
                    $p = $output->createElement('p');
                    self::appendSanitizedChildren($child, $p, $output);
                    if ($p->hasChildNodes()) {
                        $targetParent->appendChild($p);
                    }
                }

                continue;
            }

            if ($tag === 'span') {
                $wrapperTags = self::semanticTagsFromStyle($child->getAttribute('style'));
                if ($wrapperTags === []) {
                    self::appendSanitizedChildren($child, $targetParent, $output);
                } else {
                    $outer = $output->createElement($wrapperTags[0]);
                    $innerMost = $outer;
                    for ($i = 1, $count = count($wrapperTags); $i < $count; $i++) {
                        $next = $output->createElement($wrapperTags[$i]);
                        $innerMost->appendChild($next);
                        $innerMost = $next;
                    }
                    self::appendSanitizedChildren($child, $innerMost, $output);
                    if ($innerMost->hasChildNodes()) {
                        $targetParent->appendChild($outer);
                    }
                }

                continue;
            }

            if (in_array($tag, self::ALLOWED_TAGS, true)) {
                $cleanElement = $output->createElement($tag);
                if ($tag !== 'br') {
                    self::appendSanitizedChildren($child, $cleanElement, $output);
                }
                if ($tag === 'br' || $cleanElement->hasChildNodes()) {
                    $targetParent->appendChild($cleanElement);
                }

                continue;
            }

            // Elemen lain yang tidak berisiko dibuang tag-nya sambil menyelamatkan teks/isi aman di dalamnya
            self::appendSanitizedChildren($child, $targetParent, $output);
        }
    }

    private static function containsBlockChild(DOMElement $element): bool
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->nodeName), ['p', 'div', 'h1', 'h2', 'h3', 'ul', 'ol', 'blockquote'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private static function semanticTagsFromStyle(string $style): array
    {
        $normalized = strtolower($style);
        $tags = [];

        if (preg_match('/font-weight\s*:\s*(?:bold|[6-9]00)/', $normalized)) {
            $tags[] = 'b';
        }
        if (preg_match('/font-style\s*:\s*italic/', $normalized)) {
            $tags[] = 'i';
        }
        if (preg_match('/text-decoration[^;]*underline/', $normalized)) {
            $tags[] = 'u';
        }
        if (preg_match('/text-decoration[^;]*line-through/', $normalized)) {
            $tags[] = 's';
        }

        return $tags;
    }
}
