<?php

declare(strict_types=1);

namespace App\Domain\Poetry;

/**
 * Şiirin ziyaretçi işaretlemesi (eski assets/app.js reader(…, poem=true) ile aynı): her kıta bir <p>, kıtanın
 * mısraları <p> içinde satır sonuyla ayrılır (site.css `.prose.poem p { white-space: pre-line }`). İmza eski
 * sitede gövdenin son kıtasıydı; aynı biçimde son <p> olarak eklenir. Tüm metin kaçışlanır; sarmalayıcı
 * (<div class="prose poem">) şablona aittir (K-A2-08).
 */
final class PoemRenderer
{
    public static function render(PoemText $poem, ?PoemText $signature = null): string
    {
        $stanzas = $signature instanceof PoemText ? $poem->append($signature)->stanzas : $poem->stanzas;
        $html = '';

        foreach ($stanzas as $lines) {
            $html .= '<p>'.self::escape(implode("\n", $lines)).'</p>';
        }

        return $html;
    }

    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
