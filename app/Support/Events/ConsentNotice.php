<?php

declare(strict_types=1);

namespace App\Support\Events;

/**
 * Formda gösterilen açık rıza onay kutusu (TG-SEC-14, TG-SEC-15): geçerli onay metni sürümü ve aydınlatma metni
 * sayfasının adresi. Form, kişinin gördüğü sürümü gizli alanla geri gönderir; kayıtta bu sürüm yazılır.
 */
final readonly class ConsentNotice
{
    /** Onay metninde bağlantıya dönüştürülen ifade. */
    public const string PRIVACY_PHRASE = 'Aydınlatma Metni';

    public function __construct(
        public string $version,
        public string $text,
        public string $privacyUrl,
    ) {}

    /**
     * Onay metni HTML'i: metin kaçışlanır, ilk "Aydınlatma Metni" ifadesi aydınlatma sayfasına bağlantı olur (yoksa
     * metnin sonuna bağlantı eklenir). Bağlantı yeni sekmede açılır (form doldurulurken kaybolmasın).
     */
    public function html(): string
    {
        $text = e($this->text);
        $link = '<a href="'.e($this->privacyUrl).'" target="_blank" rel="noopener" data-test="aydinlatma-metni-baglantisi">';
        $position = mb_strpos($text, self::PRIVACY_PHRASE);

        if ($position === false) {
            return $text.' ('.$link.self::PRIVACY_PHRASE.'</a>)';
        }

        return mb_substr($text, 0, $position).$link.self::PRIVACY_PHRASE.'</a>'.mb_substr($text, $position + mb_strlen(self::PRIVACY_PHRASE));
    }
}
