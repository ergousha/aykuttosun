<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

/**
 * Satır içi biçim: önce her şey kaçışlanır, sonra yalnızca **kalın** ve *italik* işaretleri (eski
 * sitedeki inline() ile aynı düzenli ifadeler) etikete çevrilir. Kullanıcı HTML'i asla geçmez.
 */
final class InlineMarkup
{
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    public static function render(string $text): string
    {
        $html = (string) preg_replace('/\*\*([^*]+?)\*\*/u', '<strong>$1</strong>', self::escape($text));

        return (string) preg_replace('/(^|[^*])\*([^*\s][^*]*?)\*(?!\*)/u', '$1<em>$2</em>', $html);
    }

    /**
     * Biçim işaretleri ve dipnot göndermeleri atılmış düz metin.
     */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace('/\*\*([^*]+?)\*\*/u', '$1', $text);
        $text = (string) preg_replace('/(^|[^*])\*([^*\s][^*]*?)\*(?!\*)/u', '$1$2', $text);

        return (string) preg_replace('/\[\d{1,3}\]/', '', $text);
    }
}
