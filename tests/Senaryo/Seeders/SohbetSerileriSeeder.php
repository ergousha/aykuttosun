<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Publishing\ContentStatus;
use App\Models\TalkSeries;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `sohbet-serileri`: sohbet serileri (C6 senaryoları) ve isteğe bağlı bir editör hesabı. Parametreler:
 *   seriler  liste; her öğe: baslik, slug, liste (YouTube liste kimliği/adresi), kanal, spotify, apple,
 *            durum (yayinda | taslak; varsayılan yayinda)
 *   editor   true ise panel-user tohumundaki gibi bir editör (veri.email, veri.password)
 * Yanıt: veri.seriler (slug → kimlik).
 */
final class SohbetSerileriSeeder extends ScenarioSeeder
{
    public function run(): void
    {
        $ids = [];
        $series = $this->parameters['seriler'] ?? [];

        foreach (is_array($series) ? $series : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $draft = ($item['durum'] ?? 'yayinda') === 'taslak';
            $record = TalkSeries::query()->create([
                'title' => (string) ($item['baslik'] ?? 'Senaryo Sohbetleri'),
                'slug' => $item['slug'] ?? null,
                'summary' => (string) ($item['kisa'] ?? 'Senaryo için örnek sohbet serisi.'),
                'description' => ['Bu seri senaryo testi için oluşturuldu.', 'İkinci paragraf.'],
                'youtube_playlist_id' => $item['liste'] ?? null,
                'youtube_channel_url' => $item['kanal'] ?? null,
                'spotify_url' => $item['spotify'] ?? null,
                'apple_podcasts_url' => $item['apple'] ?? null,
                'status' => $draft ? ContentStatus::Draft : ContentStatus::Published,
                'published_at' => $draft ? null : Carbon::now()->subDay(),
            ]);

            $ids[$record->slug] = $record->id;
        }

        $this->remember('seriler', $ids);

        if ($this->bool('editor', false)) {
            $editor = new PanelUserSeeder()->withParameters(['email' => 'editor@ornek.test', 'role' => 'editor']);
            $editor->run();

            foreach ($editor->facts() as $key => $value) {
                $this->remember($key, $value);
            }
        }
    }
}
