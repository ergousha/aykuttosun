<?php

declare(strict_types=1);

use App\Domain\Blocks\TocEntry;
use App\Domain\Content\ContentType;
use App\Domain\Kulliyat\LegacyRisaleler;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Revision;
use App\Support\Content\ContentModels;
use App\Support\PageCache\PageCache;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\Kulliyat\KulliyatFixtures;
use Tests\Support\Media\CreatesMedia;

test('içerik türleri modellere bağlıdır; morph takma adları "eser" ve "kulliyat-serisi"', function (): void {
    $book = KulliyatFixtures::book();

    expect(app(ContentModels::class)->classFor(ContentType::Eser))->toBe(Book::class)
        ->and(app(ContentModels::class)->classFor(ContentType::KulliyatSerisi))->toBe(BookSeries::class)
        ->and($book->getMorphClass())->toBe('eser')
        ->and($book->series?->getMorphClass())->toBe('kulliyat-serisi')
        ->and($book->revisions()->sole()->revisionable_type)->toBe('eser');
})->group('TG-APP-04');

test('seri sıra numarası boşsa serideki sıradaki numara verilir; çöp kutusundakiler dolu sayılır', function (): void {
    $series = KulliyatFixtures::series();
    $other = KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler']);

    $first = KulliyatFixtures::book($series, ['title' => 'İnsan']);
    $second = KulliyatFixtures::book($series, ['title' => 'Hakiki Tevhid']);
    $second->delete();
    $third = KulliyatFixtures::book($series, ['title' => 'İhsan']);
    $elsewhere = KulliyatFixtures::book($other, ['title' => 'Başka seri']);

    expect([$first->series_number, $second->series_number, $third->series_number, $elsewhere->series_number])->toBe([1, 2, 3, 1])
        ->and($third->sort_order)->toBe(3)
        ->and(Book::nextNumberFor($series->id))->toBe(4)
        ->and(Book::nextNumberFor(null))->toBe(1)
        ->and(Book::numberIsAvailable($series->id, 2))->toBeFalse()
        ->and(Book::numberIsAvailable($series->id, 3, ignoreId: $third->id))->toBeTrue()
        ->and(Book::numberIsAvailable($series->id, 5))->toBeTrue()
        ->and($third->seriesLabel())->toBe('İrfan Risaleleri – 3')
        ->and($third->seriesShortLabel())->toBe('İrfan Risaleleri 3');
})->group('TG-APP-07');

test('aynı seride aynı numara veritabanında da reddedilir', function (): void {
    $series = KulliyatFixtures::series();
    KulliyatFixtures::book($series, ['series_number' => 1]);

    expect(fn (): Book => KulliyatFixtures::book($series, ['title' => 'Kopya', 'series_number' => 1]))->toThrow(QueryException::class);
})->group('TG-APP-07');

test('eser yalnızca kendisi ve serisi yayındayken görünür', function (): void {
    $series = KulliyatFixtures::series();
    $book = KulliyatFixtures::book($series);
    $draft = KulliyatFixtures::book($series, ['title' => 'Taslak', 'status' => ContentStatus::Draft, 'published_at' => null]);
    $scheduled = KulliyatFixtures::book($series, ['title' => 'Yarın', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);

    expect(Book::query()->visible()->pluck('id')->all())->toBe([$book->id])
        ->and($book->isVisible())->toBeTrue()
        ->and($draft->isVisible())->toBeFalse();

    Carbon::setTestNow(Carbon::now()->addDays(2));
    expect(Book::query()->visible()->pluck('id')->all())->toEqualCanonicalizing([$book->id, $scheduled->id]);

    expect(app(ContentModels::class)->find(ContentType::Eser, $book->id)?->getKey())->toBe($book->id);

    $series->unpublish();
    expect(Book::query()->visible()->count())->toBe(0)
        ->and(Book::query()->scopes(['visible'])->count())->toBe(0)
        ->and(app(ContentModels::class)->find(ContentType::Eser, $book->id))->toBeNull()
        ->and($book->refresh()->isVisible())->toBeFalse();
})->group('TG-APP-02');

test('kaydetme, yayınlama, silme, geri yükleme ve medya bağlama tam sayfa önbelleğini boşaltır', function (): void {
    $cache = app(PageCache::class);
    $book = KulliyatFixtures::book();
    $series = $book->series;

    $steps = [
        static fn () => $book->update(['subtitle' => 'Yeni alt başlık']),
        $book->unpublish(...),
        static fn (): Book => $book->publish(),
        $book->delete(...),
        $book->restore(...),
        static fn () => $book->syncMedia(MediaRole::Cover, CreatesMedia::make(MediaType::Image)),
        static fn () => $series?->update(['description' => 'Kısa açıklama']),
    ];

    foreach ($steps as $step) {
        $before = $cache->version();
        $step();
        expect($cache->version())->toBeGreaterThan($before);
    }
})->group('TG-APP-24');

test('sürüm geçmişi: geri dönüş içeriği geri koyar, seriyi ve numarayı korur', function (): void {
    $series = KulliyatFixtures::series();
    $other = KulliyatFixtures::series(['title' => 'Diğer']);
    $book = KulliyatFixtures::book($series, ['title' => 'İlk ad']);
    $original = $book->latestRevision();

    $book->update(['title' => 'Yeni ad', 'series_id' => $other->id, 'series_number' => 7, 'body' => [['type' => 'paragraph', 'data' => ['text' => 'Değişti']]]]);

    expect($original)->toBeInstanceOf(Revision::class)
        ->and($book->revisionChanges($original))->toBe(['title', 'body']);

    $book->restoreRevision($original);
    $book->refresh();

    expect($book->title)->toBe('İlk ad')
        ->and($book->body)->toBe(KulliyatFixtures::body())
        ->and($book->series_id)->toBe($other->id)
        ->and($book->series_number)->toBe(7)
        ->and($book->latestRevision()?->event)->toBe(Revision::EVENT_RESTORED);
})->group('TG-APP-04');

test('eseri olan seri çöp kutusuna atılamaz ve kalıcı silinemez', function (): void {
    $series = KulliyatFixtures::series();
    $book = KulliyatFixtures::book($series);

    expect($series->delete())->toBeFalse()
        ->and($series->fresh()?->trashed())->toBeFalse();

    $book->delete();
    expect($series->delete())->toBeTrue();

    $series->restore();
    expect($series->forceDelete())->toBeFalse();

    $book->forceDelete();
    expect($series->forceDelete())->toBeTrue()
        ->and(BookSeries::query()->withTrashed()->count())->toBe(0);
})->group('TG-APP-01');

test('yayın kuralları seride de uygulanır', function (): void {
    expect(fn (): BookSeries => KulliyatFixtures::series(['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->subDay()]))
        ->toThrow(ValidationException::class);

    $series = KulliyatFixtures::series(['title' => 'Sonraki seri', 'status' => ContentStatus::Draft, 'published_at' => null]);
    $later = KulliyatFixtures::series(['title' => 'En son']);

    expect($series->slug)->toBe('sonraki-seri')
        ->and($later->sort_order)->toBe($series->sort_order + 1)
        ->and(BookSeries::query()->visible()->pluck('id')->all())->toBe([$later->id]);
})->group('TG-APP-02');

test('gövdeden türetilen önbellek gövde nasıl değişirse değişsin yenilenir: geri yükleme ve refresh eski arama metni yazmaz', function (): void {
    $book = KulliyatFixtures::book(attributes: ['body' => [['type' => 'paragraph', 'data' => ['text' => 'Eski sabır cümlesi.']]]]);
    $original = $book->latestRevision();
    $book->update(['body' => [['type' => 'paragraph', 'data' => ['text' => 'Yeni tevekkül cümlesi.']]]]);

    expect($book->plainBody())->toBe('Yeni tevekkül cümlesi.');

    $book->restoreRevision($original);

    expect($book->plainBody())->toBe('Eski sabır cümlesi.')
        ->and((string) $book->fresh()?->search_text)->toContain('sabır')->not->toContain('tevekkül');

    Book::query()->whereKey($book->id)->update(['body' => json_encode([['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Doğrudan']]])]);
    $book->refresh();

    expect($book->plainBody())->toBe('Doğrudan')
        ->and(array_map(static fn (TocEntry $entry): string => $entry->text, $book->tableOfContents()))->toBe(['Doğrudan'])
        ->and($book->renderedBody())->toContain('Doğrudan');
})->group('TG-TST-10', 'TG-DB-06');

test('arama motoru açıklaması eski sitedeki gibi yalnızca ilk paragraftır', function (): void {
    $root = dirname(__DIR__, 3).'/database/legacy/';
    $risaleler = LegacyRisaleler::parse((string) file_get_contents($root.'data.js'), (string) file_get_contents($root.'risaleler.js'));
    $descriptions = [];

    foreach ($risaleler as $risale) {
        $descriptions[$risale->slug] = new Book(['title' => $risale->title, 'body' => $risale->blocks])->metaDescription();
    }

    // origin/legacy:risale/<slug>/index.html <meta name="description">
    expect($descriptions)->toBe([
        'insan' => 'İnsan risalesi: İnsan, dünyaya gözlerini açtığı andan itibaren öğrenmeye başlar. Önce annesinin sesini tanır, sonra yüzleri ayırt eder, isimleri ezberler,…',
        'hakiki-tevhid' => 'Hakiki Tevhid risalesi: İnsan, yaratıldığı günden beri bir arayış içindedir.',
        'ihsan' => 'İhsan risalesi: İnsan, çoğu zaman yaptığı işlerin başkaları tarafından görülmesini önemser. Takdir edilmek ister, emeğinin fark edilmesini bekler, güzel…',
        'tevekkul' => 'Tevekkül risalesi: İnsan, yaratılışı gereği yarını merak eder. Henüz gelmemiş günlerin hesabını yapar, gerçekleşmemiş ihtimaller üzerinde düşünür, bazen de…',
    ]);
})->group('TG-TST-10', 'TG-APP-07');
