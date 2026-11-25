<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Bir mesajın iletim durumu (TG-APP-18: bekliyor, sırada, gönderildi, iletildi, okundu, hata; İG §4.7.5).
 *
 * - Bekliyor: kayıt var, kuyruğa verilmedi (zamanlanmış gönderimin anı gelmedi veya gönderim ayarlardan kapalıydı).
 * - Sırada: kuyruk işi bekliyor (yeniden deneme beklemesi dahil).
 * - Gönderildi: Meta kabul etti (wamid alındı) veya "sent" webhook'u geldi.
 * - İletildi / Okundu: Meta webhook'u.
 * - İletilemedi: kalıcı hata (hatalı numara, WhatsApp kullanmayan hat, rıza yok …) — neden kodu ve açıklamasıyla.
 *
 * Webhook geçişleri afterWebhook() ile: durum hiçbir zaman geri gitmez (sıra dışı gelen "sent", "delivered"ı
 * ezmez). "failed" yalnızca iletim kanıtı yokken uygulanır; iletim kanıtı ("delivered"/"read") her zaman kazanır.
 */
enum DeliveryStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Bekliyor',
            self::Queued => 'Sırada',
            self::Sent => 'Gönderildi',
            self::Delivered => 'İletildi',
            self::Read => 'Okundu',
            self::Failed => 'İletilemedi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Queued => 'warning',
            self::Sent => 'info',
            self::Delivered, self::Read => 'success',
            self::Failed => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Pending => 'heroicon-o-clock',
            self::Queued => 'heroicon-o-arrow-path',
            self::Sent => 'heroicon-o-paper-airplane',
            self::Delivered => 'heroicon-o-check',
            self::Read => 'heroicon-o-check-badge',
            self::Failed => 'heroicon-o-exclamation-triangle',
        };
    }

    /**
     * İlerleme sırası (Failed sırasızdır: -1).
     */
    public function rank(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Queued => 1,
            self::Sent => 2,
            self::Delivered => 3,
            self::Read => 4,
            self::Failed => -1,
        };
    }

    /**
     * Meta'ya ulaştı mı (gönderildi, iletildi, okundu)? "Gönderilmeyenlere gönder" bu kişileri atlar.
     */
    public function reachedMeta(): bool
    {
        return $this->rank() >= self::Sent->rank();
    }

    /**
     * Kişiye ulaştığı kesin mi (iletildi, okundu)? Etkinlik özetindeki "iletilen" sayısı.
     */
    public function isDelivered(): bool
    {
        return $this === self::Delivered || $this === self::Read;
    }

    /**
     * Sonucu henüz belli olmayan (panel kendini kısa süre yeniler).
     */
    public function isInFlight(): bool
    {
        return $this === self::Queued || $this === self::Sent;
    }

    /**
     * Webhook'taki durum adı ("sent", "delivered", "read", "failed"); bilinmeyen değer (ör. "deleted") null.
     */
    public static function fromWebhook(string $status): ?self
    {
        return match (strtolower($status)) {
            'sent' => self::Sent,
            'delivered' => self::Delivered,
            'read' => self::Read,
            'failed' => self::Failed,
            default => null,
        };
    }

    /**
     * Webhook durumu uygulandıktan sonraki durum. Geri gidilmez; aynı durum değişmez.
     *
     *   Sent ← Pending/Queued          Delivered ← Pending/Queued/Sent/Failed      Read ← Delivered dahil hepsi
     *   Failed ← Pending/Queued/Sent   (iletildi/okundu bir mesaj sonradan "iletilemedi" olmaz)
     */
    public function afterWebhook(self $incoming): self
    {
        if ($incoming === self::Failed) {
            return $this->isDelivered() ? $this : self::Failed;
        }

        if ($this === self::Failed) {
            return $incoming->isDelivered() ? $incoming : $this;
        }

        return $incoming->rank() > $this->rank() ? $incoming : $this;
    }

    /**
     * Filament süzgeci: [değer => etiket].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
