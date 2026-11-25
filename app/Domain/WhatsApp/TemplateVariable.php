<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Filament\Support\Contracts\HasLabel;

/**
 * Şablondaki {{1}}, {{2}} … yer tutucularına konan değerin kaynağı (İG §4.7.4: Adı Soyadı, Etkinlik Adı, Tarih ve
 * Saat, Zoom Katılım Bağlantısı, varsa Toplantı Şifresi ve Katılım Notu). Değerler her alıcı için gönderim anında
 * App\Support\WhatsApp\TemplateValues ile üretilir; Zoom bilgileri yalnızca Event::zoomAccess()'ten okunur.
 */
enum TemplateVariable: string implements HasLabel
{
    case ParticipantName = 'participant_name';
    case EventTitle = 'event_title';
    case EventDate = 'event_date';
    case EventTime = 'event_time';
    case EventPlace = 'event_place';
    case ZoomUrl = 'zoom_url';
    case ZoomMeetingId = 'zoom_meeting_id';
    case ZoomPasscode = 'zoom_passcode';
    case JoiningNote = 'joining_note';
    case CancellationNote = 'cancellation_note';

    /** Boş kalabilen değişkenin yerine yazılan değer (Meta boş parametreyi reddeder: hata 131008). */
    public const string EMPTY_VALUE = '—';

    public function getLabel(): string
    {
        return match ($this) {
            self::ParticipantName => 'Katılımcının adı soyadı',
            self::EventTitle => 'Etkinlik adı',
            self::EventDate => 'Etkinlik tarihi',
            self::EventTime => 'Etkinlik saati',
            self::EventPlace => 'Etkinlik yeri / mecrası',
            self::ZoomUrl => 'Zoom katılım bağlantısı',
            self::ZoomMeetingId => 'Zoom toplantı kimliği',
            self::ZoomPasscode => 'Zoom toplantı şifresi',
            self::JoiningNote => 'Katılım notu',
            self::CancellationNote => 'İptal açıklaması',
        };
    }

    /**
     * Önizleme ve şablon formu için örnek değer.
     */
    public function sample(): string
    {
        return match ($this) {
            self::ParticipantName => 'Ayşe Yılmaz',
            self::EventTitle => 'Kelâm-ı Kadîm Dersi',
            self::EventDate => '2 Aralık 2026 Çarşamba',
            self::EventTime => '21:00–22:30',
            self::EventPlace => 'Zoom',
            self::ZoomUrl => 'https://zoom.us/j/00000000000',
            self::ZoomMeetingId => '000 0000 0000',
            self::ZoomPasscode => 'ornek',
            self::JoiningNote => 'Derse 5 dakika önce katılınız.',
            self::CancellationNote => 'Ders bir sonraki haftaya ertelendi.',
        };
    }

    /**
     * Değeri yalnızca bu kişiye giden mesajda olabilecek gizli bilgi mi (TG-APP-14)?
     */
    public function isPrivate(): bool
    {
        return in_array($this, [self::ZoomUrl, self::ZoomMeetingId, self::ZoomPasscode, self::JoiningNote], true);
    }

    /**
     * Değeri olmayabilir (yoksa EMPTY_VALUE yazılır). Ad, etkinlik adı, tarih, saat ve Zoom bağlantısı zorunludur.
     */
    public function isOptional(): bool
    {
        return in_array($this, [self::ZoomMeetingId, self::ZoomPasscode, self::JoiningNote, self::CancellationNote, self::EventPlace], true);
    }

    /**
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
