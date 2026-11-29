<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Zoom katılım bilgileri (İG §4.7.1). Yalnızca panelde ve WhatsApp gönderiminde (şablon doldurucu, D2) kullanılır;
 * hiçbir herkese açık yanıta girmez (TG-APP-14). App\Models\Event::zoomAccess() verir; veritabanında şifrelidir
 * (TG-CFG-09). Hata ayıklama çıktısında ve var_dump'ta değerler gizlenir.
 */
final readonly class ZoomAccess
{
    public function __construct(
        public string $url,
        public ?string $meetingId = null,
        public ?string $passcode = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['url' => '[gizli]', 'meetingId' => '[gizli]', 'passcode' => '[gizli]'];
    }
}
