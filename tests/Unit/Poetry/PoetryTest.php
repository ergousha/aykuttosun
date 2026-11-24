<?php

declare(strict_types=1);

use App\Domain\Poetry\LegacyPoem;
use App\Domain\Poetry\LegacyPoemConverter;
use App\Domain\Poetry\PoemExcerpt;
use App\Domain\Poetry\PoemParser;
use App\Domain\Poetry\PoemRenderer;
use App\Domain\Poetry\PoemText;

/**
 * Eski assets/app.js reader(…, poem=true): body.split(/\n{2,}/).map(s => "<p>" + esc(s) + "</p>").join("").
 */
function legacyPoemMarkup(string $body): string
{
    return implode('', array_map(
        static fn (string $stanza): string => '<p>'.htmlspecialchars($stanza, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>',
        preg_split('/\n{2,}/', $body) ?: [],
    ));
}

/**
 * @return list<array{slug: string, title: string, body: string}>
 */
function legacyDataJsPoems(): array
{
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/data.js');
    $data = json_decode(substr($source, (int) strpos($source, '{'), (int) strrpos($source, '}') - (int) strpos($source, '{') + 1), true, flags: JSON_THROW_ON_ERROR);

    return $data['siirler'];
}

test('satır sonu mısra, boş satır kıta ayırıcıdır', function (): void {
    $poem = PoemParser::parse("Birinci mısra\nİkinci mısra\n\nÜçüncü mısra\nDördüncü mısra\nBeşinci mısra");

    expect($poem->stanzas)->toBe([
        ['Birinci mısra', 'İkinci mısra'],
        ['Üçüncü mısra', 'Dördüncü mısra', 'Beşinci mısra'],
    ])
        ->and($poem->stanzaCount())->toBe(2)
        ->and($poem->lineCount())->toBe(5)
        ->and($poem->summary())->toBe('2 kıta, 5 mısra')
        ->and($poem->lines())->toHaveCount(5)
        ->and($poem->isEmpty())->toBeFalse();
})->group('TG-APP-10');

test('CRLF ve CR satır sonları, satır sonu boşlukları ve birden çok boş satır normalleşir', function (): void {
    $raw = "\r\n  \r\nEy tâlibim, edeb sana yol olsun,   \r\nİkrârın dilinde değil, hâl olsun,\t\r\n\r\n\r\n \t \r\n\r\nBir kapıya ikrâr verdin\u{00A0}\rAhde vefâ göster\u{2028}Önce kendi kusuruna\n\n";

    $poem = PoemParser::parse($raw);

    expect($poem->stanzas)->toBe([
        ['Ey tâlibim, edeb sana yol olsun,', 'İkrârın dilinde değil, hâl olsun,'],
        ['Bir kapıya ikrâr verdin', 'Ahde vefâ göster', 'Önce kendi kusuruna'],
    ])
        ->and(PoemParser::normalize($raw))->toBe("Ey tâlibim, edeb sana yol olsun,\nİkrârın dilinde değil, hâl olsun,\n\nBir kapıya ikrâr verdin\nAhde vefâ göster\nÖnce kendi kusuruna");
})->group('TG-APP-10');

test('mısralar birleştirilmez, bölünmez; satır içi boşluk ve noktalama korunur, baştaki girinti kırpılır', function (): void {
    $raw = "  Gönül   bir kapıya varınca,\n\t\u{200B}Hû — dedi…\nkısa\n“Sır”";

    expect(PoemParser::parse($raw)->stanzas)->toBe([['Gönül   bir kapıya varınca,', 'Hû — dedi…', 'kısa', '“Sır”']]);
})->group('TG-APP-10');

test('normalleştirme ikinci kez uygulanınca değişmez; boş ve yalnızca boşluk içeren metin boş şiirdir', function (string $raw): void {
    $once = PoemParser::normalize($raw);

    expect(PoemParser::normalize($once))->toBe($once);
})->with([
    'düz' => "a\nb\n\nc",
    'karışık' => "\r\n a \r\r\n\n b\n",
    'tek satır' => 'Tek mısra',
])->group('TG-APP-10');

test('boş metin', function (?string $raw): void {
    $poem = PoemParser::parse($raw);

    expect($poem->isEmpty())->toBeTrue()
        ->and($poem->lineCount())->toBe(0)
        ->and($poem->toText())->toBe('')
        ->and($poem->lines())->toBe([]);
})->with([null, '', "  \n\t\r\n\u{00A0}"])->group('TG-APP-10');

test('geçersiz UTF-8 içeren satır kaybolmaz', function (): void {
    expect(PoemParser::parse(" a\xC3 \nb")->stanzas)->toBe([["a\xC3", 'b']]);
})->group('TG-APP-10');

test('işaretleme eski sitedeki gibidir: kıta başına <p>, mısralar satır sonuyla; imza son kıta; tüm metin kaçışlanır', function (): void {
    $poem = PoemParser::parse("<script>alert('x')</script>\nHakk'a & \"yâr\"\n\nSon kıta");
    $signature = PoemParser::parse("Aykut TOSUN\n16.11.2026");

    expect(PoemRenderer::render($poem, $signature))->toBe(
        '<p>&lt;script&gt;alert(&apos;x&apos;)&lt;/script&gt;'."\n".'Hakk&apos;a &amp; &quot;yâr&quot;</p>'
        .'<p>Son kıta</p>'
        .'<p>Aykut TOSUN'."\n".'16.11.2026</p>'
    )
        ->and(PoemRenderer::render($poem))->not->toContain('Aykut')
        ->and(PoemRenderer::render(new PoemText([])))->toBe('');
})->group('TG-APP-10');

test('liste özeti, açıklama ve JSON-LD metni eski build.js / app.js kurallarıyla', function (): void {
    $poem = PoemParser::parse("Bu yol güle benzemez, dikenle sınar seni,\nHer adımda kırar nefsin gizli saltanatını,\nÜçüncü mısra burada\nDördüncü\n\nAykut TOSUN");

    expect(PoemExcerpt::listExcerpt($poem))->toBe('Bu yol güle benzemez, dikenle sınar seni, Her adımda kırar nefsin gizli saltanatını,…')
        ->and(PoemExcerpt::description($poem))->toBe('Bu yol güle benzemez, dikenle sınar seni, / Her adımda kırar nefsin gizli saltanatını, / Üçüncü mısra burada')
        ->and(PoemExcerpt::structuredText($poem))->toBe($poem->toText())
        ->and(PoemExcerpt::structuredText(PoemParser::parse(str_repeat('ş', 600))))->toBe(str_repeat('ş', 500))
        ->and(PoemExcerpt::excerpt('Kısa **metin**', 90))->toBe('Kısa metin')
        ->and(PoemExcerpt::excerpt(str_repeat('a', 100), 90))->toBe(str_repeat('a', 90).'…');
});

test('eski gövdenin son kıtası imzaysa ayrılır; imza biçimleri ve tarih', function (string $body, string $expectedBody, ?string $signature, ?string $date): void {
    $converted = LegacyPoemConverter::convert($body);

    expect($converted)->toBe(['body' => $expectedBody, 'signature' => $signature])
        ->and(LegacyPoemConverter::signatureDate($converted['signature']))->toBe($date);
})->with([
    'ad + tarih' => ["a\nb\n\nAykut TOSUN\n16.11.2026", "a\nb", "Aykut TOSUN\n16.11.2026", '2026-11-16'],
    'tarih + ad' => ["a\n\n06.10.2026\nAykut TOSUN", 'a', "06.10.2026\nAykut TOSUN", '2026-10-06'],
    'tek satırda' => ["a\n\nAykut TOSUN / 13.09.2026", 'a', 'Aykut TOSUN / 13.09.2026', '2026-09-13'],
    'mahlas notu' => ["a\n\nAykut TOSUN\n(Fakir)", 'a', "Aykut TOSUN\n(Fakir)", null],
    'küçük harf ad' => ["a\n\nAykut Tosun\n02.09.2026", 'a', "Aykut Tosun\n02.09.2026", '2026-09-02'],
    'geçersiz tarih' => ["a\n\nAykut TOSUN\n31.02.2026", 'a', "Aykut TOSUN\n31.02.2026", null],
    'imzasız' => ["a\nb\n\nc\nd", "a\nb\n\nc\nd", null, null],
    'adsız tarih kıtası' => ["a\n\n16.11.2026", "a\n\n16.11.2026", null, null],
    'tek kıta' => ['Aykut TOSUN', 'Aykut TOSUN', null, null],
    'adla başlayan mısra' => ["a\n\nAykut Tosun der ki", "a\n\nAykut Tosun der ki", null, null],
])->group('TG-DB-12');

test('gerçek eski şiirlerin tamamı kayıpsız çevrilir ve eski işaretlemeyle birebir aynı çizilir', function (): void {
    $legacy = legacyDataJsPoems();
    $converted = LegacyPoemConverter::fromDataJs((string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/data.js'));

    expect($converted)->toHaveCount(count($legacy))
        ->and(count($legacy))->toBeGreaterThanOrEqual(12);

    foreach ($legacy as $index => $item) {
        $poem = $converted[$index];
        $legacyStanzas = preg_split('/\n{2,}/', $item['body']) ?: [];
        $rendered = PoemRenderer::render(PoemParser::parse($poem->body), $poem->signature === null ? null : PoemParser::parse($poem->signature));
        $all = PoemParser::parse($poem->fullText());

        expect($poem)->toBeInstanceOf(LegacyPoem::class)
            ->and($poem->slug)->toBe($item['slug'])
            ->and($poem->title)->toBe($item['title'])
            ->and($poem->sortOrder)->toBe($index + 1)
            ->and($poem->fullText())->toBe($item['body'])
            ->and($all->stanzaCount())->toBe(count($legacyStanzas))
            ->and($all->lineCount())->toBe(count(array_filter(explode("\n", $item['body']), static fn (string $line): bool => $line !== '')))
            ->and($rendered)->toBe(legacyPoemMarkup($item['body']));
    }

    $signed = array_values(array_filter($converted, static fn (LegacyPoem $poem): bool => $poem->signature !== null));
    $bySlug = array_column(array_map(static fn (LegacyPoem $poem): array => [$poem->slug, $poem], $converted), 1, 0);

    expect($signed)->toHaveCount(10)
        ->and($bySlug['edeb-ya-hu']->signature)->toBe("Aykut TOSUN\n16.11.2026")
        ->and($bySlug['edeb-ya-hu']->signatureDate)->toBe('2026-11-16')
        ->and($bySlug['ask-aldi-nefsimi']->signature)->toBeNull()
        ->and($bySlug['sadakat-andi']->signature)->toBe("Aykut TOSUN\n(Fakir)");
})->group('TG-APP-10', 'TG-DB-12');

test('bozuk data.js anlaşılır bir hatayla reddedilir', function (string $source): void {
    expect(fn (): array => LegacyPoemConverter::fromDataJs($source))->toThrow(InvalidArgumentException::class);
})->with([
    'nesne yok' => ['window.TD = ;'],
    'geçersiz JSON' => ['window.TD = {siirler: [}];'],
    'eksik alan' => ['window.TD = {"siirler": [{"slug": "a", "title": "A"}]};'],
]);

test('şiiri olmayan data.js boş liste verir', function (): void {
    expect(LegacyPoemConverter::fromDataJs('window.TD = {"sozler": []};'))->toBe([]);
});
