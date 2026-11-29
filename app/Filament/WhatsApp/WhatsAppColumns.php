<?php

declare(strict_types=1);

namespace App\Filament\WhatsApp;

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\TemplateType;
use App\Models\EventRegistration;
use App\Support\WhatsApp\EventMessaging;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Başvuru tablolarına eklenen "WhatsApp durumu" kolonları ve süzgeci (İG §4.7.5 "Katılımcı Bazlı İletim Durumu",
 * "İletilemeyenleri tek tıkla filtreleme"). Tablo sorgusu EventMessaging::withLatestDelivery() ile genişletilmiş
 * olmalıdır (whatsapp_status, whatsapp_error … alt sorgu kolonları):
 *
 *   $table->modifyQueryUsing(fn (Builder $q) => EventMessaging::withLatestDelivery($q, TemplateType::ZoomLink))
 *       ->columns([..., WhatsAppColumns::status(), WhatsAppColumns::reason()])
 *       ->filters([..., WhatsAppColumns::filter(TemplateType::ZoomLink)]);
 */
final class WhatsAppColumns
{
    public const string NOT_SENT = 'not_sent';

    public const string NOT_SENT_LABEL = 'Henüz Gönderilmedi';

    public static function status(): TextColumn
    {
        return TextColumn::make('whatsapp_status')
            ->label('WhatsApp')
            ->badge()
            ->getStateUsing(static fn (EventRegistration $record): DeliveryStatus|string => self::statusOf($record) ?? self::NOT_SENT_LABEL)
            ->color(static fn (DeliveryStatus|string $state): string => $state instanceof DeliveryStatus ? $state->getColor() : 'gray')
            ->extraAttributes(['data-test' => 'whatsapp-durumu']);
    }

    public static function reason(): TextColumn
    {
        return TextColumn::make('whatsapp_error')
            ->label('Neden')
            ->getStateUsing(static fn (EventRegistration $record): ?string => self::reasonOf($record))
            ->placeholder('—')
            ->wrap()
            ->extraAttributes(['data-test' => 'whatsapp-neden']);
    }

    public static function updatedAt(): TextColumn
    {
        return TextColumn::make('whatsapp_updated_at')
            ->label('Son durum')
            ->getStateUsing(static function (EventRegistration $record): ?CarbonImmutable {
                $value = $record->getAttribute('whatsapp_updated_at');

                return is_string($value) || $value instanceof \DateTimeInterface ? CarbonImmutable::parse($value) : null;
            })
            ->dateTime('d.m.Y H:i')
            ->placeholder('—');
    }

    /**
     * "WhatsApp durumu" süzgeci: Henüz Gönderilmedi, Bekliyor … İletilemedi (kişinin son denemesi).
     */
    public static function filter(TemplateType $type): SelectFilter
    {
        return SelectFilter::make('whatsapp')
            ->label('WhatsApp durumu')
            ->options([self::NOT_SENT => self::NOT_SENT_LABEL, ...DeliveryStatus::options()])
            ->query(static function (Builder $query, array $data) use ($type): void {
                $value = $data['value'] ?? null;

                if (! is_string($value) || $value === '') {
                    return;
                }

                /** @var Builder<EventRegistration> $query */
                EventMessaging::whereLatestStatus($query, $type, $value === self::NOT_SENT ? null : DeliveryStatus::tryFrom($value));
            });
    }

    public static function statusOf(EventRegistration $record): ?DeliveryStatus
    {
        $value = $record->getAttribute('whatsapp_status');

        return is_string($value) ? DeliveryStatus::tryFrom($value) : null;
    }

    public static function reasonOf(EventRegistration $record): ?string
    {
        $error = $record->getAttribute('whatsapp_error');
        $code = $record->getAttribute('whatsapp_error_code');

        if (! is_string($error) || $error === '') {
            return null;
        }

        return is_numeric($code) && (int) $code > 0 ? $error.' (kod '.$code.')' : $error;
    }

    /**
     * "WhatsApp: Okundu" / "WhatsApp: İletilemedi — Numara WhatsApp kullanmıyor …"
     */
    public static function summaryOf(EventRegistration $record): string
    {
        $status = self::statusOf($record);
        $text = 'WhatsApp: '.($status?->getLabel() ?? self::NOT_SENT_LABEL);
        $reason = self::reasonOf($record);

        return $reason === null ? $text : $text.' — '.$reason;
    }
}
