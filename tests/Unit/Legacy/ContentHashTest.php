<?php

declare(strict_types=1);

use App\Domain\Legacy\ContentHash;
use App\Domain\Legacy\LegacyType;
use App\Domain\Media\MediaRole;
use Carbon\CarbonImmutable;

/*
| Aktarılan alanların özeti: aynı veri her zaman aynı özeti verir (panelde düzenleme tespiti, K-D4-03).
*/

test('kanonik biçim: tarih UTC, enum değeri, ilişkisel dizi anahtar sırasıyla, liste sırasıyla', function (): void {
    $stringable = new class implements Stringable
    {
        public function __toString(): string
        {
            return 'metin';
        }
    };
    $json = new class implements JsonSerializable
    {
        public function jsonSerialize(): mixed
        {
            return ['b' => 2, 'a' => 1];
        }
    };
    $object = new class
    {
        public int $x = 1;
    };

    expect(ContentHash::canonical(CarbonImmutable::parse('2026-11-25 22:00', 'Europe/Istanbul')))->toBe('2026-11-25T19:00:00Z')
        ->and(ContentHash::canonical(LegacyType::Book))->toBe('eser')
        ->and(ContentHash::canonical(['b' => 1, 'a' => [3, 1, 2]]))->toBe(['a' => [3, 1, 2], 'b' => 1])
        ->and(ContentHash::canonical($stringable))->toBe('metin')
        ->and(ContentHash::canonical($json))->toBe(['a' => 1, 'b' => 2])
        ->and(ContentHash::canonical($object))->toBe(['x' => 1])
        ->and(ContentHash::canonical(null))->toBeNull()
        ->and(ContentHash::canonical(UnitEnumForHash::Bir))->toBe('Bir');
})->group('TG-DB-12');

test('aynı içerik aynı özet, farklı içerik farklı özet', function (): void {
    $a = ContentHash::of(['title' => 'Başlık', 'at' => CarbonImmutable::parse('2026-01-01 09:00', 'Europe/Istanbul'), 'role' => MediaRole::Cover]);
    $b = ContentHash::of(['role' => MediaRole::Cover, 'at' => CarbonImmutable::parse('2026-01-01 06:00', 'UTC'), 'title' => 'Başlık']);

    expect($a)->toBe($b)->toHaveLength(64)
        ->and(ContentHash::of(['title' => 'Başlık ']))->not->toBe(ContentHash::of(['title' => 'Başlık']))
        ->and(ContentHash::of(['n' => 1]))->not->toBe(ContentHash::of(['n' => 1.0]));
})->group('TG-DB-12');

enum UnitEnumForHash
{
    case Bir;
}
