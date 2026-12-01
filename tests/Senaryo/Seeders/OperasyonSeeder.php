<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Content\ContentType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Article;
use App\Models\Saying;
use App\Support\Backups\BackupStore;
use App\Support\Statistics\ContentStatsRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `operasyon`: Yönetim senaryolarının verisi (tests/senaryolar/operasyon). Parametreler (hepsi isteğe bağlı):
 *   yazilar   list<{baslik, okunma?: int, silinmis?: bool}> yayında makaleler; okunma bu haftaki görüntüleme sayısı
 *             (content_stats_daily'ye yazılır), silinmis true ise çöp kutusundadır
 *   kullanici true ise panel kullanıcısı da kurulur (panel-user tohumunun parametreleri: email, role …)
 * Yanıt: veri.yazilar (başlık → {id, slug, yol}), veri.email, veri.password (kullanıcı varsa).
 */
final class OperasyonSeeder extends ScenarioSeeder
{
    public function run(): void
    {
        // Yedekler dosya sistemindedir (veritabanı sıfırlaması onları silmez): her senaryo boş listeyle başlar.
        File::cleanDirectory(app(BackupStore::class)->root());

        $recorder = app(ContentStatsRecorder::class);
        $articles = [];
        $definitions = $this->parameters['yazilar'] ?? [];

        foreach (is_array($definitions) ? $definitions : [] as $index => $definition) {
            if (! is_array($definition) || ! is_string($definition['baslik'] ?? null)) {
                continue;
            }

            $article = Article::query()->create([
                'title' => $definition['baslik'],
                'body' => [['type' => 'paragraph', 'data' => ['text' => 'Senaryo metni: '.$definition['baslik'].'.']]],
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(5 + (int) $index),
            ]);

            $views = max(0, (int) ($definition['okunma'] ?? 0));

            for ($view = 0; $view < $views; $view++) {
                $recorder->recordView(ContentType::Makale, $article->id, Carbon::now()->subDays($view % 3));
            }

            if (($definition['silinmis'] ?? false) === true) {
                $article->delete();
            }

            $articles[$article->title] = ['id' => $article->id, 'slug' => $article->slug, 'yol' => $article->path()];
        }

        $this->remember('yazilar', $articles);

        $sayings = [];
        $sayingDefinitions = $this->parameters['sozler'] ?? [];

        foreach (is_array($sayingDefinitions) ? $sayingDefinitions : [] as $index => $definition) {
            if (! is_array($definition) || ! is_string($definition['metin'] ?? null)) {
                continue;
            }

            $saying = Saying::query()->create([
                'text' => $definition['metin'],
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(5 + (int) $index),
            ]);

            $likes = max(0, (int) ($definition['begeni'] ?? 0));

            for ($like = 0; $like < $likes; $like++) {
                $recorder->recordLike(ContentType::Soz, $saying->id, Carbon::now()->subDays($like % 3));
            }

            $sayings[$saying->text] = ['id' => $saying->id];
        }

        $this->remember('sozler', $sayings);

        if ($this->bool('kullanici', false)) {
            $user = (new PanelUserSeeder)->withParameters($this->parameters);
            $user->run();

            foreach ($user->facts() as $key => $value) {
                $this->remember($key, $value);
            }
        }
    }
}
