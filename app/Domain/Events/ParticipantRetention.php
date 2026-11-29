<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Katılımcı verisinin saklama süresi (TG-SEC-15): kişinin başvurduğu SON etkinliğin başlangıcından
 * participants.anonymize_after_months ay (varsayılan 12) sonra ad, telefon ve e-posta silinir; sayısal özet kalır.
 * Sorgu karşılığı App\Models\Participant::dueForAnonymization($cutoff).
 */
final class ParticipantRetention
{
    public const string SETTING = 'participants.anonymize_after_months';

    public const int DEFAULT_MONTHS = 12;

    /** Ayardaki değer bunun altındaysa en az bu kadar tutulur (yanlışlıkla 0 girilmesi tüm veriyi silmesin). */
    public const int MIN_MONTHS = 1;

    public static function months(mixed $setting): int
    {
        return is_numeric($setting) ? max(self::MIN_MONTHS, (int) $setting) : self::DEFAULT_MONTHS;
    }

    /**
     * Son etkinliği bu andan ÖNCE başlamış kişiler anonimleştirilir.
     */
    public static function cutoff(DateTimeInterface $now, int $months): CarbonImmutable
    {
        return CarbonImmutable::instance($now)->utc()->subMonthsNoOverflow(max(self::MIN_MONTHS, $months));
    }

    public static function isDue(?DateTimeInterface $lastEventStartsAt, DateTimeInterface $now, int $months): bool
    {
        return ! $lastEventStartsAt instanceof DateTimeInterface || CarbonImmutable::instance($lastEventStartsAt) < self::cutoff($now, $months);
    }
}
