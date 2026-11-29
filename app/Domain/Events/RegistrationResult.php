<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Ziyaretçinin katılım talebi formunu göndermesinin sonucu (İG §4.7.2, TG-APP-15; docs/kararlar.md K-D1-03).
 * App\Support\Events\VisitorRegistrar üretir; denetleyici sonuca göre başarı sayfasına yönlendirir ya da formu
 * iletiyle yeniden gösterir.
 *
 * Engellenen numaranın talebi ve bal küpü dolu (bot) gönderim ziyaretçiye "alındı" (Received) görünür: kişi
 * engellendiğini, bot da yakalandığını öğrenmez. Engellenen numaranın kaydı panelde "Reddedildi" durumundadır.
 */
enum RegistrationResult: string
{
    /** Kayıt açıldı, Onay Bekliyor (veya engelli numara: Reddedildi; ya da bal küpü: kayıt yok). */
    case Received = 'received';

    /** Otomatik onaylı etkinlikte yer vardı: Onaylandı. */
    case Approved = 'approved';

    /** Otomatik onaylı etkinlikte yer kalmamıştı (eşzamanlı başvuru): Yedek Liste. */
    case Waitlisted = 'waitlisted';

    /** Aynı numarayla bu etkinliğe daha önce başvurulmuş (TG-DB-07); yeni kayıt açılmadı. */
    case Duplicate = 'duplicate';

    /** Form o arada kapandı (kontenjan, son başvuru, iptal …); neden etkinliğin RegistrationClosure'ındadır. */
    case Closed = 'closed';

    /** Bot doğrulaması (Cloudflare Turnstile) geçmedi. */
    case BotCheckFailed = 'bot_check_failed';

    /** Form açıldıktan sonra onay metninin yeni sürümü yayımlandı; ziyaretçi güncel metni görüp yeniden onaylamalı. */
    case ConsentOutdated = 'consent_outdated';

    /**
     * Talep kaydedildi (ziyaretçi açısından başarılı) mı?
     */
    public function isSuccessful(): bool
    {
        return in_array($this, [self::Received, self::Approved, self::Waitlisted], true);
    }

    /**
     * Başarı sayfasının başlığı.
     */
    public function title(): string
    {
        return match ($this) {
            self::Approved => 'Katılım talebiniz alınmıştır ve onaylanmıştır.',
            self::Waitlisted => 'Katılım talebiniz alınmıştır; yedek listedesiniz.',
            default => 'Katılım talebiniz alınmıştır.',
        };
    }

    /**
     * Ziyaretçiye gösterilen açıklama (İG §4.7.2 "Başvuru Alındı Bilgilendirmesi"). Zoom bağlantısı ve şifresi
     * hiçbir zaman ekranda değil, onaydan sonra WhatsApp mesajıyla gider.
     */
    public function message(EventMedium $medium): string
    {
        $delivery = $medium->hasPrivateJoinDetails()
            ? 'Zoom bağlantısı etkinlik öncesinde WhatsApp üzerinden size iletilecektir.'
            : 'etkinlikle ilgili bilgilendirme WhatsApp üzerinden size iletilecektir.';

        return match ($this) {
            self::Approved => 'Talebiniz onaylandı; '.$delivery,
            self::Waitlisted => 'Kontenjan dolduğu için yedek listeye alındınız. Yer açılır ve talebiniz onaylanırsa '.$delivery,
            // App\Models\EventRegistration::DUPLICATE_MESSAGE ile aynı (test eder).
            self::Duplicate => 'Bu etkinlik için katılım talebiniz zaten alınmıştır.',
            self::Closed => 'Bu etkinlik için başvurular şu an alınmıyor.',
            self::BotCheckFailed => 'Güvenlik doğrulaması tamamlanamadı. Lütfen doğrulamayı yeniden yapıp formu tekrar gönderin.',
            self::ConsentOutdated => 'Onay metni güncellendi. Lütfen güncel metni okuyup onay kutusunu yeniden işaretleyin.',
            self::Received => 'Talebiniz onaylandığında '.$delivery,
        };
    }
}
