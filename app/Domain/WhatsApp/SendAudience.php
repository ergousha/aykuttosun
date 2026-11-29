<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Filament\Support\Contracts\HasLabel;

/**
 * Bir gönderimin alıcıları (İG §4.7.4–4.7.5). Alıcılar her zaman etkinliğin ONAYLI başvurularıdır ve gönderim anında
 * belirlenir (zamanlanmış gönderimde o an onaylı olanlar).
 *
 * - Onaylılar: bu türden mesajı henüz almamış tüm onaylılar ("Tüm Onaylılara Gönder"; daha önce alanlar atlanır).
 *   Bilinçli "herkese yeniden gönder" için resend=true.
 * - Gönderilmeyenler: aynı kural, adıyla ("Gönderilmeyenlere Gönder", sonradan onaylananlar için).
 * - İletilemeyenler: son denemesi "İletilemedi" olanlara yeni deneme grubu ("Yeniden Gönder").
 * - Seçilenler: listeden seçilen başvurular (onaylı olmayanlar atlanır).
 */
enum SendAudience: string implements HasLabel
{
    case Approved = 'approved';
    case Unsent = 'unsent';
    case Failed = 'failed';
    case Selected = 'selected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Approved => 'Tüm onaylılar',
            self::Unsent => 'Henüz gönderilmeyenler',
            self::Failed => 'İletilemeyenler',
            self::Selected => 'Seçilen katılımcılar',
        };
    }

    /**
     * Her alıcı için yeni deneme grubu açılır mı?
     */
    public function opensNewAttempt(bool $resend): bool
    {
        return $this === self::Failed || ($resend && ($this === self::Approved || $this === self::Selected));
    }
}
