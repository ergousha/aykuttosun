<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Kulliyat\LegacyRisale;
use App\Domain\Kulliyat\LegacyRisaleler;
use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Models\Book;
use App\Models\BookSeries;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Külliyat (Dalga C5): eski sitenin "İrfan Risaleleri" serisi ve dört risalesi (database/legacy/data.js +
 * risaleler.js, LegacyRisaleler ile kayıpsız çevrilir) yayında; eseri olmayan "İlmî ve Tasavvufî Eserler" serisi
 * (sitede "Yakında"). Kapak ve PDF yalnızca yerelde ve testte örnek medyadır (FixtureMedia); hazırlıkta eserler medyasız
 * kurulur ve gerçek kapak/PDF'ler D4 aktarımıyla bağlanır (örnek dosya provada "başka dosya seçili" uyarısı vermesin;
 * K-DE-05).
 *
 * Tekrar çalıştırılabilir: seri ve eserler slug ile aranır (çöp kutusundakiler dahil); var olan kayda ve
 * medyasına dokunulmaz (editörün değişikliği korunur). Üretimde çalışmaz: gerçek veri D4 aktarımıyla gelir.
 */
class KulliyatSeeder extends Seeder
{
    public const string IRFAN_SERIES_SLUG = 'irfan-risaleleri';

    public const string COMING_SOON_SERIES_SLUG = 'ilmi-ve-tasavvufi-eserler';

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $irfan = $this->series(self::IRFAN_SERIES_SLUG, LegacyRisaleler::SERIES_TITLE, 1);
        $this->series(self::COMING_SOON_SERIES_SLUG, 'İlmî ve Tasavvufî Eserler', 2);

        foreach (self::legacyRisaleler() as $risale) {
            $this->book($irfan, $risale);
        }
    }

    /**
     * @return list<LegacyRisale>
     */
    public static function legacyRisaleler(): array
    {
        return LegacyRisaleler::parse(
            (string) file_get_contents(database_path('legacy/data.js')),
            (string) file_get_contents(database_path('legacy/risaleler.js')),
        );
    }

    private function series(string $slug, string $title, int $sortOrder): BookSeries
    {
        $existing = BookSeries::query()->withTrashed()->where('slug', $slug)->first();

        if ($existing instanceof BookSeries) {
            return $existing;
        }

        return BookSeries::query()->create([
            'slug' => $slug,
            'title' => $title,
            'sort_order' => $sortOrder,
            'status' => ContentStatus::Published,
            'published_at' => Carbon::parse('2026-01-01 09:00:00', 'Europe/Istanbul')->utc(),
        ]);
    }

    private function book(BookSeries $series, LegacyRisale $risale): void
    {
        if (Book::query()->withTrashed()->where('slug', $risale->slug)->exists()) {
            return;
        }

        $book = Book::query()->create([
            'series_id' => $series->id,
            'series_number' => $risale->number,
            'sort_order' => $risale->number,
            'slug' => $risale->slug,
            'title' => $risale->title,
            'subtitle' => $risale->subtitle === '' ? null : $risale->subtitle,
            'body' => $risale->blocks,
            'status' => ContentStatus::Published,
            'published_at' => Carbon::parse('2026-01-01 09:00:00', 'Europe/Istanbul')->addDays($risale->number)->utc(),
        ]);

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $book->syncMedia(MediaRole::Cover, FixtureMedia::image('risale-kapak', title: 'Risale kapağı (örnek)', alt: 'Lacivert zemin üzerinde altın çerçeveli risale kapağı'));
        $book->syncMedia(MediaRole::Pdf, FixtureMedia::pdf(title: 'Risale PDF (örnek)'));
    }
}
