<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Audit\AuditLogger;
use App\Domain\Legacy\ImportReport;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacySourceError;
use App\Domain\Legacy\LegacyType;
use App\Support\Legacy\Importers\ArticleImporter;
use App\Support\Legacy\Importers\BookImporter;
use App\Support\Legacy\Importers\BookSeriesImporter;
use App\Support\Legacy\Importers\ContactChannelImporter;
use App\Support\Legacy\Importers\DailyWisdomImporter;
use App\Support\Legacy\Importers\EssayImporter;
use App\Support\Legacy\Importers\EventImporter;
use App\Support\Legacy\Importers\HadithImporter;
use App\Support\Legacy\Importers\HomeShowcaseImporter;
use App\Support\Legacy\Importers\MediaImporter;
use App\Support\Legacy\Importers\PageImporter;
use App\Support\Legacy\Importers\PoemImporter;
use App\Support\Legacy\Importers\SayingImporter;
use App\Support\Legacy\Importers\SettingImporter;
use App\Support\Legacy\Importers\TalkSeriesImporter;
use App\Support\Legacy\Importers\VerseImporter;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * Eski site verisinin ilk aktarımı (TG-DB-12, İG §8; docs/kararlar.md K-D4-…). Giriş noktası `aktar:hepsi` ve
 * `aktar:rapor` komutlarıdır.
 *
 * run(): seçilen türleri (bağlı oldukları türlerle) aktarım sırasıyla aktarır, sonra AYNI türleri yazmadan denetler
 * ve raporu döndürür. verify(): yalnızca denetler (hazırlık/üretimde aktarımdan sonra tekrar bakmak için).
 * Aktarım denetim kaydı (audit_logs) yazmaz (K-A2-05); içerik modellerinin sürüm geçmişi, arama metni, slug ve tam
 * sayfa önbelleği yenilemesi model olaylarıyla olağan biçimde oluşur.
 */
final readonly class LegacyImporter
{
    /** @var array<string, class-string<TypeImporter>> */
    public const array IMPORTERS = [
        'medya' => MediaImporter::class,
        'ayar' => SettingImporter::class,
        'iletisim-kanali' => ContactChannelImporter::class,
        'sayfa' => PageImporter::class,
        'ayet' => VerseImporter::class,
        'hadis' => HadithImporter::class,
        'soz' => SayingImporter::class,
        'gunluk-takvim' => DailyWisdomImporter::class,
        'sohbet-serisi' => TalkSeriesImporter::class,
        'kulliyat-serisi' => BookSeriesImporter::class,
        'eser' => BookImporter::class,
        'makale' => ArticleImporter::class,
        'deneme' => EssayImporter::class,
        'siir' => PoemImporter::class,
        'etkinlik' => EventImporter::class,
        'vitrin' => HomeShowcaseImporter::class,
    ];

    public function __construct(private Container $container) {}

    /**
     * Depodaki eski veri dosyaları (database/legacy). Başka bir kopya --kaynak ile verilebilir.
     *
     * @throws LegacySourceError
     */
    public static function dataset(?string $directory = null): LegacyDataset
    {
        $directory = rtrim($directory ?? database_path('legacy'), '/');

        return LegacyDataset::fromFiles($directory.'/data.js', $directory.'/risaleler.js');
    }

    /**
     * @param  list<LegacyType>  $types  boşsa hepsi
     */
    public function run(LegacyDataset $dataset, ImportOptions $options, array $types = []): ImportReport
    {
        $types = LegacyType::withDependencies($types);
        $context = new ImportContext($options, new ImportReport($dataset->fingerprint(), $options->media), new ImportLedger);

        AuditLogger::withoutLogging(function () use ($dataset, $context, $types): void {
            foreach ($types as $type) {
                $this->importer($type)->import($dataset, $context);
            }
        });

        $context->ledger->forget();

        foreach ($types as $type) {
            $this->importer($type)->verify($dataset, $context);
        }

        return $context->report;
    }

    /**
     * @param  list<LegacyType>  $types  boşsa hepsi
     */
    public function verify(LegacyDataset $dataset, ImportOptions $options, array $types = []): ImportReport
    {
        $types = LegacyType::withDependencies($types);
        $context = new ImportContext($options, new ImportReport($dataset->fingerprint(), $options->media), new ImportLedger);

        foreach ($types as $type) {
            $this->importer($type)->verify($dataset, $context);
        }

        return $context->report;
    }

    public function importer(LegacyType $type): TypeImporter
    {
        $importer = $this->container->make(self::IMPORTERS[$type->value]);

        if (! $importer instanceof TypeImporter) {
            throw new LogicException(self::IMPORTERS[$type->value].' bir TypeImporter değil.');
        }

        return $importer;
    }
}
