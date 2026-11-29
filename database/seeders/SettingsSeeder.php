<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Settings\Settings;
use Illuminate\Database\Seeder;

/**
 * Varsayılan ayarlar. Var olan değerlerin üzerine yazmaz (tekrar çalıştırılabilir; üretimde de güvenli).
 * Site adı ve sözü eski sitenin verisinden (database/legacy/data.js) okunur.
 */
class SettingsSeeder extends Seeder
{
    public const string LEGACY_DATA = 'legacy/data.js';

    public function run(Settings $settings): void
    {
        // migrate:fresh sonrası önbellekte eski ayarlar kalmış olabilir.
        $settings->flush();

        $legacy = $this->legacySite();

        $defaults = [
            'site.name' => $legacy['name'] ?? 'Aykut Tosun',
            'site.motto' => $legacy['motto'] ?? '',
            'site.description' => $legacy['desc'] ?? '',
            'footer.motto_signature' => 'Aykut Tosun',
            'footer.copyright' => 'Bu sitedeki tüm içerikler (yazılar, görseller, videolar, ses kayıtları) eser sahibinin izni olmaksızın kopyalanamaz, çoğaltılamaz, yayımlanamaz. 5846 sayılı FSEK kapsamında tüm hakları saklıdır.',
            'footer.note' => '',
            'trash.retention_days' => 30,
            'participants.anonymize_after_months' => 12,
            'whatsapp.enabled' => false,
        ];

        foreach ($defaults as $key => $value) {
            $settings->setDefault($key, $value);
        }
    }

    /**
     * @return array<string, string> eski data.js'teki "site" nesnesinin dizgi alanları
     */
    private function legacySite(): array
    {
        $path = database_path(self::LEGACY_DATA);

        if (! is_file($path)) {
            return [];
        }

        $source = (string) file_get_contents($path);

        if (preg_match('/"site"\s*:\s*\{(.*?)\n\s*\}/s', $source, $block) !== 1) {
            return [];
        }

        preg_match_all('/"(\w+)"\s*:\s*("(?:[^"\\\\]|\\\\.)*")/', $block[1], $pairs, PREG_SET_ORDER);

        $site = [];

        foreach ($pairs as [, $key, $json]) {
            $value = json_decode($json, true);

            if (is_string($value) && $value !== '') {
                $site[$key] = $value;
            }
        }

        return $site;
    }
}
