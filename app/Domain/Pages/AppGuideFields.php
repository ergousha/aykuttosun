<?php

declare(strict_types=1);

namespace App\Domain\Pages;

/**
 * Uygulama kurulum rehberi alanları (İG §4.8, eski uygulama/index.html): "Tek dokunuşla yükle" kartı, uygulama
 * olarak açıkken görünen not, iPhone/iPad – Android – Bilgisayar sekmeleri (adımlar panelde tekrarlayıcıyla
 * düzenlenir), "Neden ekleyeyim?" notu ve paylaş düğmesi. Sekme anahtarları site.js kancalarına bağlıdır
 * (data-os-tab="ios|android|desktop", K-B3-01) ve değişmez.
 */
final readonly class AppGuideFields implements PageFields
{
    /** @var list<string> */
    public const array PLATFORMS = ['ios', 'android', 'desktop'];

    /** @var array<string, AppGuidePlatform> */
    public array $platforms;

    /**
     * @param  array<string, AppGuidePlatform>  $platforms
     */
    public function __construct(
        public string $installTitle = '',
        public string $installText = '',
        public string $installButton = '',
        public string $standaloneNote = '',
        array $platforms = [],
        public string $whyTitle = '',
        public string $whyText = '',
        public string $shareLabel = '',
    ) {
        $ordered = [];

        foreach (self::PLATFORMS as $key) {
            $ordered[$key] = $platforms[$key] ?? new AppGuidePlatform($key);
        }

        $this->platforms = $ordered;
    }

    /**
     * @param  array<mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        $platforms = FieldValues::map($values, 'platforms');

        return new self(
            installTitle: FieldValues::text($values, 'install_title'),
            installText: FieldValues::text($values, 'install_text'),
            installButton: FieldValues::text($values, 'install_button'),
            standaloneNote: FieldValues::text($values, 'standalone_note'),
            platforms: array_combine(self::PLATFORMS, array_map(
                static fn (string $key): AppGuidePlatform => AppGuidePlatform::fromArray($key, FieldValues::map($platforms, $key)),
                self::PLATFORMS,
            )),
            whyTitle: FieldValues::text($values, 'why_title'),
            whyText: FieldValues::text($values, 'why_text'),
            shareLabel: FieldValues::text($values, 'share_label'),
        );
    }

    /**
     * Eski sitedeki metinler (legacy assets/app.js P.uygulama, birebir).
     */
    public static function legacy(): self
    {
        return new self(
            installTitle: 'Tek dokunuşla yükle',
            installText: 'Tarayıcınız doğrudan kurulumu destekliyor.',
            installButton: 'Uygulamayı Yükle',
            standaloneNote: 'Aykut Tosun şu anda uygulama olarak açık.',
            platforms: [
                'ios' => new AppGuidePlatform('ios', 'iPhone / iPad', 'iPhone ve iPad (Safari)', [
                    'Bu sayfayı **Safari** ile açın (Chrome’da da iOS 16.4+ ile aynı adımlar geçerlidir).',
                    'Alttaki [[{ios-share}Paylaş]] düğmesine dokunun.',
                    'Listeyi aşağı kaydırıp [[{plus-square}Ana Ekrana Ekle]] seçeneğine dokunun.',
                    'İsim olarak **Aykut Tosun** görünecek; sağ üstteki **Ekle**’ye dokunun.',
                    'Ana ekranınızdaki Aykut Tosun logosuna dokunarak uygulamayı açın.',
                ]),
                'android' => new AppGuidePlatform('android', 'Android', 'Android (Chrome)', [
                    'Bu sayfayı **Chrome** ile açın.',
                    'Yukarıda **“Uygulamayı Yükle”** düğmesi görünüyorsa dokunun — işlem tamam.',
                    'Görünmüyorsa sağ üstteki [[{dots}]] menüsüne dokunun.',
                    '[[Uygulamayı yükle]] ya da [[Ana ekrana ekle]] seçeneğini seçin ve onaylayın.',
                    'Samsung Internet’te: menü → **Sayfayı ekle** → **Ana ekran**.',
                ]),
                'desktop' => new AppGuidePlatform('desktop', 'Bilgisayar', 'Bilgisayar (Chrome / Edge)', [
                    'Adres çubuğunun sağındaki [[{download}Yükle]] simgesine tıklayın.',
                    'Ya da menüden **Uygulamaları yönet → Bu siteyi uygulama olarak yükle**’yi seçin.',
                    'Telefonunuza eklemek için aşağıdaki QR kodu telefon kameranızla okutun.',
                ]),
            ],
            whyTitle: 'Neden ekleyeyim?',
            whyText: 'Tam ekran, adres çubuğu olmadan açılır; daha önce açtığınız yazı, şiir ve sözler internet olmadan da okunabilir; ana ekranda simgesiyle her an elinizin altında olur.',
            shareLabel: 'Bu bağlantıyı paylaş',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'install_title' => $this->installTitle,
            'install_text' => $this->installText,
            'install_button' => $this->installButton,
            'standalone_note' => $this->standaloneNote,
            'platforms' => array_map(static fn (AppGuidePlatform $platform): array => $platform->toArray(), $this->platforms),
            'why_title' => $this->whyTitle,
            'why_text' => $this->whyText,
            'share_label' => $this->shareLabel,
        ];
    }

    public function plainText(): string
    {
        return FieldValues::join([
            $this->installTitle,
            $this->installText,
            $this->installButton,
            $this->standaloneNote,
            ...array_values(array_map(static fn (AppGuidePlatform $platform): string => $platform->plainText(), $this->platforms)),
            $this->whyTitle,
            $this->whyText,
            $this->shareLabel,
        ]);
    }
}
