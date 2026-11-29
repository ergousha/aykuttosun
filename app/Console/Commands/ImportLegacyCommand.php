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
 * Eski sitenin verisini aktarır ve kaynak/hedef raporunu yazar (TG-DB-12; docs/gecis.md "Veri aktarımı").
 * Tekrar çalıştırılabilir; sonuç rapor başarısızsa sıfırdan farklıdır.
 */
#[Signature('aktar:hepsi
    {--tur=* : Yalnızca bu türler (bağlı oldukları türlerle): medya, ayar, iletisim-kanali, sayfa, ayet, hadis, soz, gunluk-takvim, sohbet-serisi, kulliyat-serisi, eser, makale, deneme, siir, etkinlik}
    {--force : Panelde düzenlenmiş, önceden farklı içerikle var olan veya çöp kutusundaki kayıtların da üzerine yaz}
    {--indir : Aktarım dizininde olmayan uzak medya dosyalarını indir (dış HTTP izin listesi gerekir)}
    {--medyasiz : Medyayı aktarma ve denetleme}
    {--medya-dizini= : Uzak medya dosyalarının arandığı/indirildiği dizin (varsayılan storage/app/private/aktarim/medya)}
    {--kaynak= : data.js ve risaleler.js dosyalarının dizini (varsayılan database/legacy)}
    {--rapor= : Raporu bu Markdown dosyasına da yaz}')]
#[Description('Eski sitenin verisini (data.js, risaleler.js, medya) yeni veritabanına aktarır; kaynak ve hedef sayılarını karşılaştıran rapor yazar')]
final class ImportLegacyCommand extends Command
{
    public function handle(LegacyImporter $importer): int
    {
        try {
            $dataset = LegacyImporter::dataset($this->stringOption('kaynak'));
            /** @var list<string> $names */
            $names = array_values(array_filter((array) $this->option('tur'), is_string(...)));
            $types = LegacyType::parseList($names);
        } catch (LegacySourceError $error) {
            $this->components->error($error->getMessage());

            return self::FAILURE;
        }

        $options = new ImportOptions(
            mediaDirectory: $this->stringOption('medya-dizini') ?? ImportOptions::defaultMediaDirectory(),
            force: (bool) $this->option('force'),
            media: ! $this->option('medyasiz'),
            download: (bool) $this->option('indir'),
        );

        $this->components->info('Eski veri aktarılıyor (kaynak özeti '.substr($dataset->fingerprint(), 0, 12).').');
        $report = $importer->run($dataset, $options, $types);

        return ReportPrinter::print($this, $report, $this->stringOption('rapor'), 'Veri aktarım raporu');
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
