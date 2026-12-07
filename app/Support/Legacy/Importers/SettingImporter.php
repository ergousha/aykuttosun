<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\ContentHash;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Settings\Settings;
use App\Models\LegacyImport;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\TypeImporter;
use Throwable;

/**
 * Eski data.js "site" nesnesi → site ayarları (B3; K-B3-04): ad, açıklama, karşılama özdeyişi. SettingsSeeder aynı
 * değerleri varsayılan olarak yazar; aktarım ayar yoksa veya kaynakla aynıysa sahiplenir, Admin'in Site › Ayarlar'da
 * değiştirdiği değere --force olmadan dokunmaz (K-D4-03). Boş alanlar (site.sub) aktarılmaz.
 */
final readonly class SettingImporter implements TypeImporter
{
    /** data.js site alanı → ayar anahtarı */
    public const array KEYS = [
        'name' => 'site.name',
        'desc' => 'site.description',
        'motto' => 'site.motto',
    ];

    public function __construct(private Settings $settings) {}

    public function type(): LegacyType
    {
        return LegacyType::Setting;
    }

    /**
     * @return array<string, string> ayar anahtarı → değer
     */
    public static function values(LegacyDataset $dataset): array
    {
        $site = $dataset->site();
        $values = [];

        foreach (self::KEYS as $field => $key) {
            $value = trim($site[$field] ?? '');

            if ($value !== '') {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    public function import(LegacyDataset $dataset, ImportContext $context): void
    {
        $result = $context->result($this->type());

        foreach (self::values($dataset) as $key => $value) {
            try {
                $entry = $context->ledger->entry($this->type(), $key);
                $current = $this->settings->get($key);
                $currentHash = ContentHash::of(['value' => $current]);
                $untouched = $entry instanceof LegacyImport
                    ? ($entry->target_hash !== null && hash_equals($entry->target_hash, $currentHash))
                    : in_array($current, [null, '', $value], true);

                if (! $untouched && ! $context->options->force) {
                    $result->skipped++;
                    $result->warn($key.': panelde değiştirilmiş; dokunulmadı (üzerine yazmak için --force).');

                    continue;
                }

                if ($current === $value) {
                    $result->unchanged++;
                } else {
                    $this->settings->set($key, $value);

                    if (! $entry instanceof LegacyImport && ($current === null || $current === '')) {
                        $result->created++;
                    } else {
                        $result->updated++;
                    }
                }

                $context->ledger->record($this->type(), $key, null, ContentHash::of(['value' => $value]), ContentHash::of(['value' => $value]));
            } catch (Throwable $exception) {
                $result->fail($key.': '.$exception->getMessage());
            }
        }
    }

    public function verify(LegacyDataset $dataset, ImportContext $context): void
    {
        $result = $context->result($this->type());
        $result->source = 0;
        $result->target = 0;
        $result->formatChecked = 0;

        foreach (self::values($dataset) as $key => $value) {
            $result->source++;
            $current = $this->settings->get($key);

            if ($current === null) {
                $result->fail($key.': ayar yok.');

                continue;
            }

            $result->target++;
            $entry = $context->ledger->entry($this->type(), $key);

            if ($current === $value) {
                $result->formatChecked++;
            } elseif ($entry instanceof LegacyImport && ($entry->target_hash === null || ! hash_equals($entry->target_hash, ContentHash::of(['value' => $current])))) {
                $result->warn($key.': panelde değiştirilmiş; içerik denetimi atlandı.');
            } else {
                $result->fail($key.': değer kaynakla aynı değil.');
            }
        }
    }
}
