<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\Settings\Settings;
use App\Domain\Site\SiteIcon;
use App\Support\Site\LinkUrl;
use App\Support\Site\SiteShell;

/**
 * Ana sayfa vitrininin ayarları (C1, İG §4.1): karşılama özdeyişi (site ayarlarıyla ORTAK anahtarlar
 * site.motto / footer.motto_signature: aynı söz sayfa altında da görünür), yönlendirme düğmeleri ve kardeş site
 * (Tefekkür Denizi İrfân Okulu) tanıtım kutusu. Okuma Köşesi öne çıkarmaları home_featured_items tablosundadır.
 * Değer yoksa eski sitenin metinleri kullanılır (DEFAULT_*). Panel: App\Filament\Pages\HomeShowcaseSettings.
 */
final readonly class HomeShowcase
{
    public const string CTAS = 'home.ctas';

    public const string PARTNER = 'home.partner';

    public const int MAX_CTAS = 3;

    public const array STYLES = ['gold' => 'Altın (vurgulu)', 'plain' => 'Sade'];

    /** @var list<array{label: string, url: string, icon: string|null, style: string}> */
    public const array DEFAULT_CTAS = [
        ['label' => 'Sohbetleri İzle', 'url' => '/sohbetler', 'icon' => 'play-triangle', 'style' => 'gold'],
        ['label' => 'Aykut Tosun', 'url' => '/aykut-tosun', 'icon' => null, 'style' => 'plain'],
    ];

    /** @var array{visible: bool, eyebrow: string, title: string, text: string, url: string, button: string} */
    public const array DEFAULT_PARTNER = [
        'visible' => true,
        'eyebrow' => 'Kardeş Site',
        'title' => 'Tefekkür Denizi İrfân Okulu',
        'text' => 'Aykut Tosun’un kurucusu olduğu, Kur’ân-ı Kerîm ve sahih sünnet ekseninde tasavvuf, irfan ve ahlak eğitimleri sunan ilim ve tefekkür merkezi.',
        'url' => 'https://www.tefekkurdenizi.com/',
        'button' => 'tefekkurdenizi.com’u ziyaret et',
    ];

    public function __construct(private Settings $settings) {}

    public function motto(): string
    {
        return $this->string(SiteShell::MOTTO, SiteShell::DEFAULTS[SiteShell::MOTTO]);
    }

    public function mottoSignature(): string
    {
        return $this->string(SiteShell::MOTTO_SIGNATURE, SiteShell::DEFAULTS[SiteShell::MOTTO_SIGNATURE]);
    }

    /**
     * Güvenli adresli düğmeler (LinkUrl izin listesi; şablon çizmeden önce yeniden denetlenir).
     *
     * @return list<array{label: string, url: string, icon: SiteIcon|null, gold: bool}>
     */
    public function ctas(): array
    {
        $stored = $this->settings->has(self::CTAS) ? $this->settings->array(self::CTAS) : self::DEFAULT_CTAS;
        $ctas = [];

        foreach (self::normalizeCtas($stored) as $cta) {
            $ctas[] = [
                'label' => $cta['label'],
                'url' => $cta['url'],
                'icon' => $cta['icon'] === null ? null : SiteIcon::tryFrom($cta['icon']),
                'gold' => $cta['style'] === 'gold',
            ];
        }

        return $ctas;
    }

    /**
     * Panel formunun ham değeri.
     *
     * @return list<array{label: string, url: string, icon: string|null, style: string}>
     */
    public function storedCtas(): array
    {
        return self::normalizeCtas($this->settings->has(self::CTAS) ? $this->settings->array(self::CTAS) : self::DEFAULT_CTAS);
    }

    /**
     * @return array{visible: bool, eyebrow: string, title: string, text: string, url: string, button: string}
     */
    public function partner(): array
    {
        $stored = $this->settings->array(self::PARTNER);
        $partner = self::DEFAULT_PARTNER;

        foreach (['eyebrow', 'title', 'text', 'url', 'button'] as $key) {
            if (is_string($stored[$key] ?? null)) {
                $partner[$key] = trim($stored[$key]);
            }
        }

        if (is_bool($stored['visible'] ?? null)) {
            $partner['visible'] = $stored['visible'];
        }

        if (! LinkUrl::isSafe($partner['url']) || $partner['title'] === '') {
            $partner['visible'] = false;
        }

        return $partner;
    }

    /**
     * @param  array<array-key, mixed>  $items
     * @return list<array{label: string, url: string, icon: string|null, style: string}>
     */
    public static function normalizeCtas(array $items): array
    {
        $ctas = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = is_string($item['label'] ?? null) ? trim($item['label']) : '';
            $url = is_string($item['url'] ?? null) ? trim($item['url']) : '';
            $icon = is_string($item['icon'] ?? null) && SiteIcon::tryFrom($item['icon']) instanceof SiteIcon ? $item['icon'] : null;
            $style = ($item['style'] ?? null) === 'gold' ? 'gold' : 'plain';

            if ($label !== '' && LinkUrl::isSafe($url)) {
                $ctas[] = ['label' => $label, 'url' => $url, 'icon' => $icon, 'style' => $style];
            }
        }

        return array_slice($ctas, 0, self::MAX_CTAS);
    }

    private function string(string $key, string $default): string
    {
        $value = $this->settings->get($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }
}
