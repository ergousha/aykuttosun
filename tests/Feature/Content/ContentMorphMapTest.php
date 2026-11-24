<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Models\Article;
use App\Models\BookSeries;
use App\Models\Media;
use App\Models\Revision;
use App\Models\User;
use App\Support\Content\ContentModels;
use Illuminate\Database\Eloquent\Relations\Relation;
use Tests\Support\Media\CreatesMedia;
use Tests\Support\Models\TestArticle;

test('içerik modelleri çok biçimli ilişkilerde ContentType takma adıyla eşlenir; diğerleri sınıf adıyla kalır', function (): void {
    expect(Relation::getMorphedModel('makale'))->toBe(Article::class)
        ->and(Relation::getMorphedModel('kulliyat-serisi'))->toBe(BookSeries::class)
        ->and((new User)->getMorphClass())->toBe(User::class)
        ->and((new Media)->getMorphClass())->toBe(Media::class)
        ->and(Relation::requiresMorphMap())->toBeFalse();
})->group('TG-APP-04');

test('takma adla yazılan medya bağı, sürüm ve tür çözümlemesi sahibini bulur', function (): void {
    $previous = Relation::morphMap();
    Relation::morphMap(['makale' => TestArticle::class]);

    try {
        $article = TestArticle::query()->create(['title' => 'Takma ad']);
        $media = CreatesMedia::make(MediaType::Audio);
        $article->syncMedia(MediaRole::Audio, $media);

        expect($article->getMorphClass())->toBe('makale')
            ->and($article->mediaLinks()->value('mediable_type'))->toBe('makale')
            ->and(Revision::query()->where('revisionable_id', $article->id)->value('revisionable_type'))->toBe('makale')
            ->and($media->usageOwners()->first()?->is($article))->toBeTrue()
            ->and(app(ContentModels::class)->typeFor($article))->toBe(ContentType::Makale)
            ->and(ContentType::tryFromMorph('makale'))->toBe(ContentType::Makale);
    } finally {
        Relation::morphMap($previous, merge: false);
    }
})->group('TG-APP-21');

test('çözümleyici: sınıfı henüz olmayan tür null döner', function (): void {
    $models = new ContentModels;
    // Makale modeli (C2) artık var; sınıfı olmayan bir modülü taklit etmek için tür yok bir sınıfa bağlanır.
    $models->use(ContentType::Makale, 'App\\Models\\HenuzYazilmamisModel');

    expect($models->classFor(ContentType::Makale))->toBeNull()
        ->and($models->find(ContentType::Makale, 1))->toBeNull()
        ->and($models->typeFor(new TestArticle))->toBeNull();
});
