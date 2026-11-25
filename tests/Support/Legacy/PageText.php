<?php

declare(strict_types=1);

namespace Tests\Support\Legacy;

use App\Domain\Legacy\FormatProfile;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Sayfa metni karşılaştırması (eski sitenin HTML'i ile yeni sayfa; sadakat testi): seçilen öğelerin görünen metni,
 * satır sonları (<br>, ham satır sonu) ve boşluklar sadeleştirilmiş, liste işareti "•" atılmış olarak.
 */
final class PageText
{
    /**
     * @return list<string> XPath'e uyan her öğenin metni
     */
    public static function texts(string $html, string $xpath): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (iterator_to_array($document->getElementsByTagName('br')) as $br) {
            $br->parentNode?->replaceChild($document->createTextNode("\n"), $br);
        }

        $texts = [];
        $nodes = (new DOMXPath($document))->query($xpath);

        foreach ($nodes === false ? [] : $nodes as $node) {
            if ($node instanceof DOMNode) {
                $texts[] = self::normalize(self::text($node));
            }
        }

        return $texts;
    }

    public static function normalize(string $text): string
    {
        return FormatProfile::normalize(str_replace('•', ' ', $text));
    }

    /**
     * Blok öğeler arasına boşluk koyarak metin (textContent "</p><p>" sınırında kelimeleri birleştirirdi).
     */
    private static function text(DOMNode $node): string
    {
        if (! $node instanceof DOMElement) {
            return $node->textContent;
        }

        if (in_array(strtolower($node->tagName), ['script', 'style', 'svg', 'button', 'template'], true)) {
            return '';
        }

        $text = '';

        foreach ($node->childNodes as $child) {
            $text .= self::text($child);
        }

        return in_array(strtolower($node->tagName), ['p', 'div', 'li', 'h1', 'h2', 'h3', 'blockquote', 'cite', 'figure', 'section', 'ul', 'ol', 'span'], true) ? ' '.$text.' ' : $text;
    }

    public static function hasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' ".$class." ')";
    }
}
