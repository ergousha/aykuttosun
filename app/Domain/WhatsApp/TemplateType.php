<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Mesaj şablonunun amacı (İG §4.7.4 "Ayrı durumlar için farklı mesaj şablonları"). Mükerrerlik anahtarının bir
 * parçasıdır: (başvuru, şablon türü, deneme grubu) benzersizdir (TG-DB-08). Aynı türden iki farklı şablon (ör. iki
 * Zoom bağlantısı metni) aynı kişiye "ikinci kez" sayılır.
 *
 * Her tür yalnızca ONAYLI başvurulara gider (İG §4.7.4: "onaylı listedeki her bir katılımcıya"). İptal mesajı
 * dışındaki türler iptal edilmiş etkinlik için gönderilmez.
 */
enum TemplateType: string implements HasDescription, HasLabel
{
    case Approval = 'approval';
    case ZoomLink = 'zoom_link';
    case Reminder = 'reminder';
    case ScheduleChange = 'schedule_change';
    case Cancellation = 'cancellation';

    public function getLabel(): string
    {
        return match ($this) {
            self::Approval => 'Başvuru Onayı',
            self::ZoomLink => 'Zoom Bağlantısı',
            self::Reminder => 'Hatırlatma',
            self::ScheduleChange => 'Saat Değişikliği',
            self::Cancellation => 'İptal Bildirimi',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Approval => 'Katılım talebi onaylandığında bilgilendirme.',
            self::ZoomLink => 'Zoom katılım bağlantısının kişiye özel iletilmesi.',
            self::Reminder => 'Etkinlik öncesi hatırlatma.',
            self::ScheduleChange => 'Etkinlik saatinin değiştiğinin bildirilmesi.',
            self::Cancellation => 'Etkinliğin iptal edildiğinin bildirilmesi.',
        };
    }

    /**
     * Mesaj Zoom katılım bilgisini taşır: etkinlikte Zoom bağlantısı olmalıdır.
     */
    public function requiresJoinDetails(): bool
    {
        return $this === self::ZoomLink;
    }

    /**
     * İptal edilmiş etkinlik için de gönderilebilir mi?
     */
    public function allowedForCancelledEvent(): bool
    {
        return $this === self::Cancellation;
    }

    /**
     * Yeni şablonda önerilen değişkenler ({{1}}, {{2}} … sırasıyla).
     *
     * @return list<TemplateVariable>
     */
    public function suggestedVariables(): array
    {
        return match ($this) {
            self::Approval => [TemplateVariable::ParticipantName, TemplateVariable::EventTitle, TemplateVariable::EventDate, TemplateVariable::EventTime],
            self::ZoomLink => [
                TemplateVariable::ParticipantName, TemplateVariable::EventTitle, TemplateVariable::EventDate,
                TemplateVariable::EventTime, TemplateVariable::ZoomUrl, TemplateVariable::ZoomPasscode, TemplateVariable::JoiningNote,
            ],
            self::Reminder, self::ScheduleChange => [TemplateVariable::ParticipantName, TemplateVariable::EventTitle, TemplateVariable::EventDate, TemplateVariable::EventTime],
            self::Cancellation => [TemplateVariable::ParticipantName, TemplateVariable::EventTitle, TemplateVariable::EventDate, TemplateVariable::CancellationNote],
        };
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
