<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legacy\LegacySourceError;
use App\Support\Legacy\Importers\MediaImporter;
use App\Support\Legacy\ImportOptions;
use App\Support\Legacy\LegacyImporter;
use App\Support\Legacy\LegacyMediaFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Eski verinin uzak medya dosyalarını (kapak, portre, PDF) aktarım dizinine indirir; hiçbir şey aktarmaz. Sunucudan
 * dış istek istenmiyorsa geliştirme makinesinde çalıştırılıp dizin sunucuya yüklenir (docs/gecis.md, K-D4-04).
 */
#[Signature('aktar:medya-indir
    {--medya-dizini= : İndirilecek dizin (varsayılan storage/app/private/aktarim/medya)}
    {--yeniden : Dizinde olan dosyaları da yeniden indir}
    {--kaynak= : data.js ve risaleler.js dosyalarının dizini (varsayılan database/legacy)}')]
#[Description('Eski sitenin uzak medya dosyalarını aktarım dizinine indirir (dış HTTP izin listesi gerekir)')]
final class DownloadLegacyMediaCommand extends Command
{
    public function handle(): int
    {
        try {
            $source = $this->option('kaynak');
            $dataset = LegacyImporter::dataset(is_string($source) && $source !== '' ? $source : null);
        } catch (LegacySourceError $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        $directory = $this->option('medya-dizini');
        $files = new LegacyMediaFiles(is_string($directory) && $directory !== '' ? $directory : ImportOptions::defaultMediaDirectory(), download: true);
        $failed = 0;

        foreach (MediaImporter::catalog($dataset) as $item) {
            if (! $item->isRemote()) {
                continue;
            }

            try {
                $path = $this->option('yeniden') ? $files->fetch($item) : $files->path($item);
                $this->components->twoColumnDetail($item->fileName, number_format((int) filesize($path) / 1024, 0, ',', '.').' KB · '.substr((string) hash_file('sha256', $path), 0, 12));
            } catch (RuntimeException $exception) {
                $failed++;
                $this->components->error($item->fileName.': '.$exception->getMessage());
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
