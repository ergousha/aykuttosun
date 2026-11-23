<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;
use App\Support\PageCache\PageCache;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-11-23 12:00:00', 'UTC'));
});

function article(array $attributes = []): TestArticle
{
    return TestArticle::query()->create(['title' => 'Makale '.uniqid(), ...$attributes]);
}

test('yeni içerik taslak başlar ve ziyaretçiye görünmez', function (): void {
    $article = article();

    expect($article->status)->toBe(ContentStatus::Draft)
        ->and($article->published_at)->toBeNull()
        ->and($article->isVisible())->toBeFalse()
        ->and(TestArticle::query()->visible()->count())->toBe(0);
})->group('TG-DB-04', 'TG-APP-02');

test('yayınlanan içerik hemen görünür; taslak ve arşiv görünmez', function (): void {
    $published = article()->publish();
    article(['status' => ContentStatus::Draft, 'published_at' => now()->subDay()]);
    article()->publish()->archive();

    expect($published->status)->toBe(ContentStatus::Published)
        ->and($published->published_at?->toDateTimeString())->toBe('2026-11-23 12:00:00')
        ->and(TestArticle::query()->visible()->pluck('id')->all())->toBe([$published->id]);
})->group('TG-DB-04', 'TG-APP-02');

test('zamanlanmış içerik saati gelince cron olmadan görünür', function (): void {
    $article = article()->schedule(Carbon::parse('2026-11-24 06:00:00', 'UTC'));

    expect($article->status)->toBe(ContentStatus::Scheduled)
        ->and(TestArticle::query()->visible()->count())->toBe(0)
        ->and($article->effectiveStatus())->toBe(ContentStatus::Scheduled);

    $this->travelTo(Carbon::parse('2026-11-24 06:00:00', 'UTC'));

    expect(TestArticle::query()->visible()->pluck('id')->all())->toBe([$article->id])
        ->and($article->fresh()?->isVisible())->toBeTrue()
        ->and($article->fresh()?->effectiveStatus())->toBe(ContentStatus::Published)
        ->and($article->fresh()?->status)->toBe(ContentStatus::Scheduled);
})->group('TG-DB-04', 'TG-APP-02');

test('ileri tarihli yayın zamanlanmış olarak kaydedilir', function (): void {
    $article = article()->publish(now()->addDays(2));

    expect($article->status)->toBe(ContentStatus::Scheduled);
})->group('TG-APP-02');

test('kural ihlali alan adlı Türkçe doğrulama hatası verir', function (): void {
    $article = article();

    try {
        $article->schedule(now()->subHour());
        $this->fail('Doğrulama hatası bekleniyordu.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['published_at' => ['Zamanlanmış yayının tarihi ileri bir tarih olmalıdır.']]);
    }

    $article->refresh()->archive();

    expect(fn () => $article->transitionTo(ContentStatus::Scheduled, now()->addDay())->save())
        ->toThrow(ValidationException::class);
})->group('TG-APP-02');

test('tarihi geçmiş zamanlanmış içerik başka alanı değişince kaydedilebilir', function (): void {
    $article = article()->schedule(now()->addHour());
    $this->travel(2)->hours();

    $article->title = 'Yeni başlık';
    $article->save();

    expect($article->fresh()?->status)->toBe(ContentStatus::Scheduled)
        ->and($article->isVisible())->toBeTrue();
})->group('TG-APP-02', 'TG-DB-04');

test('yayından kaldırma taslağa döndürür ve tarihi korur', function (): void {
    $article = article()->publish();
    $article->unpublish();

    expect($article->status)->toBe(ContentStatus::Draft)
        ->and($article->published_at)->not->toBeNull()
        ->and($article->isVisible())->toBeFalse();
})->group('TG-APP-02');

test('silinen içerik görünmez, geri yüklenince yeniden görünür', function (): void {
    $article = article()->publish();
    $article->delete();

    expect(TestArticle::query()->visible()->count())->toBe(0);

    $article->restore();

    expect(TestArticle::query()->visible()->count())->toBe(1);
})->group('TG-DB-10', 'TG-DB-04');

test('kaydetme, silme ve geri yükleme tam sayfa önbelleğinin sürümünü artırır', function (): void {
    $cache = app(PageCache::class);
    $before = $cache->version();

    $article = article();
    expect($cache->version())->toBe($before + 1);

    $article->publish();
    expect($cache->version())->toBe($before + 2);

    $article->delete();
    expect($cache->version())->toBe($before + 3);

    $article->restore();
    expect($cache->version())->toBeGreaterThan($before + 3);
})->group('TG-APP-24');
