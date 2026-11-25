<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Event;
use App\Models\Poem;
use App\Models\TalkSeries;
use Tests\Support\Legacy\LegacyImports;

/*
| Aktarım komutları (TG-DB-12): aktar:hepsi aktarır ve raporlar, aktar:rapor yalnızca denetler; rapor başarısızsa
| çıkış kodu sıfırdan farklıdır (hazırlık provasında "sayılar eşitlenene kadar tekrar çalıştır", TG §11 adım 4).
*/

beforeEach(function (): void {
    $this->source = LegacyImports::sourceDirectory();
});

afterEach(function (): void {
    LegacyImports::removeDirectory($this->source);
});

test('aktar:hepsi aktarır, raporu yazar ve başarıyla çıkar; aktar:rapor yazmadan aynı sonucu verir', function (): void {
    $markdown = $this->source.'/rapor/aktarim.md';

    $this->artisan('aktar:hepsi', ['--medyasiz' => true, '--kaynak' => $this->source, '--rapor' => $markdown])
        ->expectsOutputToContain('Eski veri aktarılıyor')
        ->expectsOutputToContain('Kaynak ve hedef kayıt sayıları tür bazında eşit; içerik ve biçim denetimleri geçti.')
        ->assertExitCode(0);

    expect((string) file_get_contents($markdown))
        ->toContain('# Veri aktarım raporu', '| Makaleler (makale) | 6 | 6 | 6 | 0 | 0 | 0 | 6 öğe | TAMAM |', '**medya denetlenmedi (--medyasiz)**', 'Sonuç: **kaynak ve hedef eşit');

    $this->artisan('aktar:rapor', ['--medyasiz' => true, '--kaynak' => $this->source])->assertExitCode(0);

    Poem::query()->where('slug', 'mirac')->sole()->forceDelete();

    $this->artisan('aktar:rapor', ['--medyasiz' => true, '--kaynak' => $this->source, '--rapor' => $this->source.'/denetim.md'])
        ->expectsOutputToContain('Şiirler: kaynakta 12, hedefte 11 kayıt var.')
        ->expectsOutputToContain('Aktarım raporu BAŞARISIZ')
        ->assertExitCode(1);

    expect((string) file_get_contents($this->source.'/denetim.md'))->toContain('## Hatalar', '**BAŞARISIZ**')
        ->and(Poem::query()->count())->toBe(11);

    $this->artisan('aktar:hepsi', ['--medyasiz' => true, '--kaynak' => $this->source, '--tur' => ['siir']])->assertExitCode(0);

    expect(Poem::query()->count())->toBe(12);
})->group('TG-DB-12');

test('--tur yalnızca seçilen türleri ve bağlı oldukları türleri aktarır', function (): void {
    $this->artisan('aktar:hepsi', ['--medyasiz' => true, '--kaynak' => $this->source, '--tur' => ['etkinlik']])->assertExitCode(0);

    expect(Event::query()->count())->toBe(9)
        ->and(TalkSeries::query()->count())->toBe(4)
        ->and(Article::query()->count())->toBe(0);
})->group('TG-DB-12');

test('bilinmeyen tür ve okunamayan kaynak Türkçe hatayla, hiçbir şey yazmadan biter', function (): void {
    $this->artisan('aktar:hepsi', ['--kaynak' => $this->source, '--tur' => ['makaleler']])
        ->expectsOutputToContain('Bilinmeyen aktarım türü: "makaleler"')
        ->assertExitCode(1);
    $this->artisan('aktar:rapor', ['--kaynak' => $this->source, '--tur' => ['yok']])->assertExitCode(1);

    file_put_contents($this->source.'/data.js', "window.TD = {\n  makaleler: [ { slug: 'x' } ]\n  denemeler: []\n};");

    $this->artisan('aktar:hepsi', ['--kaynak' => $this->source])
        ->expectsOutputToContain('data.js okunamadı: Nesnede "," veya "}" bekleniyordu (satır 3, sütun 3).')
        ->assertExitCode(1);
    $this->artisan('aktar:rapor', ['--kaynak' => $this->source])->assertExitCode(1);
    $this->artisan('aktar:medya-indir', ['--kaynak' => $this->source])->assertExitCode(1);
    $this->artisan('aktar:hepsi', ['--kaynak' => '/olmayan'])->expectsOutputToContain('Eski veri dosyası okunamıyor')->assertExitCode(1);

    expect(Article::query()->count())->toBe(0);
})->group('TG-DB-12');
