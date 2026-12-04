<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Doğrulanmış üyenin Tevhidhâne etkinliğine başvurmasının sonucu (#65, TG-APP-15).
 */
enum RegistrationResult: string
{
    /** Kayıt açıldı, Onay Bekliyor. */
    case Received = 'received';

    /** Otomatik onaylı etkinlikte başvuru hemen onaylandı. */
    case Approved = 'approved';

    /** Üye bu etkinliğe daha önce başvurmuş (TG-DB-07); yeni kayıt açılmadı. */
    case Duplicate = 'duplicate';

    /** Başvuru penceresi kapalı (son başvuru geçti, henüz açılmadı, iptal vb.). */
    case Closed = 'closed';

    /** Üye pasif veya e-posta adresi engellenenler listesinde. */
    case Blocked = 'blocked';

    /**
     * Talep kaydedildi (üye açısından başarılı) mı?
     */
    public function isSuccessful(): bool
    {
        return in_array($this, [self::Received, self::Approved], true);
    }

    /**
     * Üyeye gösterilen özet başlık.
     */
    public function title(): string
    {
        return match ($this) {
            self::Approved => 'Başvurunuz alındı ve onaylandı.',
            default => 'Başvurunuz alındı.',
        };
    }

    /**
     * Üyeye gösterilen açıklama. Ham Zoom bağlantısı ve şifresi hiçbir zaman yer almaz.
     */
    public function message(EventMedium $medium): string
    {
        $delivery = $medium->hasPrivateJoinDetails()
            ? 'katılım bilgilendirmesi e-posta ile tarafınıza iletilecektir.'
            : 'etkinlikle ilgili bilgilendirme e-posta ile tarafınıza iletilecektir.';

        return match ($this) {
            self::Approved => 'Başvurunuz onaylandı; '.$delivery,
            self::Duplicate => 'Bu etkinlik için katılım talebiniz zaten alınmıştır.',
            self::Closed => 'Bu etkinlik için başvurular şu an alınmıyor.',
            self::Blocked => 'Hesabınız şu an etkinlik başvurusu yapmaya uygun değildir.',
            self::Received => 'Başvurunuz inceleniyor; onaylandığında '.$delivery,
        };
    }
}
