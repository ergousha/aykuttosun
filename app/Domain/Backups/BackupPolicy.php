<?php

declare(strict_types=1);

namespace App\Domain\Backups;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Yedek kuralları (TG-DB-11, docs/kararlar.md K-D3-04); veritabanı ve dosya sistemi olmadan sınanır.
 *
 * - Günlük yedek İstanbul saatiyle SCHEDULED_HOUR'da başlar; günde bir zamanlanmış deneme.
 * - Son KEEP_DAYS günün yedekleri tutulur; en yeni tamamlanmış yedek, eski de olsa silinmez.
 * - Son indirmenin üzerinden DOWNLOAD_WARNING_DAYS günden fazla geçtiyse (veya hiç indirilmediyse) panel uyarır.
 */
final class BackupPolicy
{
    public const int KEEP_DAYS = 14;

    public const int DOWNLOAD_WARNING_DAYS = 7;

    public const int SCHEDULED_HOUR = 3;

    public const string TIMEZONE = 'Europe/Istanbul';

    public const string NAME_PREFIX = 'aykuttosun-yedek-';

    public const string EXTENSION = '.tar';

    /**
     * Yedek adı: aykuttosun-yedek-2026-11-25-030000 (İstanbul saati).
     */
    public static function name(DateTimeInterface $at): string
    {
        return self::NAME_PREFIX.CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->format('Y-m-d-His');
    }

    public static function isValidName(string $name): bool
    {
        return preg_match('/^'.preg_quote(self::NAME_PREFIX, '/').'\d{4}-\d{2}-\d{2}-\d{6}(?:-\d+)?$/', $name) === 1;
    }

    /**
     * Zamanlanmış yedeğin bu gün için başlaması gerekiyor mu? (İstanbul saati SCHEDULED_HOUR'u geçti ve bugün
     * zamanlanmış deneme yapılmadı.)
     */
    public static function isScheduledRunDue(DateTimeInterface $now, ?string $lastScheduledDay): bool
    {
        $local = CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE);

        return $local->hour >= self::SCHEDULED_HOUR && $lastScheduledDay !== $local->toDateString();
    }

    public static function localDay(DateTimeInterface $now): string
    {
        return CarbonImmutable::instance($now)->setTimezone(self::TIMEZONE)->toDateString();
    }

    /**
     * Silinecek yedekler: KEEP_DAYS günden eski olanlar; en yeni yedek her zaman kalır.
     *
     * @param  array<string, DateTimeInterface>  $backups  ad → oluşturulma anı
     * @return list<string> silinecek adlar
     */
    public static function expired(array $backups, DateTimeInterface $now): array
    {
        if ($backups === []) {
            return [];
        }

        $cutoff = CarbonImmutable::instance($now)->subDays(self::KEEP_DAYS);
        $newest = null;

        foreach ($backups as $name => $createdAt) {
            if ($newest === null || $createdAt > $backups[$newest]) {
                $newest = $name;
            }
        }

        $expired = [];

        foreach ($backups as $name => $createdAt) {
            if ($name !== $newest && CarbonImmutable::instance($createdAt)->lessThan($cutoff)) {
                $expired[] = (string) $name;
            }
        }

        sort($expired);

        return $expired;
    }

    /**
     * İndirme uyarısı gösterilmeli mi? Hiç indirilmediyse veya son indirme DOWNLOAD_WARNING_DAYS günden eskiyse.
     */
    public static function downloadReminderDue(?DateTimeInterface $lastDownloadedAt, DateTimeInterface $now): bool
    {
        if (! $lastDownloadedAt instanceof DateTimeInterface) {
            return true;
        }

        return CarbonImmutable::instance($lastDownloadedAt)->addDays(self::DOWNLOAD_WARNING_DAYS)->lessThan(CarbonImmutable::instance($now));
    }
}
