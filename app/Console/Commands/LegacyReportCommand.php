<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legacy\LegacySourceError;
use App\Domain\Legacy\LegacyType;
use App\Support\Legacy\ImportOptions;
use App\Support\Legacy\LegacyImporter;
use App\Support\Legacy\ReportPrinter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Yalnızca denetim (hiçbir şey yazmaz): eski veri ile veritabanının tür bazında sayıları, içerik ve biçim
 * denetimleri, medya (TG-DB-12, TG §11 adım 4 provası).
 */
#[Signature('aktar:rapor
    {--tur=* : Yalnızca bu türler (bağlı oldukları türlerle)}
    {--medyasiz : Medyayı denetleme}
    {--kaynak= : data.js ve risaleler.js dosyalarının dizini (varsayılan database/legacy)}
    {--rapor= : Raporu bu Markdown dosyasına da yaz}')]
#[Description('Eski veri ile veritabanını yazmadan karşılaştırır (kaynak/hedef sayıları, içerik ve biçim denetimi)')]
final class LegacyReportCommand extends Command
{
    public function handle(LegacyImporter $importer): int
    {
        try {
            $source = $this->option('kaynak');
            $dataset = LegacyImporter::dataset(is_string($source) && $source !== '' ? $source : null);
            /** @var list<string> $names */
            $names = array_values(array_filter((array) $this->option('tur'), is_string(...)));
            $types = LegacyType::parseList($names);
        } catch (LegacySourceError $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        $report = $importer->verify($dataset, new ImportOptions(ImportOptions::defaultMediaDirectory(), media: ! $this->option('medyasiz')), $types);
        $path = $this->option('rapor');

        return ReportPrinter::print($this, $report, is_string($path) ? $path : null, 'Veri aktarım denetimi');
    }
}
