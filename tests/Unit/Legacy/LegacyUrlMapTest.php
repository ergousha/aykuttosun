<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacyUrl;
use App\Domain\Legacy\LegacyUrlKind;
use App\Domain\Legacy\LegacyUrlMap;
use Tests\Support\Legacy\LegacyFixture;

/*
| Eski sitenin her dosyasının adresi sınıflandırılır (plan §4.12, TG §11 adım 5); eşlenmemiş dosya kalmaz ve
| docs/eski-adresler.md güncel. Gerçek isteklerle doğrulama tests/Feature/Legacy/LegacyUrlMappingTest'te.
*/

function legacyUrlList(): array
{
    return LegacyUrlMap::parseList((string) file_get_contents(LegacyFixture::root().'/database/legacy/eski-dosyalar.txt'));
}

test('eski dalın her dosyası eşlenir: 49 sayfa, logolar yönlendirme, simgeler aynı adreste', function (): void {
    $urls = LegacyUrlMap::fromFiles(legacyUrlList());
    $byKind = [];

    foreach ($urls as $url) {
        $byKind[$url->kind->value][] = $url->legacyPath;
    }

    expect($byKind[LegacyUrlKind::Unmapped->value] ?? [])->toBe([])
        ->and($byKind[LegacyUrlKind::Page->value])->toHaveCount(49)
        ->and($byKind[LegacyUrlKind::Redirect->value])->toHaveCount(26)
        ->and($byKind[LegacyUrlKind::Asset->value])->toHaveCount(9)
        ->and($byKind[LegacyUrlKind::Route->value])->toBe(['/manifest.webmanifest', '/robots.txt', '/sitemap.xml', '/sw.js'])
        ->and($byKind[LegacyUrlKind::Removed->value])->toContain('/assets/data.js', '/404.html', '/tools/build.js', '/.htaccess', '/Siteyi Yerelde Ac.bat');

    $paths = array_column(array_map(static fn (LegacyUrl $url): array => (array) $url, $urls), null, 'legacyPath');

    expect(LegacyUrlMap::map('makale/kalplerin-anahtari-sukur/index.html'))
        ->toEqual(new LegacyUrl('/makale/kalplerin-anahtari-sukur/', LegacyUrlKind::Page, '/makale/kalplerin-anahtari-sukur', 'Sayfa; eğik çizgili eski adres kalıcı olarak (301) eğik çizgisize gider'))
        ->and($paths['/']['target'])->toBe('/')
        ->and($paths['/logo/svg/aykut-tosun-yatay-altin-krem.svg']['target'])->toBe('/brand/svg/aykut-tosun-yatay-altin-krem.svg')
        ->and($paths['/icons/og-image.png']['target'])->toBe('/icons/og-image.png')
        ->and(LegacyUrlMap::map('baska/dosya.txt')->kind)->toBe(LegacyUrlKind::Unmapped)
        ->and(LegacyUrlMap::map('baska/dosya.txt')->expectation())->toBe('?')
        ->and(LegacyUrlMap::map('yerel.sh')->kind)->toBe(LegacyUrlKind::Removed);
})->group('TG-DB-12');

test('beklenen yanıtlar ve içerik başlıkları', function (): void {
    $headings = LegacyUrlMap::expectedHeadings(LegacyFixture::dataset());

    expect(LegacyUrlMap::map('index.html')->expectation())->toBe('200')
        ->and(LegacyUrlMap::map('siirler/index.html')->expectation())->toBe('301 → 200')
        ->and(LegacyUrlMap::map('icons/icon-192.png')->expectation())->toBe('200 (statik)')
        ->and(LegacyUrlMap::map('logo/png/aykut-tosun-kare-beyaz.png')->expectation())->toBe('301 → 200 (statik)')
        ->and(LegacyUrlMap::map('sw.js')->expectation())->toBe('200')
        ->and(LegacyUrlMap::map('assets/app.js')->expectation())->toBe('403/404')
        ->and($headings)->toHaveCount(36)
        ->and($headings['/risale/ihsan'])->toBe('İhsan')
        ->and($headings['/sohbet/mesnevi'])->toBe('Mesnevî-i Şerîf Sohbetleri')
        ->and($headings['/makale/kalplerin-anahtari-sukur'])->toBe('Kalplerin Anahtarı: Şükür');
})->group('TG-DB-12');

test('docs/eski-adresler.md eski dosya listesinden üretilmiş hâliyle güncel', function (): void {
    $expected = LegacyUrlMap::markdown(LegacyUrlMap::fromFiles(legacyUrlList()));

    expect((string) file_get_contents(LegacyFixture::root().'/docs/eski-adresler.md'))
        ->toBe($expected, 'docs/eski-adresler.md eski: bin/artisan aktar:adresler --yaz=docs/eski-adresler.md');
})->group('TG-DB-12');
