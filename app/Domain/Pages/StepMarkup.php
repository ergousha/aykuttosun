<?php

declare(strict_types=1);

namespace App\Domain\Pages;

use App\Domain\Blocks\InlineMarkup;
use App\Domain\Site\SiteIcon;

/**
 * Uygulama rehberi adımlarının küçük biçim dili (K-C7-05). Metnin tamamı önce kaçışlanır; ardından yalnızca:
 *
 *   **Safari**              → <b>Safari</b>
 *   [[Uygulamayı yükle]]    → <span class="kbd">Uygulamayı yükle</span>   (tuş/menü öğesi)
 *   [[{ios-share}Paylaş]]   → <span class="kbd"><svg …/>Paylaş</span>      ({…} App\Domain\Site\SiteIcon değeri)
 *
 * Bilinmeyen simge adı metin olarak kalır. Kullanıcı HTML'i hiçbir zaman geçmez (TG-SEC-08).
 */
final class StepMarkup
{
    private const string KEY = '/\[\[(.+?)\]\]/u';

    private const string BOLD = '/\*\*(.+?)\*\*/u';

    private const string ICON = '/^\{([a-z0-9-]+)\}/';

    public static function render(string $text): string
    {
        $html = (string) preg_replace(self::BOLD, '<b>$1</b>', InlineMarkup::escape($text));

        return (string) preg_replace_callback(self::KEY, static function (array $match): string {
            $inner = $match[1];
            $icon = '';

            if (preg_match(self::ICON, $inner, $name) === 1 && ($siteIcon = SiteIcon::tryFrom($name[1])) instanceof SiteIcon) {
                $icon = $siteIcon->svg();
                $inner = substr($inner, strlen($name[0]));
            }

            return '<span class="kbd">'.$icon.$inner.'</span>';
        }, $html);
    }

    /**
     * Biçim işaretleri atılmış düz metin (arama, açıklama).
     */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace(self::BOLD, '$1', $text);

        return (string) preg_replace_callback(self::KEY, static fn (array $match): string => (string) preg_replace(self::ICON, '', $match[1]), $text);
    }
}
