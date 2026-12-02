<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Media;
use App\Support\Media\MediaUploader;
use Database\Seeders\Modules\SiteShellSeeder;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `kulliyat`: külliyat senaryolarının verisi (tests/senaryolar/kulliyat). Parametreler (hepsi isteğe bağlı):
 *   seri         eserli serinin adı (varsayılan "İrfan Risaleleri")
 *   eserler      list<{baslik, alt_baslik?, pdf?: bool, ses?: bool}> (varsayılan: PDF'li "İhsan")
 *   yakinda      eseri olmayan serinin adı (boş: yok)
 *   kutuphane_pdf kütüphaneye bağlanmamış örnek PDF yüklensin mi (PDF'ten taslak senaryosu)
 *   editor       true ise panel kullanıcısı da kurulur (panel-user tohumunun parametreleri: email, role …)
 * Gövde: bölüm başlıkları, kaynaklı alıntı, beyit, maddeli liste ve imza (ALINTI, KAYNAK, BEYIT_ILK_MISRA).
 * Yanıt: veri.eserler (başlık → {id, slug}), veri.email, veri.password (editor ise).
 */
final class KulliyatSeeder extends ScenarioSeeder
{
    public const string ALINTI = '"Allah\'a, O\'nu görüyormuşçasına kulluk etmendir."';

    public const string KAYNAK = 'Buhârî, Îmân, 37; Müslim, Îmân, 1';

    public const string BEYIT_ILK_MISRA = 'Gel, gel, ne olursan ol yine gel,';

    public function run(): void
    {
        app(SiteShellSeeder::class)->run(app(Settings::class));

        $series = $this->series($this->string('seri', 'İrfan Risaleleri'), 1);
        $books = [];

        foreach ($this->books() as $number => $definition) {
            $book = Book::query()->create([
                'series_id' => $series->id,
                'series_number' => $number + 1,
                'title' => $definition['baslik'],
                'subtitle' => $definition['alt_baslik'] ?? null,
                'body' => self::body(),
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(10 - $number),
            ]);

            if (($definition['pdf'] ?? true) === true) {
                $book->syncMedia(MediaRole::Pdf, $this->upload('ornek-makale.pdf', MediaType::Pdf, 'Risale PDF'));
            }

            if (($definition['ses'] ?? false) === true) {
                $book->syncMedia(MediaRole::Audio, $this->upload('sessiz.mp3', MediaType::Audio, 'Risale sesi'));
            }

            $books[$book->title] = ['id' => $book->id, 'slug' => $book->slug];
        }

        $comingSoon = $this->string('yakinda', '');

        if ($comingSoon !== '') {
            $this->series($comingSoon, 2);
        }

        if ($this->bool('kutuphane_pdf', false)) {
            $this->upload('ornek-makale.pdf', MediaType::Pdf, 'Örnek risale PDF');
        }

        if ($this->bool('editor', false)) {
            $user = (new PanelUserSeeder)->withParameters($this->parameters);
            $user->run();

            foreach ($user->facts() as $key => $value) {
                $this->remember($key, $value);
            }
        }

        $this->remember('eserler', $books);
    }

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function body(): array
    {
        return [
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş']],
            ['type' => 'paragraph', 'data' => ['text' => 'İnsan, çoğu zaman yaptığı işlerin başkaları tarafından görülmesini önemser.']],
            ['type' => 'quote', 'data' => ['text' => self::ALINTI, 'source' => self::KAYNAK]],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => '1. İmanın Ufku: İhsan']],
            ...array_fill(0, 12, ['type' => 'paragraph', 'data' => ['text' => 'Bir tohumun içinde nasıl koca bir ağacın bütün imkânları gizliyse, kalbe yerleşen iman hakikatinin içinde de insanı olgunlaştıracak nice mertebeler saklıdır.']]),
            ['type' => 'couplet', 'data' => ['text' => self::BEYIT_ILK_MISRA."\nİster kâfir, ister mecûsî, ister puta tapan ol yine gel."]],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Kaynakça']],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Kur\'ân-ı Kerîm', 'Sahîh-i Buhârî']]],
            ...array_fill(0, 12, ['type' => 'paragraph', 'data' => ['text' => 'Zira insanın en büyük yolculuğu, Allah\'ın varlığına iman etmekten sonra, O\'nun huzurunda yaşamayı öğrenmesidir.']]),
            ['type' => 'signature', 'data' => ['author' => 'Aykut TOSUN', 'date' => '']],
        ];
    }

    /**
     * @return list<array{baslik: string, alt_baslik?: string, pdf?: bool, ses?: bool}>
     */
    private function books(): array
    {
        $books = $this->parameters['eserler'] ?? null;

        if (! is_array($books)) {
            return [['baslik' => 'İhsan', 'alt_baslik' => 'Allah\'ı Görüyormuşçasına Yaşamak', 'pdf' => true]];
        }

        /** @var list<array{baslik: string, alt_baslik?: string, pdf?: bool, ses?: bool}> */
        return array_values(array_filter($books, static fn (mixed $book): bool => is_array($book) && is_string($book['baslik'] ?? null)));
    }

    private function series(string $title, int $sortOrder): BookSeries
    {
        return BookSeries::query()->create([
            'title' => $title,
            'sort_order' => $sortOrder,
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now()->subMonth(),
        ]);
    }

    /**
     * Senaryo konteynerinde medya diski gerçek public/media'dır (tmpfs); FixtureMedia orada yüklemez, dosya
     * doğrudan MediaUploader ile (aynı denetimlerle) yüklenir.
     */
    private function upload(string $file, MediaType $type, string $title): Media
    {
        return app(MediaUploader::class)->upload(FixtureMedia::path($file), $file, ['title' => $title], $type);
    }
}
