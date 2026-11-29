<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Statistics;

use App\Domain\Statistics\StatsPeriod;
use App\Filament\Pages\Statistics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * İstatistik ekranı bileşenleri: sayfanın dönem süzgecini okur (Filament sayfa süzgeçleri).
 */
trait ReadsStatsPeriod
{
    use InteractsWithPageFilters;

    protected function period(): StatsPeriod
    {
        $value = $this->pageFilters['period'] ?? null;

        return (is_string($value) ? StatsPeriod::tryFrom($value) : null) ?? Statistics::DEFAULT_PERIOD;
    }
}
