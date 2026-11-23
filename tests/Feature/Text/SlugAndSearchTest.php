<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\CommitsForFullText;
use Tests\Support\Models\TestArticle;

uses(CommitsForFullText::class);

function searchable(): void
{
    // FULLTEXT yalnızca commit edilmiş satırları görür (bkz. Tests\Support\CommitsForFullText).
    test()->commitForFullTextSearch('test_articles');
}

test('slug başlıktan Türkçe dönüşümle üretilir ve çöp kutusu dahil benzersizdir', function (): void {
    $first = TestArticle::query()->create(['title' => 'Şükür ve Gönül']);
    $first->delete();
    $second = TestArticle::query()->create(['title' => 'Şükür ve Gönül']);
    $third = TestArticle::query()->create(['title' => 'ŞÜKÜR VE GÖNÜL']);

    expect($first->slug)->toBe('sukur-ve-gonul')
        ->and($second->slug)->toBe('sukur-ve-gonul-2')
        ->and($third->slug)->toBe('sukur-ve-gonul-3');
})->group('TG-APP-08');

test('slug düzenlenebilir, düzeltilir ve başlık değişince korunur', function (): void {
    $article = TestArticle::query()->create(['title' => 'İhlâs', 'slug' => 'Özel Adres!']);

    expect($article->slug)->toBe('ozel-adres');

    $article->update(['title' => 'Bambaşka başlık']);
    expect($article->fresh()?->slug)->toBe('ozel-adres');

    $article->update(['slug' => 'Yeni Adres']);
    expect($article->fresh()?->slug)->toBe('yeni-adres');

    $article->update(['slug' => '']);
    expect($article->fresh()?->slug)->toBe('bambaska-baslik');

    TestArticle::query()->create(['title' => 'Başka', 'slug' => 'kullanilan']);
    $article->update(['slug' => 'kullanilan']);
    expect($article->fresh()?->slug)->toBe('kullanilan-2');

    $article->update(['title' => 'Kendi slug’ını tekrar kaydetmek ek almaz']);
    $article->update(['slug' => 'kullanilan-2']);
    expect($article->fresh()?->slug)->toBe('kullanilan-2');
})->group('TG-APP-08');

test('arama şapkalı harf ve büyük-küçük harf farkını gözetmez', function (string $query): void {
    searchable();
    $match = TestArticle::query()->create(['title' => 'İrfân Yolunda']);
    TestArticle::query()->create(['title' => 'Başka bir yazı']);

    expect(TestArticle::query()->search($query)->pluck('id')->all())->toBe([$match->id]);
})->with(['irfan', 'İRFÂN', 'irfân', 'İrf', 'yolunda irfan'])->group('TG-APP-22', 'TG-DB-06');

test('arama metni normalleştirilmiş olarak saklanır ve gövde blokları aranır', function (): void {
    searchable();
    $article = TestArticle::query()->create([
        'title' => 'Kâmil İnsan',
        'body' => [['type' => 'paragraph', 'data' => ['text' => 'Gönül **Tevekkül** ile ISINIR.']]],
    ]);

    expect($article->search_text)->toBe('kamil insan gönül tevekkül ile ısınır')
        ->and(TestArticle::query()->search('tevekkül')->count())->toBe(1)
        ->and(TestArticle::query()->search('ISIN')->count())->toBe(1)
        // utf8mb4_unicode_ci karşılaştırması ü/u, ö/o gibi farkları da gözetmez (ek hoşgörü).
        ->and(TestArticle::query()->search('tevekkul gonul')->count())->toBe(1);
})->group('TG-DB-06');

test('kısa kelimeler LIKE ile, tüm kelimeler VE ile aranır', function (): void {
    searchable();
    $kul = TestArticle::query()->create(['title' => 'Kul hakkı ve su']);
    TestArticle::query()->create(['title' => 'Kul hakkı']);

    expect(TestArticle::query()->search('su kul')->pluck('id')->all())->toBe([$kul->id])
        ->and(TestArticle::query()->search('hakkı')->count())->toBe(2)
        ->and(TestArticle::query()->search('yok')->count())->toBe(0);
})->group('TG-DB-06');

test('boş veya yalnızca işaretten oluşan arama süzme yapmaz, operatörler etkisizdir', function (): void {
    searchable();
    TestArticle::query()->create(['title' => 'Bir']);
    TestArticle::query()->create(['title' => 'İki']);

    expect(TestArticle::query()->search('')->count())->toBe(2)
        ->and(TestArticle::query()->search(null)->count())->toBe(2)
        ->and(TestArticle::query()->search('+-*"()~<>@')->count())->toBe(2)
        ->and(TestArticle::query()->search('-bir')->count())->toBe(1);
})->group('TG-DB-06', 'TG-DB-05');

test('yazar alanları oturumdaki kullanıcıdan doldurulur', function (): void {
    $creator = User::factory()->editor()->create();
    $editor = User::factory()->admin()->create();

    $this->actingAs($creator);
    $article = TestArticle::query()->create(['title' => 'Başlık']);

    $this->actingAs($editor);
    $article->update(['title' => 'Düzenlendi']);

    expect($article->created_by)->toBe($creator->id)
        ->and($article->updated_by)->toBe($editor->id)
        ->and($article->creator?->is($creator))->toBeTrue()
        ->and($article->lastEditor?->is($editor))->toBeTrue();
})->group('TG-DB-04');
