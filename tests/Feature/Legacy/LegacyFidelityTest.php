<?php

declare(strict_types=1);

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

test('sözler sayfası eski sitedeki sözleri aynı sırayla gösterir; günün sözü sona eklenir', function (): void {
    $legacy = PageText::texts((string) file_get_contents(LegacyFixture::root().'/tests/Support/Legacy/sayfalar/sozler.html'), "//figure[contains(concat(' ', normalize-space(@class), ' '), ' soz ')]/blockquote");
    $current = PageText::texts((string) $this->get('/sozler')->assertOk()->getContent(), "//figure[contains(concat(' ', normalize-space(@class), ' '), ' soz ')]/blockquote");

    expect($legacy)->toHaveCount(54)
        ->and(array_slice($current, 0, 54))->toBe($legacy)
        ->and($current)->toHaveCount(55)
        ->and($current[54])->toBe(PageText::normalize((string) LegacyFixture::dataset()->dailySaying()));
})->group('TG-DB-12', 'TG-APP-11');
