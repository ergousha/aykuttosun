<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\ShowcaseReference;

test('vitrin başvurusu tür ve kimlik anahtarından çözülür', function (): void {
    $reference = ShowcaseReference::fromKey('makale:12');

    expect($reference?->type)->toBe(ContentType::Makale)
        ->and($reference?->id)->toBe(12)
        ->and($reference?->key())->toBe('makale:12')
        ->and(ShowcaseReference::fromKey(' kulliyat-serisi:3 ')?->type)->toBe(ContentType::KulliyatSerisi);
});

test('geçersiz vitrin anahtarı reddedilir', function (string $key): void {
    expect(ShowcaseReference::fromKey($key))->toBeNull();
})->with(['bilinmeyen:1', 'makale:0', 'makale', 'makale:abc', ':5', 'makale:1:2']);

test('başvurular türe göre gruplanır, tekrarlar tek sayılır', function (): void {
    $groups = ShowcaseReference::idsByType([
        new ShowcaseReference(ContentType::Siir, 4),
        new ShowcaseReference(ContentType::Makale, 2),
        new ShowcaseReference(ContentType::Siir, 1),
        new ShowcaseReference(ContentType::Siir, 4),
    ]);

    expect($groups)->toBe(['siir' => [4, 1], 'makale' => [2]]);
});
