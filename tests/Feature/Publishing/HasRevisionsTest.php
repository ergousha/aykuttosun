<?php

declare(strict_types=1);

use App\Models\Revision;
use App\Models\User;
use Tests\Support\Models\TestArticle;

test('ekleme ve her anlamlı düzenleme tam anlık görüntü olarak sürümlenir', function (): void {
    $user = User::factory()->editor()->create();
    $this->actingAs($user);

    $article = TestArticle::query()->create(['title' => 'İlk başlık', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'Bir']]]]);
    $article->update(['title' => 'İkinci başlık']);
    $article->touch();

    $revisions = $article->revisions()->get();

    expect($revisions)->toHaveCount(2)
        ->and($revisions->pluck('version')->all())->toBe([1, 2])
        ->and($revisions->pluck('event')->all())->toBe(['created', 'updated'])
        ->and($revisions[0]->snapshot['title'])->toBe('İlk başlık')
        ->and($revisions[0]->snapshot)->toHaveKeys(['title', 'body', 'slug', 'status', 'published_at'])
        ->and($revisions[0]->snapshot)->not->toHaveKeys(['id', 'created_at', 'updated_at', 'search_text'])
        ->and($revisions[1]->snapshot['title'])->toBe('İkinci başlık')
        ->and($revisions[1]->user_id)->toBe($user->id)
        ->and($article->latestRevision()?->version)->toBe(2);
})->group('TG-APP-04');

test('önceki sürüme dönmek yeni bir sürüm oluşturur, eski sürümler değişmez', function (): void {
    $article = TestArticle::query()->create(['title' => 'Doğru başlık', 'summary' => 'Doğru özet']);
    $article->update(['title' => 'Hatalı başlık', 'summary' => 'Hatalı özet']);
    $article->publish();

    $first = $article->revisions()->firstOrFail();
    $article->restoreRevision($first);

    $article->refresh();
    $latest = $article->latestRevision();

    expect($article->title)->toBe('Doğru başlık')
        ->and($article->summary)->toBe('Doğru özet')
        ->and($article->isVisible())->toBeTrue()
        ->and($latest?->event)->toBe(Revision::EVENT_RESTORED)
        ->and($latest?->restored_from_id)->toBe($first->id)
        ->and($article->revisions()->count())->toBe(4)
        ->and($first->fresh()?->snapshot['title'])->toBe('Doğru başlık')
        ->and($article->search_text)->toContain('doğru')->not->toContain('hatalı');
})->group('TG-APP-04', 'TG-DB-09');

test('aynı içeriğe dönülse de yeni sürüm yazılır', function (): void {
    $article = TestArticle::query()->create(['title' => 'Başlık']);

    $article->restoreRevision($article->revisions()->firstOrFail()->id);

    expect($article->revisions()->pluck('event')->all())->toBe(['created', 'restored']);
})->group('TG-APP-04');

test('başka kayda ait sürüm geri yüklenemez', function (): void {
    $one = TestArticle::query()->create(['title' => 'Bir']);
    $two = TestArticle::query()->create(['title' => 'İki']);

    expect(fn () => $one->restoreRevision($two->revisions()->firstOrFail()))
        ->toThrow(InvalidArgumentException::class, 'Sürüm bu kayda ait değil.');
})->group('TG-APP-04');

test('sürüm kayıtları güncellenemez ve silinemez', function (): void {
    $revision = TestArticle::query()->create(['title' => 'Başlık'])->revisions()->firstOrFail();

    expect(fn () => $revision->forceFill(['event' => 'x'])->save())->toThrow(LogicException::class, 'Sürüm kayıtları değiştirilemez (TG-DB-09).')
        ->and(fn () => $revision->delete())->toThrow(LogicException::class, 'Sürüm kayıtları silinemez (TG-DB-09).')
        ->and($revision->revisionable)->toBeInstanceOf(TestArticle::class)
        ->and($revision->user)->toBeNull();
})->group('TG-DB-09');
