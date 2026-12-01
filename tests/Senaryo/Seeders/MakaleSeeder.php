<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Blocks\LegacyTextConverter;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Article;
use App\Models\Essay;
use App\Models\Media;
use App\Models\Writing;
use App\Support\Media\MediaUploader;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `makale` (C2, tests/senaryolar/icerik/makale.feature): makale/deneme ve isteğe bağlı panel kullanıcısı tek tohumda
 * (her tohum veritabanını sıfırlar). Parametreler (hepsi isteğe bağlı):
 *   simdi      ISO 8601; tohum bu anda çalışır (zamanlanmış yazının "ileri tarih" kuralı için)
 *   yazilar    liste: {baslik, tur: makale|deneme, durum: yayinda|zamanlanmis|taslak, yayin (ISO), tarih (Y-m-d),
 *              sira, ses (bool), pdf (bool), arapca (metin), bolumler (bölüm başlıkları listesi), govde (eski biçim)}
 *   kullanici  {email, role}: PanelUserSeeder ile aynı hesap
 *   pdf_kutuphanede     true: örnek PDF medya kütüphanesine yüklenir (PDF'ten taslak)
 *   gorsel_kutuphanede  true: örnek görsel medya kütüphanesine yüklenir (zengin metin görsel ekleme)
 * Yanıt: veri.yazilar (başlık → adres), veri.email/password (kullanıcı varsa), veri.pdf_basligi, veri.gorsel_basligi.
 */
final class MakaleSeeder extends ScenarioSeeder
{
    public const string PDF_TITLE = 'Örnek makale PDF';

    public const string IMAGE_TITLE = 'Sohbet Meclisi Görseli';

    public function run(): void
    {
        $now = $this->parameters['simdi'] ?? null;

        if (is_string($now) && $now !== '') {
            Carbon::setTestNow(CarbonImmutable::parse($now));
        }

        try {
            $this->seedWritings();
        } finally {
            Carbon::setTestNow();
        }

        $user = $this->parameters['kullanici'] ?? null;

        if (is_array($user)) {
            /** @var array<string, mixed> $user */
            $panelUser = new PanelUserSeeder()->withParameters($user);
            $panelUser->run();

            foreach ($panelUser->facts() as $key => $value) {
                $this->remember($key, $value);
            }
        }

        if ($this->bool('pdf_kutuphanede', false)) {
            $this->remember('pdf_basligi', $this->upload(MediaType::Pdf, 'ornek-makale.pdf', self::PDF_TITLE)->title);
        }

        if ($this->bool('gorsel_kutuphanede', false)) {
            $image = app(MediaUploader::class)->upload(
                FixtureMedia::path('kapak.jpg'),
                'kapak.jpg',
                ['title' => self::IMAGE_TITLE, 'alt' => 'Lacivert zemin üzerinde hilal'],
                MediaType::Image,
            );
            $this->remember('gorsel_basligi', $image->title);
        }
    }

    private function seedWritings(): void
    {
        $items = $this->parameters['yazilar'] ?? [];
        $paths = [];

        foreach (is_array($items) ? $items : [] as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $writing = $this->writing($item, $index);
            $paths[$writing->title] = $writing->path();
        }

        $this->remember('yazilar', $paths);
    }

    /**
     * @param  array<mixed>  $item
     */
    private function writing(array $item, int $index): Writing
    {
        $class = ($item['tur'] ?? 'makale') === 'deneme' ? Essay::class : Article::class;
        $title = is_string($item['baslik'] ?? null) ? $item['baslik'] : 'Senaryo Makalesi '.($index + 1);
        $status = match ($item['durum'] ?? 'yayinda') {
            'zamanlanmis' => ContentStatus::Scheduled,
            'taslak' => ContentStatus::Draft,
            default => ContentStatus::Published,
        };
        $publishedAt = is_string($item['yayin'] ?? null)
            ? CarbonImmutable::parse($item['yayin'])->utc()
            : ($status === ContentStatus::Draft ? null : CarbonImmutable::now()->subDay());

        $writing = $class::query()->create([
            'title' => $title,
            'signed_at' => is_string($item['tarih'] ?? null) ? $item['tarih'] : null,
            'status' => $status,
            'published_at' => $publishedAt,
            'sort_order' => is_int($item['sira'] ?? null) ? $item['sira'] : 0,
            'body' => $this->body($item),
        ]);

        if (($item['ses'] ?? false) === true) {
            $writing->syncMedia(MediaRole::Audio, $this->upload(MediaType::Audio, 'sessiz.mp3', $title.' (ses)'));
        }

        if (($item['pdf'] ?? false) === true) {
            $writing->syncMedia(MediaRole::Pdf, $this->upload(MediaType::Pdf, 'ornek-makale.pdf', $title.' (PDF)'));
        }

        return $writing;
    }

    /**
     * @param  array<mixed>  $item
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private function body(array $item): array
    {
        $source = is_string($item['govde'] ?? null) ? $item['govde'] : 'Sabır, Allah’ın takdirine rıza ile yürümeye devam etmektir.';
        $blocks = LegacyTextConverter::fromBody($source);

        foreach (is_array($item['bolumler'] ?? null) ? $item['bolumler'] : [] as $heading) {
            if (is_string($heading)) {
                $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => $heading]];
                $blocks[] = ['type' => 'paragraph', 'data' => ['text' => str_repeat($heading.' bölümünün metni. ', 60)]];
            }
        }

        if (is_string($item['arapca'] ?? null)) {
            $blocks[] = ['type' => 'arabic', 'data' => ['text' => $item['arapca']]];
        }

        foreach (is_array($item['dipnotlar'] ?? null) ? $item['dipnotlar'] : [] as $footnote) {
            if (is_array($footnote) && is_int($footnote['no'] ?? null) && is_string($footnote['metin'] ?? null)) {
                $blocks[] = ['type' => 'footnote', 'data' => ['number' => $footnote['no'], 'text' => $footnote['metin']]];
            }
        }

        return $blocks;
    }

    private function upload(MediaType $type, string $file, string $title): Media
    {
        return app(MediaUploader::class)->upload(FixtureMedia::path($file), $file, ['title' => $title], $type);
    }
}
