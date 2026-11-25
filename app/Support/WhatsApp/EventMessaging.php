<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\Events\RegistrationStatus;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\MessagingSummary;
use App\Domain\WhatsApp\TemplateType;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Etkinlik başına mesaj durumu sorguları: etkinlik sonu özeti (İG §4.7.5) ve başvuru listesine eklenen "WhatsApp
 * durumu" kolonları. Panel ekranları (App\Filament\WhatsApp) ve D3'ün özet kartı ("yaklaşan Zoom dersinin WhatsApp
 * bağlantı gönderim durumu", İG §3) bunu kullanır.
 *
 *   app(EventMessaging::class)->summary($event, TemplateType::ZoomLink)->delivered()
 *   EventMessaging::withLatestDelivery(EventRegistration::query(), TemplateType::ZoomLink)   // whatsapp_status …
 */
final class EventMessaging
{
    /** withLatestDelivery()'nin eklediği kolonlar. */
    public const array COLUMNS = ['whatsapp_status', 'whatsapp_error', 'whatsapp_error_code', 'whatsapp_updated_at', 'whatsapp_attempt_group'];

    public function summary(Event $event, TemplateType $type): MessagingSummary
    {
        $registrations = EventRegistration::query()->where('event_id', $event->id);
        $total = (clone $registrations)->count();
        $approved = (clone $registrations)->approved()->count();

        /** @var array<string, int> $counts */
        $counts = MessageDelivery::query()
            ->where('event_id', $event->id)
            ->latestPerRegistration($type)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();

        $withoutMessage = EventRegistration::query()
            ->where('event_id', $event->id)
            ->approved()
            ->whereNotExists(static function (QueryBuilder $delivery) use ($type): void {
                $delivery->selectRaw('1')
                    ->from('message_deliveries')
                    ->whereColumn('message_deliveries.event_registration_id', 'event_registrations.id')
                    ->where('message_deliveries.template_type', $type->value);
            })
            ->count();

        return new MessagingSummary($total, $approved, $counts, $withoutMessage);
    }

    /**
     * Başvuru sorgusuna bu türdeki SON denemenin durumu, hata nedeni ve zamanını ekler (alt sorgu; N+1 yok).
     *
     * @param  Builder<EventRegistration>  $query
     * @return Builder<EventRegistration>
     */
    public static function withLatestDelivery(Builder $query, TemplateType $type): Builder
    {
        $latest = static fn (string $column): Builder => MessageDelivery::query()
            ->select($column)
            ->whereColumn('message_deliveries.event_registration_id', 'event_registrations.id')
            ->where('message_deliveries.template_type', $type->value)
            ->orderByDesc('message_deliveries.attempt_group')
            ->limit(1);

        if ($query->getQuery()->columns === null) {
            $query->select('event_registrations.*');
        }

        return $query->addSelect([
            'whatsapp_status' => $latest('message_deliveries.status'),
            'whatsapp_error' => $latest('message_deliveries.error_title'),
            'whatsapp_error_code' => $latest('message_deliveries.error_code'),
            'whatsapp_updated_at' => $latest('message_deliveries.updated_at'),
            'whatsapp_attempt_group' => $latest('message_deliveries.attempt_group'),
        ]);
    }

    /**
     * withLatestDelivery() sorgusunu son durumla süzer; null = bu türden hiç mesajı olmayanlar ("Henüz Gönderilmedi").
     *
     * @param  Builder<EventRegistration>  $query
     */
    public static function whereLatestStatus(Builder $query, TemplateType $type, ?DeliveryStatus $status): void
    {
        if (! $status instanceof DeliveryStatus) {
            $query->whereNotExists(static function (QueryBuilder $delivery) use ($type): void {
                $delivery->selectRaw('1')
                    ->from('message_deliveries')
                    ->whereColumn('message_deliveries.event_registration_id', 'event_registrations.id')
                    ->where('message_deliveries.template_type', $type->value);
            });

            return;
        }

        // Son deneme (daha büyük deneme grubu olmayan) bu durumda.
        $query->whereExists(static function (QueryBuilder $latest) use ($type, $status): void {
            $latest->selectRaw('1')
                ->from('message_deliveries as latest')
                ->whereColumn('latest.event_registration_id', 'event_registrations.id')
                ->where('latest.template_type', $type->value)
                ->where('latest.status', $status->value)
                ->whereNotExists(static function (QueryBuilder $newer) use ($type): void {
                    $newer->selectRaw('1')
                        ->from('message_deliveries as newer')
                        ->whereColumn('newer.event_registration_id', 'latest.event_registration_id')
                        ->where('newer.template_type', $type->value)
                        ->whereColumn('newer.attempt_group', '>', 'latest.attempt_group');
                });
        });
    }

    /**
     * Gönderim ekranının listesi: onaylılar + bu türden mesaj kaydı olan diğerleri (sonradan iptal edilen kişinin
     * mesaj geçmişi görünür kalsın).
     *
     * @return Builder<EventRegistration>
     */
    public static function recipientsQuery(int $eventId, TemplateType $type): Builder
    {
        $query = EventRegistration::query()
            ->where('event_registrations.event_id', $eventId)
            ->where(static function (Builder $relevant) use ($type): void {
                $relevant->where('event_registrations.status', RegistrationStatus::Approved->value)
                    ->orWhereExists(static function (QueryBuilder $delivery) use ($type): void {
                        $delivery->selectRaw('1')
                            ->from('message_deliveries')
                            ->whereColumn('message_deliveries.event_registration_id', 'event_registrations.id')
                            ->where('message_deliveries.template_type', $type->value);
                    });
            });

        return self::withLatestDelivery($query, $type);
    }
}
