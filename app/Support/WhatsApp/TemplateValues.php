<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\WhatsApp\TemplateVariable;
use App\Models\Event;
use App\Models\EventRegistration;

/**
 * Bir alıcının şablon değerleri (İG §4.7.4: Adı Soyadı, Etkinlik Adı, Tarih ve Saat, Zoom Katılım Bağlantısı, varsa
 * Toplantı Şifresi ve Katılım Notu). Zoom bilgileri YALNIZCA Event::zoomAccess()'ten okunur (TG-APP-14; mimari test
 * tests/Arch/WhatsAppPrivacyTest.php). Değerler bellekte kalır, saklanmaz.
 */
final class TemplateValues
{
    /**
     * @return array<string, string|null> TemplateVariable değeri → metin
     */
    public static function for(EventRegistration $registration, Event $event): array
    {
        $label = $event->timeLabel();
        $zoom = $event->zoomAccess();

        return [
            TemplateVariable::ParticipantName->value => $registration->full_name,
            TemplateVariable::EventTitle->value => $event->title,
            TemplateVariable::EventDate->value => $label->longDate(),
            TemplateVariable::EventTime->value => $label->timeRange(),
            TemplateVariable::EventPlace->value => $event->placeName(),
            TemplateVariable::ZoomUrl->value => $zoom?->url,
            TemplateVariable::ZoomMeetingId->value => $zoom?->meetingId,
            TemplateVariable::ZoomPasscode->value => $zoom?->passcode,
            TemplateVariable::JoiningNote->value => $event->joining_note,
            TemplateVariable::CancellationNote->value => $event->cancellation_note,
        ];
    }
}
