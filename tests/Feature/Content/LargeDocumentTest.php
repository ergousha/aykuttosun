<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Kulliyat\BookSections;
use App\Domain\Kulliyat\PdfSections;
use App\Domain\Media\MediaType;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Books\BookResource;
use App\Filament\Resources\Books\Pages\EditBook;
use App\Filament\Resources\Books\Pages\EditBookSection;
use App\Jobs\CreateDraftFromPdf;
use App\Models\Article;
use App\Models\Book;
use App\Models\User;
use App\Models\Writing;
use App\Support\Media\MediaUploader;
use Filament\Facades\Filament;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\Kulliyat\KulliyatFixtures;
use Tests\Support\Media\MediaFixtures;
use Tests\Support\Pdf\TextPdf;

/*
| Büyük belgeler 500 vermez (K-CD-11): eser düzenleme sayfası gövdeyi ve arama metnini Livewire anlık görüntüsüne
| koymaz; uzun PDF eser taslağı düzenlenebilir bölümlere ayrılır; makale/deneme için çok uzun PDF Türkçe iletiyle
| reddedilir. Bellek isteğin kendi tepe kullanımıyla ölçülür (üretim sınırı 256 MB).
*/

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    $this->editor = User::factory()->editor()->create();
    $this->actingAs($this->editor);
});

/**
 * @return array{0: TestResponse<Response>, 1: float} yanıt ve isteğin tepe bellek artışı (MB)
 */
function measuredGet(string $url): array
{
    gc_collect_cycles();
    memory_reset_peak_usage();
    $before = memory_get_usage();
    $response = test()->get($url);

    return [$response, (memory_get_peak_usage() - $before) / 1_048_576];
}

/**
 * Sayfadaki Livewire bileşenlerinden adı verilen sınıfınkinin anlık görüntüsü (JSON).
 *
 * @param  class-string  $component
 */
function livewireSnapshot(string $html, string $component): string
{
    preg_match_all('/wire:snapshot="([^"]*)"/', $html, $matches);

    foreach ($matches[1] as $encoded) {
        $snapshot = html_entity_decode($encoded, ENT_QUOTES);

        if (str_contains($snapshot, '"name":'.json_encode($component))) {
            return $snapshot;
        }
    }

    return '';
}

/**
 * Başlıksız, $pages sayfalık, her sayfada on paragraflık PDF'i medya kütüphanesine yükler.
 */
function longPdf(int $pages): int
{
    $fixtures = new MediaFixtures;
    $content = [];

    for ($page = 1; $page <= $pages; $page++) {
        $lines = $page === 1 ? [['Uzun Belge', 24]] : [];

        for ($paragraph = 1; $paragraph <= 10; $paragraph++) {
            $lines[] = 'Sayfa '.$page.' paragraf '.$paragraph.' metni uzunca bir satirla baslar ve sayfayi doldurur,';
            $lines[] = 'sonra kisa bir satirla noktayla biter.';
            $lines[] = '';
        }

        $content[] = $lines;
    }

    $media = app(MediaUploader::class)->upload($fixtures->write('uzun.pdf', TextPdf::make($content)), 'uzun.pdf', expectedType: MediaType::Pdf);
    $fixtures->cleanup();

    return $media->id;
}

test('eser düzenleme sayfası büyük gövdeyi ve arama metnini anlık görüntüye koymaz; kaydetme çalışır', function (): void {
    $body = [];

    for ($index = 0; $index < 3600; $index++) {
        $body[] = $index % 40 === 0
            ? ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Bölüm '.$index]]
            : ['type' => 'paragraph', 'data' => ['text' => 'Gövdeye özgü cümle '.$index.' uzunca yazılır ve sayfayı doldurmaya yeter.']];
    }

    $book = KulliyatFixtures::book(attributes: ['body' => $body]);
    $bodyBytes = strlen((string) json_encode($body, JSON_UNESCAPED_UNICODE));

    [$response, $peak] = measuredGet(BookResource::getUrl('edit', ['record' => $book]));
    $snapshot = livewireSnapshot((string) $response->assertOk()->getContent(), EditBook::class);

    expect($bodyBytes)->toBeGreaterThan(250_000)
        ->and($snapshot)->toContain('"slug":"ihsan"')
        ->not->toContain('Gövdeye özgü cümle')
        ->not->toContain('search_text')
        ->and(strlen($snapshot))->toBeLessThan(50_000)
        ->and($peak)->toBeLessThan(64);

    Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
        ->fillForm(['title' => 'Yeni ad'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($book->refresh()->title)->toBe('Yeni ad')
        ->and($book->body)->toBe($body)
        ->and((string) $book->search_text)->toContain('gövdeye özgü cümle 3599');
})->group('TG-APP-07', 'TG-TST-10');

test('uzun PDF eser taslağı en çok 50 bloklu bölümlere ayrılır; her bölüm sayfası düşük bellekle açılır', function (): void {
    CreateDraftFromPdf::dispatchSync(ContentType::Eser, longPdf(30), $this->editor->id, ['series_id' => KulliyatFixtures::series()->id]);

    $book = Book::query()->where('title', 'Uzun Belge')->sole();
    $sections = BookSections::split($book->body);

    expect($sections)->toHaveCount(6)
        ->and(array_column($sections, 'title'))->toBe(['Bölüm 1', 'Bölüm 2', 'Bölüm 3', 'Bölüm 4', 'Bölüm 5', 'Bölüm 6'])
        ->and(max(array_map(static fn (array $section): int => count($section['blocks']), $sections)))->toBe(PdfSections::MAX_SECTION_BLOCKS);

    [$response, $peak] = measuredGet(BookResource::getUrl('section', ['record' => $book, 'section' => 0]));

    expect($response->status())->toBe(200)
        ->and($peak)->toBeLessThan(64)
        ->and(strlen(livewireSnapshot((string) $response->getContent(), EditBookSection::class)))->toBeGreaterThan(0)->toBeLessThan(200_000);
})->group('TG-APP-09', 'TG-TST-10');

test('makale/deneme için çok uzun PDF Türkçe iletiyle reddedilir; kayıt oluşmaz', function (): void {
    CreateDraftFromPdf::dispatchSync(ContentType::Makale, longPdf(21), $this->editor->id);

    $notification = $this->editor->notifications()->latest()->firstOrFail()->data;

    expect(Article::query()->count())->toBe(0)
        ->and($notification['title'])->toBe('PDF\'ten taslak oluşturulamadı')
        ->and($notification['body'])->toBe('PDF bir makale için çok uzun (210 blok; en çok '.Writing::MAX_DRAFT_BLOCKS.'). Bölümlü eser olarak aktarın ya da PDF\'i parçalara bölüp ayrı ayrı yükleyin.');
})->group('TG-APP-09', 'TG-TST-10');

test('en uzun kabul edilen makale taslağının düzenleme sayfası düşük bellekle açılır ve anlık görüntü Livewire sınırının altındadır', function (): void {
    $body = array_map(static fn (int $index): array => ['type' => 'paragraph', 'data' => ['text' => str_repeat('Uzun paragraf metni kelime kelime yazılır. ', 12).$index]], range(1, Writing::MAX_DRAFT_BLOCKS));
    $article = Article::query()->create(['title' => 'Uzun makale', 'body' => $body]);

    [$response, $peak] = measuredGet(ArticleResource::getUrl('edit', ['record' => $article]));
    $snapshot = livewireSnapshot((string) $response->assertOk()->getContent(), EditArticle::class);

    expect($peak)->toBeLessThan(128)
        ->and($snapshot)->toContain('Uzun paragraf metni')
        ->and(strlen($snapshot))->toBeLessThan(1024 * 1024)
        ->and($snapshot)->not->toContain('search_text');
})->group('TG-APP-09', 'TG-TST-10');
