<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Blocks\LegacyTextConverter;
use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Models\Article;
use App\Models\Essay;
use App\Models\Writing;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Database\Seeder;
use JsonException;

/**
 * Makale ve deneme örnekleri (C2). Üretimde hiçbir şey eklemez (K-A2-16); asıl aktarım D4'tedir.
 *
 * - Eski sitenin makaleleri ve denemeleri (database/legacy/data.js) LegacyTextConverter::fromBody ile, yayında;
 *   makalelerde tarih → signed_at ve yayın tarihi (09:00 İstanbul), denemelerde sıra → sort_order.
 * - Örnek bir makale: bütün blok türleri, içindekiler, ses ve PDF (FixtureMedia); bir zamanlanmış (7 gün sonra
 *   09:00) ve bir taslak makale.
 *
 * Kayıtlar slug ile tanınır: var olan (çöp kutusundakiler dahil) kayda dokunulmaz, ikinci çalıştırma kopya
 * üretmez ve editörün değişikliklerinin üzerine yazmaz.
 */
class YazilarSeeder extends Seeder
{
    public const string LEGACY_DATA = 'legacy/data.js';

    public const string SAMPLE_SLUG = 'sabrin-kiymeti';

    public const string SCHEDULED_SLUG = 'tevekkul-ve-gayret';

    public const string DRAFT_SLUG = 'kanaat-uzerine';

    private const string ESSAY_PUBLISHED_AT = '2026-06-01 09:00:00';

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $legacy = self::legacyWritings();

        foreach ($legacy['makaleler'] as $index => $item) {
            $date = $item['tarih'] ?? null;
            $this->seed(Article::class, [
                'slug' => $item['slug'],
                'title' => $item['title'],
                'body' => LegacyTextConverter::fromBody($item['body']),
                'signed_at' => $date,
                'status' => ContentStatus::Published,
                'published_at' => self::istanbul(($date ?? '2026-01-01').' 09:00:00'),
                'sort_order' => $index + 1,
            ]);
        }

        foreach ($legacy['denemeler'] as $index => $item) {
            $this->seed(Essay::class, [
                'slug' => $item['slug'],
                'title' => $item['title'],
                'body' => LegacyTextConverter::fromBody($item['body']),
                'status' => ContentStatus::Published,
                'published_at' => self::istanbul(self::ESSAY_PUBLISHED_AT),
                'sort_order' => $index + 1,
            ]);
        }

        $sample = $this->seed(Article::class, self::sampleArticle());

        if ($sample instanceof Article) {
            $sample->syncMedia(MediaRole::Audio, FixtureMedia::audio(title: 'Sabrın Kıymeti (seslendirme)'));
            $sample->syncMedia(MediaRole::Pdf, FixtureMedia::pdf(title: 'Sabrın Kıymeti (PDF)'));
        }

        $this->seed(Article::class, [
            'slug' => self::SCHEDULED_SLUG,
            'title' => 'Tevekkül ve Gayret',
            'subtitle' => 'Sebeplere sarılıp sonucu Allah’a bırakmak',
            'body' => LegacyTextConverter::fromBody("Tevekkül, elini işten çekmek değil; işini yapıp kalbini Allah’a bağlamaktır.\n\n## Devesini bağla\n\nResûlullah ﷺ, devesini bağlamadan tevekkül ettiğini söyleyen bedeviye “Önce bağla, sonra tevekkül et.” buyurmuştur.\n\n## Kalbin sükûneti\n\nGayret eden ve sonucu Rabbine bırakan kul, ne başarıda şımarır ne de sıkıntıda ümitsizliğe düşer."),
            'status' => ContentStatus::Scheduled,
            'published_at' => CarbonImmutable::now('Europe/Istanbul')->addDays(7)->setTime(9, 0)->utc(),
        ]);

        $this->seed(Article::class, [
            'slug' => self::DRAFT_SLUG,
            'title' => 'Kanaat Üzerine',
            'body' => LegacyTextConverter::fromBody("Kanaat, azla yetinmek değil; verilene razı olup verene şükretmektir.\n\n*Bu yazı henüz taslaktır.*"),
            'status' => ContentStatus::Draft,
        ]);
    }

    /**
     * Eski data.js'teki makaleler ve denemeler.
     *
     * @return array{makaleler: list<array{slug: string, title: string, body: string, tarih?: string, pdf?: string}>, denemeler: list<array{slug: string, title: string, body: string, tarih?: string, pdf?: string}>}
     */
    public static function legacyWritings(): array
    {
        $result = ['makaleler' => [], 'denemeler' => []];
        $path = database_path(self::LEGACY_DATA);
        $source = is_file($path) ? (string) file_get_contents($path) : '';
        $start = strpos($source, '{');
        $end = strrpos($source, '}');

        if ($start === false || $end === false) {
            return $result;
        }

        try {
            $data = json_decode(substr($source, $start, $end - $start + 1), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $result;
        }

        foreach (array_keys($result) as $key) {
            $items = is_array($data) && is_array($data[$key] ?? null) ? $data[$key] : [];

            foreach ($items as $item) {
                if (is_array($item) && is_string($item['slug'] ?? null) && is_string($item['title'] ?? null) && is_string($item['body'] ?? null)) {
                    /** @var array{slug: string, title: string, body: string, tarih?: string, pdf?: string} $item */
                    $result[$key][] = $item;
                }
            }
        }

        return $result;
    }

    /**
     * @param  class-string<Writing>  $class
     * @param  array<string, mixed>  $attributes  "slug" zorunlu
     */
    private function seed(string $class, array $attributes): ?Writing
    {
        if ($class::query()->withTrashed()->where('slug', $attributes['slug'])->exists()) {
            return null;
        }

        return $class::query()->create($attributes);
    }

    private static function istanbul(string $dateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($dateTime, 'Europe/Istanbul')->utc();
    }

    /**
     * @return array<string, mixed>
     */
    private static function sampleArticle(): array
    {
        $blocks = [
            ['type' => 'paragraph', 'data' => ['text' => 'Sabır, başa gelene katlanmaktan ibaret değildir; **Allah’ın takdirine rıza** ile O’nun rızasına doğru yürümeye devam etmektir. Sabreden kul, sıkıntının içinde bile *ümidini* kaybetmez.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Kur’ân’da sabır']],
            ['type' => 'paragraph', 'data' => ['text' => 'Kur’ân-ı Kerîm, sabrı müminin en güçlü azığı olarak anar ve sabredenlere Allah’ın beraberliğini müjdeler.[1]']],
            ['type' => 'arabic', 'data' => ['text' => 'يَا أَيُّهَا الَّذِينَ آمَنُوا اسْتَعِينُوا بِالصَّبْرِ وَالصَّلَاةِ إِنَّ اللَّهَ مَعَ الصَّابِرِينَ']],
            ['type' => 'quote', 'data' => ['text' => 'Ey iman edenler! Sabır ve namazla yardım isteyin. Şüphesiz Allah sabredenlerle beraberdir.', 'source' => 'Bakara, 2/153']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Sabrın üç hâli']],
            ['type' => 'paragraph', 'data' => ['text' => 'İslâm âlimleri sabrı üç kısımda ele alır:']],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['İbadetlere devamda sabır', 'Günahlardan uzak durmada sabır', 'Musibetlere karşı sabır']]],
            ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Musibet anında']],
            ['type' => 'paragraph', 'data' => ['text' => 'Resûlullah ﷺ “Asıl sabır, musibetin ilk anındaki sabırdır.” buyurmuştur.[2]']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Gönül dilinde sabır']],
            ['type' => 'couplet', 'data' => ['text' => "Sabr ile koruk helva olur\nDut yaprağı atlas olur"]],
            ['type' => 'paragraph', 'data' => ['text' => 'Rabbim bizi darlıkta sabreden, bollukta şükreden kullarından eylesin.']],
            ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun', 'date' => '20.11.2026']],
            ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Bakara, 2/153; Âl-i İmrân, 3/200.']],
            ['type' => 'footnote', 'data' => ['number' => 2, 'text' => 'Buhârî, Cenâiz, 32; Müslim, Cenâiz, 14.']],
        ];

        return [
            'slug' => self::SAMPLE_SLUG,
            'title' => 'Sabrın Kıymeti',
            'subtitle' => 'Darlıkta da genişlikte de Allah’a yönelmek',
            'body' => $blocks,
            'signed_at' => '2026-11-20',
            'status' => ContentStatus::Published,
            'published_at' => self::istanbul('2026-11-20 09:00:00'),
            'sort_order' => 0,
        ];
    }
}
