<?php

declare(strict_types=1);

namespace Tests\Support\Legacy;

use App\Domain\Legacy\ImportReport;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyMediaCatalog;
use App\Domain\Legacy\LegacyType;
use App\Support\Legacy\ImportOptions;
use App\Support\Legacy\LegacyImporter;
use Carbon\CarbonImmutable;

/**
 * Feature testlerinde gerçek eski verinin (telefonu test numarasına çevrilmiş) aktarımı ve komutların okuyacağı
 * kaynak dizini.
 */
final class LegacyImports
{
    /** Küçük bir logo (2048 piksellik logoların işlenmesi testleri yavaşlatır; hepsi tek bir testte aktarılır). */
    public const array ONE_LOGO = ['public/icons/tefekkur-denizi-yatay.png'];

    /**
     * @param  list<LegacyType>  $types
     * @param  list<string>|null  $brandPatterns  null: depodaki bütün logolar; testler hız için birini seçer
     */
    public static function run(bool $force = false, array $types = [], ?LegacyDataset $dataset = null, bool $media = false, ?string $mediaDirectory = null, bool $download = false, ?array $brandPatterns = self::ONE_LOGO): ImportReport
    {
        return app(LegacyImporter::class)->run(
            $dataset ?? LegacyFixture::safeDataset(),
            new ImportOptions(
                mediaDirectory: $mediaDirectory ?? sys_get_temp_dir().'/aktarim-medya-yok',
                force: $force,
                media: $media,
                download: $download,
                now: CarbonImmutable::now(),
                brandPatterns: $brandPatterns ?? LegacyMediaCatalog::BRAND_PATTERNS,
            ),
            $types,
        );
    }

    public static function verify(bool $media = false, ?LegacyDataset $dataset = null): ImportReport
    {
        return app(LegacyImporter::class)->verify($dataset ?? LegacyFixture::safeDataset(), new ImportOptions(sys_get_temp_dir().'/aktarim-medya-yok', media: $media));
    }

    /**
     * data.js ve risaleler.js'i (güvenli veriyle) geçici bir dizine yazar; komutların --kaynak seçeneği için.
     */
    public static function sourceDirectory(?LegacyDataset $dataset = null): string
    {
        $dataset ??= LegacyFixture::safeDataset();
        $directory = sys_get_temp_dir().'/aktarim-kaynak-'.bin2hex(random_bytes(4));
        mkdir($directory, 0700, true);
        file_put_contents($directory.'/data.js', $dataset->dataJs());
        file_put_contents($directory.'/risaleler.js', $dataset->risalelerJs());

        return $directory;
    }

    public static function removeDirectory(string $directory): void
    {
        foreach (glob($directory.'/*') ?: [] as $file) {
            is_dir($file) ? self::removeDirectory($file) : @unlink($file);
        }

        @rmdir($directory);
    }

    /**
     * Rapor satırları tür değeri → [kaynak, hedef, eklenen, güncellenen, değişmeyen, atlanan].
     *
     * @return array<string, list<int>>
     */
    public static function summary(ImportReport $report): array
    {
        $summary = [];

        foreach ($report->results() as $result) {
            $summary[$result->type->value] = [$result->source, $result->target, $result->created, $result->updated, $result->unchanged, $result->skipped];
        }

        return $summary;
    }
}
