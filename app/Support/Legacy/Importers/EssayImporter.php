<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyType;
use App\Models\Essay;
use App\Support\Legacy\LegacyPublication;
use Carbon\CarbonImmutable;

/**
 * Denemeler: eski veride tarih yoktu; yayın tarihi YazilarSeeder ile aynı sabit an (tarih varsa o gün 09:00).
 *
 * @extends WritingImporter<Essay>
 */
final class EssayImporter extends WritingImporter
{
    public function type(): LegacyType
    {
        return LegacyType::Essay;
    }

    protected function modelClass(): string
    {
        return Essay::class;
    }

    protected function dataKey(): string
    {
        return 'denemeler';
    }

    protected function pathPrefix(): string
    {
        return '/deneme/';
    }

    protected function publishedAt(?string $date): CarbonImmutable
    {
        return $date !== null ? LegacyPublication::article($date) : LegacyPublication::at(LegacyPublication::ESSAY_AT);
    }
}
