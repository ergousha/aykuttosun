<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacyMediaCatalog;
use App\Domain\Legacy\LegacyType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Models\Article;
use App\Models\Book;
use App\Models\LegacyImport;
use App\Models\Media;
use App\Models\Page;
use App\Support\Http\OutboundAllowlist;
use App\Support\Legacy\Importers\MediaImporter;
use App\Support\Media\MediaUploader;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy\LegacyFixture;
use Tests\Support\Legacy\LegacyImports;
use Tests\Support\Media\MediaFixtures;

/*
| Medya aktarımı (İG §8 "kapak/PDF'ler ve kurumsal logolar", TG-DB-12; docs/kararlar.md K-D4-04): uzak dosyalar
| aktarım dizininden (veya --indir ile) B2'nin MediaUploader'ıyla kütüphaneye alınır, kayıtlara bağlanır, tekrar
| çalıştırmada yeniden yüklenmez. Gerçek ağa çıkılmaz (TG-TST-06): indirme Http::fake ile.
*/

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    $this->fixtures = new MediaFixtures;
    $this->directory = $this->fixtures->directory().'/aktarim';
    mkdir($this->directory);
    $this->catalog = MediaImporter::catalog(LegacyFixture::safeDataset());
    $size = 40;

    // Her uzak dosya için küçük ve birbirinden farklı (özeti farklı) bir yerine geçen dosya.
    foreach ($this->catalog as $item) {
        if (! $item->isRemote()) {
            continue;
        }

        $path = $item->type === MediaType::Pdf
            ? $this->fixtures->pdf(1, 'gecici.pdf', '% '.$item->key."\n")
            : ($item->fileName === 'portre.jpeg' ? $this->fixtures->jpeg($size++, 40, name: 'gecici.jpg') : $this->fixtures->png($size++, 60, 'gecici.png'));
        rename($path, $this->directory.'/'.$item->fileName);
    }
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

test('kapaklar, PDF\'ler, portre ve kurumsal logolar kütüphaneye alınıp kayıtlara bağlanır; tekrar yüklenmez', function (): void {
    $report = LegacyImports::run(media: true, mediaDirectory: $this->directory, brandPatterns: null);

    expect($report->ok())->toBeTrue(implode("\n", $report->messages()['failures']))
        ->and(LegacyImports::summary($report)['medya'])->toBe([26, 26, 26, 0, 0, 0])
        ->and(Media::query()->count())->toBe(26)
        ->and(Media::query()->where('status', MediaStatus::Ready->value)->count())->toBe(26)
        ->and(Media::query()->where('type', MediaType::Pdf->value)->count())->toBe(5)
        ->and(Media::query()->where('title', 'like', 'Aykut Tosun logosu%')->count())->toBe(13)
        ->and(Media::query()->where('title', 'like', 'Tefekkür Denizi İrfan Okulu logosu%')->count())->toBe(2);

    $ledger = static fn (string $key): ?int => LegacyImport::query()->where('type', 'medya')->where('legacy_key', $key)->value('target_id');
    $insan = Book::query()->where('slug', 'insan')->sole();

    expect($insan->mediaIdsFor(MediaRole::Cover))->toBe([$ledger(LegacyMediaCatalog::coverKey(1))])
        ->and($insan->mediaIdsFor(MediaRole::Pdf))->toBe([$ledger(LegacyMediaCatalog::risalePdfKey(1))])
        ->and($insan->firstMedia(MediaRole::Cover)?->title)->toBe('İnsan – risale kapağı')
        ->and($insan->firstMedia(MediaRole::Cover)?->alt)->toBe('İnsan risalesinin kapağı')
        ->and(Page::query()->where('template', 'biyografi')->sole()->mediaIdsFor(MediaRole::Portrait))->toBe([$ledger('portre')])
        ->and(Article::query()->where('slug', 'allahin-rahmetinden-umit-kesilir-mi')->sole()->firstMedia(MediaRole::Pdf)?->original_name)
        ->toBe('ccb6f4_c0245cea9e144df099469b38bc36171a.pdf')
        ->and(Article::query()->where('slug', 'kalplerin-anahtari-sukur')->sole()->hasMediaFor(MediaRole::Pdf))->toBeFalse();

    $second = LegacyImports::run(media: true, mediaDirectory: $this->directory, brandPatterns: null);

    expect($second->ok())->toBeTrue()
        ->and(LegacyImports::summary($second)['medya'])->toBe([26, 26, 0, 0, 26, 0])
        ->and(LegacyImports::summary($second)['eser'])->toBe([4, 4, 0, 0, 4, 0])
        ->and(Media::query()->count())->toBe(26);
})->group('TG-DB-12');

test('kütüphanede aynı dosya varsa yeniden yüklenmez; editörün seçtiği kapağa --force olmadan dokunulmaz', function (): void {
    $existing = app(MediaUploader::class)->upload($this->directory.'/risale-2-kapak.png', 'elle.png', ['title' => 'Elle yüklenen']);
    LegacyImports::run(media: true, mediaDirectory: $this->directory, types: [LegacyType::Book]);

    $tevhid = Book::query()->where('slug', 'hakiki-tevhid')->sole();

    expect(Media::query()->count())->toBe(12)
        ->and($tevhid->mediaIdsFor(MediaRole::Cover))->toBe([$existing->id]);

    $chosen = app(MediaUploader::class)->upload($this->fixtures->png(99, 99, 'secilen.png'), 'secilen.png');
    $tevhid->syncMedia(MediaRole::Cover, $chosen->id);

    $report = LegacyImports::run(media: true, mediaDirectory: $this->directory, types: [LegacyType::Book]);

    expect($report->ok())->toBeTrue()
        ->and($report->messages()['warnings'])->toContain(
            'Eserler (risaleler): Hakiki Tevhid (/risale/hakiki-tevhid): Kapak görseli alanında başka bir dosya seçili; dokunulmadı (değiştirmek için --force).',
            'Eserler (risaleler): Hakiki Tevhid (/risale/hakiki-tevhid): Kapak görseli alanında eski sitedekinden farklı bir dosya seçili.',
        )
        ->and($tevhid->refresh()->mediaIdsFor(MediaRole::Cover))->toBe([$chosen->id]);

    LegacyImports::run(force: true, media: true, mediaDirectory: $this->directory, types: [LegacyType::Book]);

    expect($tevhid->refresh()->mediaIdsFor(MediaRole::Cover))->toBe([$existing->id]);
})->group('TG-DB-12');

test('dizinde olmayan dosya --indir olmadan raporu başarısız yapar; --medyasiz medyayı atlar', function (): void {
    unlink($this->directory.'/risale-3-kapak.png');

    $report = LegacyImports::run(media: true, mediaDirectory: $this->directory, types: [LegacyType::Book]);
    $failures = implode("\n", $report->messages()['failures']);

    expect($report->ok())->toBeFalse()
        ->and($failures)->toContain('Medya: İhsan – risale kapağı: Dosya aktarım dizininde yok: '.$this->directory.'/risale-3-kapak.png')
        ->and($failures)->toContain('İndirmek için --indir verin')
        ->and($failures)->toContain('Medya: kaynakta 12, hedefte 11 kayıt var.')
        ->and($failures)->toContain('Eserler (risaleler): İhsan (/risale/ihsan): Kapak görseli bağlı değil.')
        ->and(LegacyImports::run(media: false, types: [LegacyType::Book])->ok())->toBeTrue();
})->group('TG-DB-12');

test('--indir dosyayı izin listesindeki alandan indirir; izin yoksa Türkçe yol gösterir', function (): void {
    unlink($this->directory.'/risale-4-pdf.pdf');
    $pdf = (string) file_get_contents($this->fixtures->pdf(3, 'indirilen.pdf'));
    $url = $this->catalog[LegacyMediaCatalog::risalePdfKey(4)]->url;

    Http::fake([$url => Http::response($pdf)]);

    $blocked = LegacyImports::run(media: true, mediaDirectory: $this->directory, download: true, types: [LegacyType::Media]);

    expect(implode("\n", $blocked->messages()['failures']))
        ->toContain('İndirme dış HTTP izin listesinde değil: www.tefekkurdenizi.com. Aktarım süresince .env dosyasına OUTBOUND_ALLOWLIST_EXTRA=www.tefekkurdenizi.com ekleyin');

    // .env OUTBOUND_ALLOWLIST_EXTRA ile açılmış izin listesi (uygulama açılışta kurar).
    Http::swap(new Factory);
    Http::globalMiddleware(new OutboundAllowlist(['static.wixstatic.com', 'www.tefekkurdenizi.com']));
    Http::fake([$url => Http::response($pdf), '*' => Http::response('', 404)]);

    $report = LegacyImports::run(media: true, mediaDirectory: $this->directory, download: true, types: [LegacyType::Media]);

    expect($report->ok())->toBeTrue(implode("\n", $report->messages()['failures']))
        ->and(file_get_contents($this->directory.'/risale-4-pdf.pdf'))->toBe($pdf)
        ->and(Media::query()->where('title', 'Tevekkül – İrfan Risaleleri 4 (PDF)')->value('page_count'))->toBe(3);

    Http::assertSentCount(1);
})->group('TG-DB-12', 'TG-SEC-16');

test('aktar:medya-indir uzak dosyaları dizine indirir; var olanı yalnızca --yeniden ile tekrar indirir', function (): void {
    Http::swap(new Factory);
    Http::globalMiddleware(new OutboundAllowlist(['static.wixstatic.com', 'www.tefekkurdenizi.com']));
    Http::fake(['*' => Http::response('dosya')]);
    $target = $this->fixtures->directory().'/indirilenler';

    $this->artisan('aktar:medya-indir', ['--medya-dizini' => $target])->assertExitCode(0);

    expect(glob($target.'/*') ?: [])->toHaveCount(11)
        ->and(file_get_contents($target.'/risale-1-kapak.png'))->toBe('dosya');

    Http::assertSentCount(11);
    $this->artisan('aktar:medya-indir', ['--medya-dizini' => $target])->assertExitCode(0);
    Http::assertSentCount(11);
    $this->artisan('aktar:medya-indir', ['--medya-dizini' => $target, '--yeniden' => true])->assertExitCode(0);
    Http::assertSentCount(22);

    Http::swap(new Factory);
    Http::globalMiddleware(new OutboundAllowlist(['static.wixstatic.com', 'www.tefekkurdenizi.com']));
    Http::fake(['*' => Http::response('', 500)]);
    $this->artisan('aktar:medya-indir', ['--medya-dizini' => $this->fixtures->directory().'/bos', '--kaynak' => LegacyImports::sourceDirectory()])
        ->expectsOutputToContain('HTTP 500')
        ->assertExitCode(1);
})->group('TG-DB-12', 'TG-SEC-16');
