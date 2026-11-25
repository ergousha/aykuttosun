<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacyUrl;
use App\Domain\Legacy\LegacyUrlKind;
use App\Domain\Legacy\LegacyUrlMap;
use App\Models\Poem;
use App\Support\Legacy\LegacyUrlChecker;
use Tests\Support\Legacy\LegacyFixture;
use Tests\Support\Legacy\LegacyImports;

/*
| Adres eşlemesi (plan §4.12, TG §11 adım 5): gerçek eski veri aktarılmış veritabanında eski sitenin her dosyası
| (database/legacy/eski-dosyalar.txt) beklendiği gibi açılır: içerik sayfası 301 → doğru başlıklı 200, logolar
| /brand'e 301, simgeler aynı adreste, eski derleme/araç dosyaları 403/404. Rapor docs/eski-adresler.md.
*/

beforeEach(function (): void {
    expect(LegacyImports::run()->ok())->toBeTrue();
    $this->urls = LegacyUrlMap::fromFiles(LegacyUrlMap::parseList((string) file_get_contents(database_path('legacy/eski-dosyalar.txt'))));
});

test('aktarımdan sonra eski sitenin her adresi doğru içeriğe veya 301 ile yeni adrese gider', function (): void {
    $checker = app(LegacyUrlChecker::class);
    $headings = LegacyUrlMap::expectedHeadings(LegacyFixture::dataset());
    $failures = [];
    $pages = 0;

    foreach ($this->urls as $url) {
        $check = $checker->check($url, $headings);

        if (! $check->ok) {
            $failures[] = $url->legacyPath.': '.$check->outcome.' — '.$check->problem;
        }

        $pages += $url->kind === LegacyUrlKind::Page && $check->ok ? 1 : 0;
    }

    // /etkinlikler (D1, site.etkinlikler) de olağan sayfa denetimindedir (K-DE-05).
    expect($failures)->toBe([])
        ->and($pages)->toBe(49)
        ->and($this->urls)->toHaveCount(103);
})->group('TG-DB-12', 'TG-APP-24');

test('içerik sayfasında başlık eski veriyle uyuşmazsa ve sayfa açılmazsa denetim hata verir', function (): void {
    $checker = app(LegacyUrlChecker::class);
    $poem = LegacyUrlMap::map('siir/mirac/index.html');

    expect($checker->check($poem, ['/siir/mirac' => 'Başka Başlık'])->problem)->toBe('başlık "Miraç", beklenen "Başka Başlık"');

    Poem::query()->where('slug', 'mirac')->sole()->forceDelete();

    expect($checker->check($poem)->ok)->toBeFalse()
        ->and($checker->check($poem)->outcome)->toBe('301 → /siir/mirac → 404')
        ->and($checker->check(LegacyUrlMap::map('baska.txt'))->ok)->toBeFalse()
        ->and($checker->check(LegacyUrlMap::map('icons/olmayan.png'))->problem)->toBe('public/icons/olmayan.png yok')
        ->and($checker->check(LegacyUrlMap::map('logo/png/olmayan.png'))->problem)->toBe('beklenen 301 → /brand/png/olmayan.png')
        ->and($checker->check(new LegacyUrl('/yazilar', LegacyUrlKind::Removed, null, ''))->problem)->toBe('kaldırılan dosya 403/404 dönmeli')
        ->and($checker->check(new LegacyUrl('/olmayan-rota', LegacyUrlKind::Route, '/olmayan-rota', ''))->outcome)->toBe('404')
        ->and($checker->check(new LegacyUrl('/yazilar', LegacyUrlKind::Page, '/makaleler', ''))->problem)->toBe('beklenen adres /makaleler, varılan /yazilar')
        ->and($checker->check(new LegacyUrl('/yazilar/', LegacyUrlKind::Page, '/yazilar', ''))->outcome)->toBe('301 → /yazilar → 200');
})->group('TG-DB-12');

test('eski sayfa dosyalarının kendi yolu (/x/index.html) tek 301 ile yeni adrese, oradan doğru içeriğe gider (K-DD-06)', function (): void {
    $pages = array_values(array_filter($this->urls, static fn (LegacyUrl $url): bool => $url->kind === LegacyUrlKind::Page));

    expect($pages)->toHaveCount(49);

    foreach ($pages as $url) {
        $file = rtrim($url->legacyPath, '/').'/index.html';

        $this->get($file)->assertStatus(301)->assertRedirect((string) $url->target);
        $this->get((string) $url->target)->assertOk();
    }

    $this->get('/index.html')->assertStatus(301)->assertRedirect('/');
    $this->get('/makale/kalplerin-anahtari-sukur/index.html?utm_source=eski')->assertStatus(301)
        ->assertRedirect('/makale/kalplerin-anahtari-sukur?utm_source=eski');
    $this->get('/makale/olmayan-yazi/index.html')->assertStatus(301)->assertRedirect('/makale/olmayan-yazi');
    $this->get('/makale/olmayan-yazi')->assertNotFound();
    $this->get('/makale/../index.html')->assertNotFound();
    $this->get('/index.htm')->assertNotFound();
})->group('TG-DB-12', 'TG-TST-10');

test('eski logo adresleri /brand altına kalıcı yönlendirilir; olmayan veya uyumsuz dosya 404', function (): void {
    $this->get('/logo/svg/aykut-tosun-yatay-altin-krem.svg')->assertStatus(301)->assertRedirect('/brand/svg/aykut-tosun-yatay-altin-krem.svg');
    $this->get('/logo/png/aykut-tosun-kare-beyaz.png')->assertStatus(301)->assertRedirect('/brand/png/aykut-tosun-kare-beyaz.png');
    $this->get('/logo/png/aykut-tosun-kare-beyaz.svg')->assertNotFound();
    $this->get('/logo/png/olmayan.png')->assertNotFound();
    $this->get('/logo/gif/aykut-tosun-kare-beyaz.gif')->assertNotFound();
    $this->get('/logo/png/../.env')->assertNotFound();
})->group('TG-DB-12');

test('aktar:adresler denetler, eşleme raporunu ve CSV\'yi yazar; hata varsa sıfırdan farklı çıkar', function (): void {
    $directory = LegacyImports::sourceDirectory();
    $markdown = $directory.'/eski-adresler.md';
    $csv = $directory.'/eski-adresler.csv';

    $this->artisan('aktar:adresler', ['--yaz' => $markdown, '--csv' => $csv, '--kaynak' => $directory])
        ->expectsOutputToContain('103 eski adresin hepsi beklendiği gibi.')
        ->assertExitCode(0);

    expect(file_get_contents($markdown))->toBe(file_get_contents(base_path('docs/eski-adresler.md')))
        ->and(file($csv, FILE_IGNORE_NEW_LINES))->toHaveCount(104)
        ->and((string) file_get_contents($csv))->toContain('/risale/ihsan/,sayfa,/risale/ihsan,"301 → 200","301 → /risale/ihsan → 200",TAMAM');

    Poem::query()->where('slug', 'mirac')->sole()->forceDelete();

    $this->artisan('aktar:adresler', ['--kaynak' => $directory])
        ->expectsOutputToContain('1 eski adres beklendiği gibi açılmadı.')
        ->assertExitCode(1);

    $this->artisan('aktar:adresler', ['--liste' => $directory.'/olmayan.txt'])->assertExitCode(1);
    file_put_contents($directory.'/data.js', 'window.TD = {;');
    $this->artisan('aktar:adresler', ['--kaynak' => $directory])->expectsOutputToContain('data.js okunamadı')->assertExitCode(1);

    LegacyImports::removeDirectory($directory);
})->group('TG-DB-12');
