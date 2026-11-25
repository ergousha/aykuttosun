<?php

declare(strict_types=1);

namespace App\Domain\Operations;

/**
 * Operasyon ayarlarının anahtarları ve varsayılanları (settings tablosu; D3, docs/kararlar.md K-D3-…). Varsayılanları
 * Database\Seeders\Modules\OperasyonSeeder setDefault() ile yazar (var olan değere dokunmaz).
 */
final class OperationSettings
{
    /** Tam sayfa önbelleği açık mı (TG-APP-24). config('page-cache.enabled') false ise ayar ne olursa olsun kapalıdır. */
    public const string PAGE_CACHE_ENABLED = 'page_cache.enabled';

    /** Çöp kutusundaki kayıtların kalıcı silinmeden önce bekleyeceği gün (TG-DB-10; SettingsSeeder'da da vardır). */
    public const string TRASH_RETENTION_DAYS = 'trash.retention_days';

    public const int DEFAULT_TRASH_RETENTION_DAYS = 30;

    public const int MIN_TRASH_RETENTION_DAYS = 1;

    public const int MAX_TRASH_RETENTION_DAYS = 365;

    /** @var array<string, bool|int> */
    public const array DEFAULTS = [
        self::PAGE_CACHE_ENABLED => true,
        self::TRASH_RETENTION_DAYS => self::DEFAULT_TRASH_RETENTION_DAYS,
    ];

    public static function clampRetentionDays(mixed $days): int
    {
        $days = is_numeric($days) ? (int) $days : self::DEFAULT_TRASH_RETENTION_DAYS;

        return max(self::MIN_TRASH_RETENTION_DAYS, min(self::MAX_TRASH_RETENTION_DAYS, $days));
    }
}
