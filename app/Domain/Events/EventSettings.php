<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Etkinlik ve katılımcı ayarlarının anahtarları ve varsayılanları (settings tablosu; settings('…')). Varsayılanları
 * Database\Seeders\Modules\EtkinlikSeeder setDefault() ile yazar (var olan değere dokunmaz).
 */
final class EventSettings
{
    /** Yeni etkinliğin onay biçimi (ApprovalMode değeri). */
    public const string DEFAULT_APPROVAL_MODE = 'events.default_approval_mode';

    /** Etkinlikten kaç dakika önce onaylılara otomatik hatırlatma e-postası gönderilir (0 = kapalı, #65). */
    public const string REMINDER_MINUTES = 'events.reminder_minutes';

    public const int DEFAULT_REMINDER_MINUTES = 60;

    /** Planlanmış etkinlik yokken "Yaklaşan etkinlikler" kartındaki metin (İG §4.7.1, eski sitenin metni). */
    public const string EMPTY_MESSAGE = 'events.empty_message';

    /** /etkinlikler/tevhidhane sayfasının altındaki bilgilendirme kartı metni (eski sitenin metni). */
    public const string INFO_TEXT = 'events.info_text';

    /** Başvuru/üyelik onay kutusunun bağlandığı aydınlatma metni sayfasının kısa adı (/sayfa/{slug}). */
    public const string PRIVACY_PAGE_SLUG = 'events.privacy_page_slug';

    /** Katılımcı verisinin anonimleştirileceği süre, ay (TG-SEC-15; SettingsSeeder'da zaten vardır). */
    public const string ANONYMIZE_AFTER_MONTHS = ParticipantRetention::SETTING;

    public const string LEGACY_EMPTY_MESSAGE = 'Şu an planlanmış etkinlik yok.';

    public const string LEGACY_INFO_TEXT = 'Sohbetlere katılmak için WhatsApp kanalımızdan bize ulaşarak grubumuza üye olabilir ve Zoom bağlantısına ulaşabilirsiniz. Duyurular sosyal medya hesaplarımızdan da paylaşılmaktadır.';

    public const string PRIVACY_PAGE_DEFAULT_SLUG = 'aydinlatma-metni';

    /** @var array<string, int|string> */
    public const array DEFAULTS = [
        self::DEFAULT_APPROVAL_MODE => 'manual',
        self::REMINDER_MINUTES => self::DEFAULT_REMINDER_MINUTES,
        self::EMPTY_MESSAGE => self::LEGACY_EMPTY_MESSAGE,
        self::INFO_TEXT => self::LEGACY_INFO_TEXT,
        self::PRIVACY_PAGE_SLUG => self::PRIVACY_PAGE_DEFAULT_SLUG,
        self::ANONYMIZE_AFTER_MONTHS => ParticipantRetention::DEFAULT_MONTHS,
    ];
}
