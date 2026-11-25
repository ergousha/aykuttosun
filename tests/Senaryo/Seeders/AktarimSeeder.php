<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Support\Legacy\ImportOptions;
use App\Support\Legacy\LegacyImporter;
use RuntimeException;
use Tests\Senaryo\ScenarioSeeder;
use Tests\Support\Legacy\LegacyFixture;

/**
 * `aktarim`: eski sitenin GERÇEK verisi aktarılmış veritabanı (tests/senaryolar/aktarim; TG-DB-12). İletişim
 * telefonu test numarasına çevrilir (TG-TST-06); medya aktarılmaz (senaryo ortamında dış istek yok).
 * Yanıt: veri.sozler (aktarılan söz sayısı).
 */
final class AktarimSeeder extends ScenarioSeeder
{
    public function run(): void
    {
        $report = app(LegacyImporter::class)->run(LegacyFixture::safeDataset(), new ImportOptions(ImportOptions::defaultMediaDirectory(), media: false));

        if (! $report->ok()) {
            throw new RuntimeException('Aktarım raporu başarısız: '.implode(' ', $report->messages()['failures']));
        }

        foreach ($report->results() as $result) {
            if ($result->type->value === 'soz') {
                $this->remember('sozler', $result->target);
            }
        }
    }
}
