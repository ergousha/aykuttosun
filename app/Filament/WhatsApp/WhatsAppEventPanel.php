<?php

declare(strict_types=1);

namespace App\Filament\WhatsApp;

use App\Domain\WhatsApp\TemplateType;
use App\Filament\Resources\Events\EventPanelExtensions;
use App\Filament\WhatsApp\RelationManagers\MessageDeliveriesRelationManager;
use App\Support\WhatsApp\EventMessaging;
use Illuminate\Database\Eloquent\Builder;

/**
 * WhatsApp parçalarını D1'in etkinlik ve başvuru ekranlarına bağlar (docs/kararlar.md K-D2-09, K-DE-03). Etkinlik
 * düzenleme sayfasına "WhatsApp Gönderimi" ve mesaj denemeleri sekmesi; başvuru tablosuna (etkinliğin "Başvurular"
 * sekmesi ve genel Başvurular listesi) kişi başına son Zoom bağlantısı mesajının durumu/nedeni, durum süzgeci, satır
 * işlemleri (önizle, yeniden gönder, numarayı düzelt) ve toplu "Seçilenlere WhatsApp Gönder".
 *
 * Başvuru tablosu Zoom bağlantısı mesajını izler (İG §4.7.4 "bağlantı gönderim durumu"); başka amaçtaki mesajlar
 * (onay, hatırlatma, değişiklik, iptal) WhatsApp Gönderimi ekranında amaç seçilerek izlenir.
 */
final class WhatsAppEventPanel
{
    public const string KEY = 'whatsapp';

    public const TemplateType TRACKED_TYPE = TemplateType::ZoomLink;

    public static function register(EventPanelExtensions $extensions): void
    {
        $extensions->relationManager(MessageDeliveriesRelationManager::class);
        $extensions->eventHeaderActions(self::KEY, static fn (): array => [WhatsAppActions::openEventMessages()]);
        $extensions->registrationQuery(self::KEY, static fn (Builder $query): Builder => EventMessaging::withLatestDelivery($query, self::TRACKED_TYPE));
        $extensions->registrationColumns(self::KEY, static fn (): array => [WhatsAppColumns::status(), WhatsAppColumns::reason()]);
        $extensions->registrationFilters(self::KEY, static fn (): array => [WhatsAppColumns::filter(self::TRACKED_TYPE)]);
        $extensions->registrationRecordActions(self::KEY, static fn (): array => [
            WhatsAppActions::preview(self::TRACKED_TYPE),
            WhatsAppActions::resend(self::TRACKED_TYPE),
            WhatsAppActions::fixPhone(self::TRACKED_TYPE),
        ]);
        $extensions->registrationBulkActions(self::KEY, static fn (): array => [WhatsAppActions::sendSelected(self::TRACKED_TYPE)]);
    }
}
