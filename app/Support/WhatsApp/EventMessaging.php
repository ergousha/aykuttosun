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
        return $this->summaries([$event->id], $type)[$event->id];
    }

    /**
     * Birden çok etkinliğin mesaj durum özetini sabit sorgu sayısıyla (3 toplu sorgu) döndürür (N+1 yok).
     *
     * @param  list<int>  $eventIds
     * @return array<int, MessagingSummary>
     */
    public function summaries(array $eventIds, TemplateType $type): array
    {
        $eventIds = array_values(array_unique($eventIds));

        if ($eventIds === []) {
            return [];
        }

        $totals = [];
        $approved = [];

        foreach (EventRegistration::query()
            ->toBase()
            ->whereIn('event_id', $eventIds)
            ->selectRaw('event_id, COUNT(*) as total_count, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved_count', [RegistrationStatus::Approved->value])
            ->groupBy('event_id')
            ->get() as $row) {
            /** @var object{event_id: int|string, total_count: int|string, approved_count: int|string|null} $row */
            $id = (int) $row->event_id;
            $totals[$id] = (int) $row->total_count;
            $approved[$id] = (int) ($row->approved_count ?? 0);
        }

        $counts = [];

        foreach (MessageDelivery::query()
            ->whereIn('event_id', $eventIds)
            ->latestPerRegistration($type)
            ->toBase()
            ->selectRaw('event_id, status, COUNT(*) as aggregate')
            ->groupBy('event_id', 'status')
            ->get() as $row) {
            /** @var object{event_id: int|string, status: string, aggregate: int|string} $row */
            $counts[(int) $row->event_id][(string) $row->status] = (int) $row->aggregate;
        }

        $withoutMessage = [];

        foreach (EventRegistration::query()
            ->whereIn('event_id', $eventIds)
            ->approved()
            ->whereNotExists(static function (QueryBuilder $delivery) use ($type): void {
                $delivery->selectRaw('1')
                    ->from('message_deliveries')
                    ->whereColumn('message_deliveries.event_registration_id', 'event_registrations.id')
                    ->where('message_deliveries.template_type', $type->value);
            })
            ->toBase()
            ->selectRaw('event_id, COUNT(*) as aggregate')
            ->groupBy('event_id')
            ->get() as $row) {
            /** @var object{event_id: int|string, aggregate: int|string} $row */
            $withoutMessage[(int) $row->event_id] = (int) $row->aggregate;
        }

        $summaries = [];

        foreach ($eventIds as $id) {
            $summaries[$id] = new MessagingSummary(
                $totals[$id] ?? 0,
                $approved[$id] ?? 0,
                $counts[$id] ?? [],
                $withoutMessage[$id] ?? 0,
            );
        }

        return $summaries;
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
