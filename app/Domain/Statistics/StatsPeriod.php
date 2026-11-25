<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use Carbon\CarbonImmutable;
use Filament\Support\Contracts\HasLabel;

/**
 * İstatistik ekranının dönemleri (İG §8 "Sade İstatistik"). Günler İstanbul günüdür; dönem bugünü de içerir
 * ("Son 7 gün" = bugün ve önceki 6 gün).
 */
enum StatsPeriod: string implements HasLabel
{
    case Last7Days = '7';
    case Last30Days = '30';
    case Last90Days = '90';
    case Last365Days = '365';
    case AllTime = 'tumu';

    public function getLabel(): string
    {
        return match ($this) {
            self::Last7Days => 'Son 7 gün',
            self::Last30Days => 'Son 30 gün',
            self::Last90Days => 'Son 90 gün',
            self::Last365Days => 'Son 12 ay',
            self::AllTime => 'Tüm zamanlar',
        };
    }

    public function days(): ?int
    {
        return $this === self::AllTime ? null : (int) $this->value;
    }

    /**
     * Dönemin ilk günü (dahil); "Tüm zamanlar" için null.
     */
    public function firstDay(CarbonImmutable $today): ?CarbonImmutable
    {
        $days = $this->days();

        return $days === null ? null : $today->startOfDay()->subDays($days - 1);
    }

    /**
     * Grafikte gösterilecek gün sayısı: "Tüm zamanlar" ve 12 ay için de en çok 365 gün.
     */
    public function chartDays(): int
    {
        return min($this->days() ?? 365, 365);
    }

    /**
     * @return array<int|string, string> değer → etiket (sayısal değerler PHP dizisinde tamsayı anahtardır)
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $period) {
            $options[$period->value] = $period->getLabel();
        }

        return $options;
    }
}
