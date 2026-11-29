<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Talks\LegacyTalkSeries;
use App\Models\TalkSeries;
use Illuminate\Database\Seeder;

/**
 * Sohbet serileri (C6): eski sitenin dört serisi (database/legacy/data.js "sohbetler") her ortamda — gerçek, yayındaki
 * site içeriğidir; yalnızca yerel geliştirmede ek olarak oynatma listesi ve podcast bağlantısı olmayan bir örnek
 * seri (bilgi kartı yolu). Tekrar çalıştırılabilir: slug'ı (çöp kutusundakiler dahil) var olan seri atlanır, editörün
 * değiştirdiği kaydın üzerine yazılmaz.
 */
class TalkSeriesSeeder extends Seeder
{
    public const string LEGACY_DATA = 'legacy/data.js';

    /** Yalnızca yerel: bilgi kartı (oynatma listesi yok) ve podcast'siz seri. */
    public const array DEVELOPMENT_SERIES = [
        'slug' => 'hikmet-halkasi',
        'title' => 'Hikmet Halkası (örnek seri)',
        'summary' => 'Haftalık hikmet okumaları ve gönül sohbetleri.',
        'description' => [
            'Hikmet Halkası, geliştirme ortamı için eklenmiş örnek bir seridir. Oynatma listesi tanımlı olmadığından sayfasında gömülü oynatıcı yerine YouTube kanalına yönlendiren bilgi kartı görünür.',
            'Podcast bağlantısı da olmadığı için Podcastler sayfasında listelenmez.',
        ],
    ];

    public function run(): void
    {
        foreach (self::legacySeries() as $position => $item) {
            $this->seed(LegacyTalkSeries::toAttributes($item, $position));
        }

        if (app()->environment('local')) {
            $this->seed([...self::DEVELOPMENT_SERIES, 'sort_order' => 0]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function legacySeries(): array
    {
        $path = database_path(self::LEGACY_DATA);

        return is_file($path) ? LegacyTalkSeries::fromDataJs((string) file_get_contents($path)) : [];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seed(array $attributes): void
    {
        if (TalkSeries::query()->withTrashed()->where('slug', $attributes['slug'])->exists()) {
            return;
        }

        new TalkSeries($attributes)->publish();
    }
}
