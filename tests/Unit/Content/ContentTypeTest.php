<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Models\Article;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Essay;
use App\Models\Event;
use App\Models\Hadith;
use App\Models\Page;
use App\Models\Poem;
use App\Models\PressPublication;
use App\Models\Saying;
use App\Models\TalkSeries;
use App\Models\User;
use App\Models\Verse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

test('içerik türleri, takma adları ve model sınıfları sözleşmedeki gibidir', function (): void {
    expect(ContentType::morphMap())->toBe([
        'ayet' => Verse::class,
        'hadis' => Hadith::class,
        'soz' => Saying::class,
        'makale' => Article::class,
        'deneme' => Essay::class,
        'siir' => Poem::class,
        'basinda' => PressPublication::class,
        'kulliyat-serisi' => BookSeries::class,
        'eser' => Book::class,
        'sohbet' => TalkSeries::class,
        'sayfa' => Page::class,
        'etkinlik' => Event::class,
    ]);
})->group('TG-APP-02', 'TG-APP-03');

test('her türün Türkçe tekil ve çoğul etiketi vardır', function (ContentType $type, string $label, string $plural): void {
    expect($type->label())->toBe($label)
        ->and($type->getLabel())->toBe($label)
        ->and($type->pluralLabel())->toBe($plural);
})->with([
    [ContentType::Ayet, 'Âyet', 'Âyetler'],
    [ContentType::Hadis, 'Hadis', 'Hadisler'],
    [ContentType::Soz, 'Söz', 'Sözler'],
    [ContentType::Makale, 'Makale', 'Makaleler'],
    [ContentType::Deneme, 'Deneme', 'Denemeler'],
    [ContentType::Siir, 'Şiir', 'Şiirler'],
    [ContentType::Basinda, 'Basında Yayımlanan', 'Basında Yayımlananlar'],
    [ContentType::KulliyatSerisi, 'Külliyat serisi', 'Külliyat serileri'],
    [ContentType::Eser, 'Eser', 'Eserler'],
    [ContentType::Sohbet, 'Sohbet serisi', 'Sohbet serileri'],
    [ContentType::Sayfa, 'Sayfa', 'Sayfalar'],
    [ContentType::Etkinlik, 'Etkinlik', 'Etkinlikler'],
]);

test('Sesli Dinle yalnızca metin içeriklerinde vardır', function (): void {
    expect(ContentType::listenableCases())->toBe([
        ContentType::Soz, ContentType::Makale, ContentType::Deneme, ContentType::Siir, ContentType::Eser, ContentType::Sayfa,
    ])
        ->and(ContentType::listenablePattern())->toBe('soz|makale|deneme|siir|eser|sayfa')
        ->and(ContentType::Ayet->listenable())->toBeFalse()
        ->and(ContentType::KulliyatSerisi->listenable())->toBeFalse()
        ->and(ContentType::Sohbet->listenable())->toBeFalse()
        ->and(ContentType::Etkinlik->listenable())->toBeFalse();
})->group('TG-APP-21');

test('model ve morph değerinden tür bulunur', function (): void {
    $other = new class extends Model {};

    expect(ContentType::fromModelClass('\\'.Article::class))->toBe(ContentType::Makale)
        ->and(ContentType::fromModelClass(User::class))->toBeNull()
        ->and(ContentType::tryFromModel($other))->toBeNull()
        ->and(ContentType::tryFromMorph('kulliyat-serisi'))->toBe(ContentType::KulliyatSerisi)
        ->and(ContentType::tryFromMorph(Poem::class))->toBe(ContentType::Siir)
        ->and(ContentType::tryFromMorph('bilinmeyen'))->toBeNull();

    // Morph takma adıyla kayıtlı bir sınıf (gerçek modeller Dalga C'de yazılır).
    $previous = Relation::morphMap();
    Relation::morphMap(['deneme' => $other::class]);

    try {
        expect(ContentType::tryFromModel(new ($other::class)))->toBe(ContentType::Deneme)
            ->and(ContentType::tryFromMorph($other::class))->toBeNull();
    } finally {
        Relation::morphMap($previous, merge: false);
    }
});
