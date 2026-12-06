<?php

declare(strict_types=1);

use App\Domain\Content\ContentOrder;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Models\HomeFeaturedItem;
use App\Models\LegacyImport;
use App\Models\Saying;
use Tests\Support\Legacy\LegacyFixture;
use Tests\Support\Legacy\LegacyImports;
use Tests\Support\Legacy\PageText;

/*
| Sadakat (İG §8 "hiçbir veri ve biçim kaybı olmadan", TG §11 adım 4 "biçim kontrolleri"): her içerik türünden örnek
| sayfalarda eski sitenin çizdiği metin (origin/legacy HTML'inin <main> bölümü, tests/Support/Legacy/sayfalar,
| bin/legacy-snapshot üretir) ile aktarımdan sonra yeni sitenin çizdiği metin, boşluklar sadeleştirilerek birebir
| aynıdır. Yalnızca görünen içerik karşılaştırılır; düğmeler, simgeler ve gezinme yeni sitede değişebilir.
*/

const LEGACY_FIDELITY_PROSE = "//article[contains(concat(' ', normalize-space(@class), ' '), ' reader ')]//div[contains(concat(' ', normalize-space(@class), ' '), ' prose ')]";

const LEGACY_FIDELITY_PAGES = [
    'makale/allahin-rahmetinden-umit-kesilir-mi' => ['//h1', LEGACY_FIDELITY_PROSE],
    'makale/kalplerin-anahtari-sukur' => ['//h1', LEGACY_FIDELITY_PROSE],
    'deneme/dervis-kebabi' => ['//h1', LEGACY_FIDELITY_PROSE],
    'deneme/kendinden-eksilmek' => ['//h1', LEGACY_FIDELITY_PROSE],
    'siir/edeb-ya-hu' => ['//h1', LEGACY_FIDELITY_PROSE],
    'siir/sofranin-son-lokmasi' => ['//h1', LEGACY_FIDELITY_PROSE],
    'risale/tevekkul' => ['//h1', "//section[contains(concat(' ', normalize-space(@class), ' '), ' page-head ')]//p", LEGACY_FIDELITY_PROSE],
    'risale/ihsan' => ['//h1', "//section[contains(concat(' ', normalize-space(@class), ' '), ' page-head ')]//p", LEGACY_FIDELITY_PROSE],
    'sohbet/mesnevi' => ['//h1', "//section[contains(concat(' ', normalize-space(@class), ' '), ' page-head ')]//p", "//div[contains(concat(' ', normalize-space(@class), ' '), ' prose ') and contains(concat(' ', normalize-space(@class), ' '), ' mt ')]"],
    'aykut-tosun' => ['//h1', "//section[contains(concat(' ', normalize-space(@class), ' '), ' page-head ')]//p", "//div[contains(concat(' ', normalize-space(@class), ' '), ' bio-top ')]//p", "//span[contains(concat(' ', normalize-space(@class), ' '), ' tag ')]", "//div[contains(concat(' ', normalize-space(@class), ' '), ' prose ') and contains(concat(' ', normalize-space(@class), ' '), ' mt ')]", "//div[contains(concat(' ', normalize-space(@class), ' '), ' verse ')]"],
];

beforeEach(function (): void {
    expect(LegacyImports::run()->ok())->toBeTrue();
});

test('örnek sayfalarda eski sitenin metni ile aktarılmış içeriğin metni birebir aynı', function (): void {
    $differences = [];

    foreach (LEGACY_FIDELITY_PAGES as $path => $selectors) {
        $legacy = (string) file_get_contents(LegacyFixture::root().'/tests/Support/Legacy/sayfalar/'.str_replace('/', '__', $path).'.html');
        $current = (string) $this->get('/'.$path)->assertOk()->getContent();

        foreach ($selectors as $selector) {
            $before = PageText::texts($legacy, $selector);
            $after = PageText::texts($current, $selector);

            expect($before)->not->toBe([], $path.' '.$selector);

            if ($before !== $after) {
                $differences[] = $path.' '.$selector."\n  eski: ".json_encode($before, JSON_UNESCAPED_UNICODE)."\n  yeni: ".json_encode($after, JSON_UNESCAPED_UNICODE);
            }
        }
    }

    expect($differences)->toBe([]);
})->group('TG-DB-12', 'TG-APP-07', 'TG-APP-10');

test('sözler sayfası varsayılan tarih sırasıyla yeniden eskiye, elle sırada eski site sırasıyla gösterir', function (): void {
    $legacy = PageText::texts((string) file_get_contents(LegacyFixture::root().'/tests/Support/Legacy/sayfalar/sozler.html'), "//figure[contains(concat(' ', normalize-space(@class), ' '), ' soz ')]/blockquote");
    $daily = PageText::normalize((string) LegacyFixture::dataset()->dailySaying());

    $current = PageText::texts((string) $this->get('/sozler')->assertOk()->getContent(), "//figure[contains(concat(' ', normalize-space(@class), ' '), ' soz ')]/blockquote");

    expect($legacy)->toHaveCount(54)
        ->and($current)->toHaveCount(55)
        ->and($current[0])->toBe($daily)
        ->and(array_slice($current, 1, 54))->toBe(array_reverse($legacy));

    Saying::setListOrder(ContentOrder::Manual);

    $manual = PageText::texts((string) $this->get('/sozler')->assertOk()->getContent(), "//figure[contains(concat(' ', normalize-space(@class), ' '), ' soz ')]/blockquote");

    expect($manual)->toHaveCount(55)
        ->and(array_slice($manual, 0, 54))->toBe($legacy)
        ->and($manual[54])->toBe($daily);
})->group('TG-DB-12', 'TG-APP-11');

test('ana sayfa Okuma Köşesi eski ana sayfadaki gibi ilk makale, deneme ve şiiri gösterir (K-DD-05)', function (): void {
    $dataset = LegacyFixture::dataset();
    $expected = array_map(
        static fn (string $key): string => PageText::normalize(LegacyDataset::text($dataset->items($key)[0], 'title')),
        ['makaleler', 'denemeler', 'siirler'],
    );

    $html = (string) $this->get('/')->assertOk()->getContent();
    $section = "//section[.//h2[normalize-space(.)='Okuma Köşesi']]";

    expect(PageText::texts($html, $section."//a[contains(concat(' ', normalize-space(@class), ' '), ' card ')]//h3"))->toBe($expected)
        ->and($expected)->toBe(['Allah\'ın Rahmetinden Ümit Kesilir mi?', 'Kendinden Eksilmek', 'Sadâkat Andı'])
        ->and(HomeFeaturedItem::query()->orderBy('sort_order')->get()->map(static fn (HomeFeaturedItem $item): string => $item->content_type->value)->all())
        ->toBe(['makale', 'deneme', 'siir']);
})->group('TG-DB-12', 'TG-TST-10');

test('Okuma Köşesi yalnızca ilk aktarımda ve boşsa yazılır; editörün seçimi korunur, silinirse geri gelmez', function (): void {
    // beforeEach aktarımı yazdı; editör ikisini kaldırır: yeniden aktarım eklemez ("değişmeyen").
    HomeFeaturedItem::query()->where('content_type', 'siir')->delete();
    $again = LegacyImports::run();

    expect($again->result(LegacyType::HomeShowcase)->unchanged)->toBe(3)
        ->and($again->ok())->toBeTrue()
        ->and(HomeFeaturedItem::query()->count())->toBe(2)
        ->and($again->messages()['warnings'])->toContain('Ana sayfa Okuma Köşesi: Şiir "sadakat-andi": Okuma Köşesi\'nde değil (panelde değiştirilmiş olabilir).');

    // Aktarım kaydı yokken Okuma Köşesi panelde doluysa dokunulmaz.
    LegacyImport::query()->where('type', LegacyType::HomeShowcase->value)->delete();
    $third = LegacyImports::run();

    expect($third->result(LegacyType::HomeShowcase)->skipped)->toBe(3)
        ->and(HomeFeaturedItem::query()->count())->toBe(2);
})->group('TG-DB-12');
