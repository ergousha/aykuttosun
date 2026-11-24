<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Media\MediaRole;
use App\Domain\Poetry\LegacyPoemConverter;
use App\Domain\Publishing\ContentStatus;
use App\Models\Poem;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Database\Seeder;

/**
 * Şiirler (Dalga C3): yerel ve test ortamında eski sitenin şiirleri (database/legacy/data.js, LegacyPoemConverter
 * ile; eski sıra ve imzalarıyla, yayında), sesli bir şiir ("Edeb Yâ Hû", örnek MP3) ve bir taslak. Üretimde hiçbir
 * şey eklemez: gerçek aktarım D4'ün işidir (K-A2-16).
 *
 * Tekrar çalıştırılabilir: kayıtlar slug ile anahtarlanır; var olan (çöp kutusundaki dahil) şiire dokunulmaz,
 * editörün değişikliği korunur.
 */
class PoemSeeder extends Seeder
{
    public const string AUDIO_SLUG = 'edeb-ya-hu';

    public const string DRAFT_SLUG = 'seher-vakti';

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $source = (string) file_get_contents(database_path('legacy/data.js'));

        foreach (LegacyPoemConverter::fromDataJs($source) as $legacy) {
            $poem = $this->seed($legacy->slug, [
                'title' => $legacy->title,
                'body' => $legacy->body,
                'signature' => $legacy->signature,
                'sort_order' => $legacy->sortOrder,
                'status' => ContentStatus::Published,
                'published_at' => $this->publishedAt($legacy->signatureDate, $legacy->sortOrder),
            ]);

            if ($poem instanceof Poem && $legacy->slug === self::AUDIO_SLUG) {
                $poem->syncMedia(MediaRole::Audio, FixtureMedia::audio(title: $legacy->title.' – seslendirme'));
            }
        }

        $this->seed(self::DRAFT_SLUG, [
            'title' => 'Seher Vakti',
            'body' => "Seher vakti bir kapı aralanır,\nGönül sessizce secdeye varır,\nGecenin son yıldızı da kaybolur,\nHakk'tan gelen nûr ile sabah olur.\n\n"
                ."Bir damla yaş düşer kalbin içine,\nBir ses çağırır seni hakikate,\nKalk ey gönül, gaflet uykusundan,\nRahmet yağar bu vaktin kapısından.",
            'signature' => 'Aykut TOSUN',
            'status' => ContentStatus::Draft,
        ]);
    }

    /**
     * Yalnızca yoksa oluşturur; oluşturduğunu döndürür.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function seed(string $slug, array $attributes): ?Poem
    {
        if (Poem::withTrashed()->where('slug', $slug)->exists()) {
            return null;
        }

        return Poem::query()->create(['slug' => $slug, ...$attributes]);
    }

    /**
     * İmzadaki tarih (öğlen, İstanbul); tarihsiz şiirlerde eski sıraya göre geçmiş bir tarih.
     */
    private function publishedAt(?string $signatureDate, int $sortOrder): CarbonImmutable
    {
        if ($signatureDate !== null) {
            return CarbonImmutable::parse($signatureDate.' 12:00', 'Europe/Istanbul')->utc();
        }

        return CarbonImmutable::parse('2026-07-01 12:00', 'Europe/Istanbul')->addDays($sortOrder)->utc();
    }
}
