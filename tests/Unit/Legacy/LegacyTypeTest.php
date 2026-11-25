<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacySourceError;
use App\Domain\Legacy\LegacyType;

test('seçilen türler bağlı oldukları türlerle, aktarım sırasıyla', function (): void {
    expect(LegacyType::withDependencies([]))->toBe(LegacyType::cases())
        ->and(LegacyType::withDependencies([LegacyType::Book]))->toBe([LegacyType::Media, LegacyType::BookSeries, LegacyType::Book])
        ->and(LegacyType::withDependencies([LegacyType::Event, LegacyType::Poem]))->toBe([LegacyType::TalkSeries, LegacyType::Poem, LegacyType::Event])
        ->and(LegacyType::withDependencies([LegacyType::DailyWisdom]))->toBe([LegacyType::Verse, LegacyType::Hadith, LegacyType::Saying, LegacyType::DailyWisdom])
        ->and(LegacyType::withDependencies([LegacyType::Page, LegacyType::Article]))->toBe([LegacyType::Media, LegacyType::Page, LegacyType::Article]);
})->group('TG-DB-12');

test('tür adları virgül veya boşlukla, büyük/küçük harf duyarsız okunur', function (): void {
    expect(LegacyType::parseList(['makale, Deneme', 'siir', 'makale', '']))->toBe([LegacyType::Article, LegacyType::Essay, LegacyType::Poem])
        ->and(LegacyType::parseList([]))->toBe([])
        ->and(fn (): array => LegacyType::parseList(['makaleler']))->toThrow(LegacySourceError::class, 'Bilinmeyen aktarım türü: "makaleler". Geçerli türler: medya, ayar');
})->group('TG-DB-12');

test('her türün Türkçe adı var', function (): void {
    foreach (LegacyType::cases() as $type) {
        expect($type->label())->not->toBe('');
    }

    expect(LegacyType::Book->label())->toBe('Eserler (risaleler)');
});
