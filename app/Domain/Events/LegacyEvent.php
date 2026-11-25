<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use JsonException;

/**
 * Eski sitenin etkinlikleri (database/legacy/data.js "etkinlikler") ↔ events öznitelikleri. Veri aktarımı (D4) bu
 * eşlemeyi kullanır; toLegacy() ters yöndür ve kayıpsızlığı testle kanıtlar.
 *
 *   tarih + saat (İstanbul) → starts_at (UTC) · bitis → ends_at (saat başlangıçtan küçük/eşitse ertesi gün; yoksa
 *   null) · title → title · slug (sohbet serisinin kısa adı) → talk_series_slug (aktarımda talk_series_id'ye
 *   çevrilir) · yer → medium (EventMedium::fromLegacy); "YouTube"/"Zoom"/"Yüz Yüze" dışındaki ve yüz yüze yer
 *   adları özgün metniyle location'a yazılır.
 *
 * Eski etkinliklerde kayıt yoktur (registration_required false); Zoom bağlantısı da yoktur.
 */
final class LegacyEvent
{
    public const string TIMEZONE = 'Europe/Istanbul';

    /**
     * data.js içeriğinden "etkinlikler" dizisi.
     *
     * @return list<array<string, mixed>>
     *
     * @throws JsonException
     */
    public static function fromDataJs(string $source): array
    {
        $start = strpos($source, '{');
        $end = strrpos($source, '}');

        if ($start === false || $end === false || $end < $start) {
            return [];
        }

        $data = json_decode(substr($source, $start, $end - $start + 1), true, 512, JSON_THROW_ON_ERROR);
        $events = is_array($data) ? ($data['etkinlikler'] ?? []) : [];

        return is_array($events) ? array_values(array_filter($events, is_array(...))) : [];
    }

    /**
     * @param  array<mixed>  $item
     * @return array{title: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable|null, medium: EventMedium, location: string|null, talk_series_slug: string|null, registration_required: false}
     */
    public static function toAttributes(array $item): array
    {
        $title = self::string($item, 'title');
        $date = self::string($item, 'tarih');
        $time = self::string($item, 'saat');

        if ($title === null || $date === null || $time === null) {
            throw new InvalidArgumentException('Eski etkinlikte title, tarih ve saat zorunludur.');
        }

        $startsAt = self::moment($date, $time);
        $endTime = self::string($item, 'bitis');
        $endsAt = null;

        if ($endTime !== null) {
            $endsAt = self::moment($date, $endTime);

            if ($endsAt <= $startsAt) {
                $endsAt = $endsAt->addDay();
            }
        }

        $place = self::string($item, 'yer') ?? '';
        $medium = EventMedium::fromLegacy($place);

        return [
            'title' => $title,
            'starts_at' => $startsAt->utc(),
            'ends_at' => $endsAt?->utc(),
            'medium' => $medium,
            'location' => in_array($medium, [EventMedium::InPerson, EventMedium::Other], true) && $place !== '' ? $place : null,
            'talk_series_slug' => self::string($item, 'slug'),
            'registration_required' => false,
        ];
    }

    /**
     * Ters eşleme (kayıpsızlık testi ve geri dönüş için).
     *
     * @param  array{title: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable|null, medium: EventMedium, location: string|null, talk_series_slug: string|null}  $attributes
     * @return array<string, string>
     */
    public static function toLegacy(array $attributes): array
    {
        $start = $attributes['starts_at']->setTimezone(self::TIMEZONE);
        $legacy = ['tarih' => $start->format('Y-m-d'), 'saat' => $start->format('H:i')];

        if ($attributes['ends_at'] !== null) {
            $legacy['bitis'] = $attributes['ends_at']->setTimezone(self::TIMEZONE)->format('H:i');
        }

        if ($attributes['talk_series_slug'] !== null) {
            $legacy['slug'] = $attributes['talk_series_slug'];
        }

        $legacy['title'] = $attributes['title'];
        $legacy['yer'] = $attributes['location'] ?? $attributes['medium']->getLabel();

        return $legacy;
    }

    private static function moment(string $date, string $time): CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || preg_match('/^\d{2}:\d{2}$/', $time) !== 1) {
            throw new InvalidArgumentException("Eski etkinliğin tarihi veya saati geçersiz: {$date} {$time}");
        }

        $moment = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, self::TIMEZONE);

        if (! $moment instanceof CarbonImmutable || $moment->format('Y-m-d H:i') !== $date.' '.$time) {
            throw new InvalidArgumentException("Eski etkinliğin tarihi veya saati geçersiz: {$date} {$time}");
        }

        return $moment->startOfMinute();
    }

    /**
     * @param  array<mixed>  $item
     */
    private static function string(array $item, string $key): ?string
    {
        $value = $item[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
