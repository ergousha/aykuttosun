<?php

declare(strict_types=1);

use App\Domain\Kulliyat\BookSections;

function bookSectionsH2(string $text): array
{
    return ['type' => 'heading', 'data' => ['level' => 2, 'text' => $text]];
}

function bookSectionsP(string $text): array
{
    return ['type' => 'paragraph', 'data' => ['text' => $text]];
}

function bookSectionsBody(): array
{
    return [
        bookSectionsP('Takdim'),
        bookSectionsH2('Giriş'),
        bookSectionsP('Bir'),
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt']],
        bookSectionsH2('Sonuç'),
        bookSectionsP('İki'),
        bookSectionsH2('Kaynakça'),
    ];
}

test('gövde H2 başlıklarından bölümlere ayrılır; başlıksız giriş başta, H3 bölüm içinde kalır; birleştirme kayıpsızdır', function (): void {
    $sections = BookSections::split(bookSectionsBody());

    expect(array_column($sections, 'title'))->toBe([null, 'Giriş', 'Sonuç', 'Kaynakça'])
        ->and(array_map(count(...), array_column($sections, 'blocks')))->toBe([1, 2, 1, 0])
        ->and(BookSections::join($sections))->toBe(bookSectionsBody())
        ->and(BookSections::split(null))->toBe([])
        ->and(BookSections::split([bookSectionsH2('Tek')]))->toBe([['title' => 'Tek', 'blocks' => []]]);
})->group('TG-APP-12');

test('Builder durumundaki UUID anahtarları ve geçersiz öğeler atılır', function (): void {
    expect(BookSections::blocks(['a-b' => bookSectionsP('X'), 'c' => 'bozuk', 'd' => ['type' => 'paragraph']]))
        ->toBe([bookSectionsP('X'), ['type' => 'paragraph', 'data' => []]])
        ->and(BookSections::blocks('metin'))->toBe([]);
})->group('TG-APP-07');

test('bölüm değiştirme yalnızca o bölümü yazar; araya eklenen H2 bölümü ikiye ayırır', function (): void {
    $replaced = BookSections::replace(bookSectionsBody(), 2, ' Netice ', ['x' => bookSectionsP('Yeni'), 'y' => bookSectionsH2('Ek bölüm'), 'z' => bookSectionsP('Ek')]);

    expect(array_column(BookSections::split($replaced), 'title'))->toBe([null, 'Giriş', 'Netice', 'Ek bölüm', 'Kaynakça'])
        ->and(array_slice($replaced, 0, 4))->toBe(array_slice(bookSectionsBody(), 0, 4))
        ->and(array_column(BookSections::split(BookSections::replace(bookSectionsBody(), 0, null, [bookSectionsP('Yeni takdim')])), 'title'))->toBe([null, 'Giriş', 'Sonuç', 'Kaynakça'])
        ->and(array_column(BookSections::split(BookSections::replace(bookSectionsBody(), 0, 'Önsöz', [])), 'title'))->toBe(['Önsöz', 'Giriş', 'Sonuç', 'Kaynakça']);
})->group('TG-APP-12');

test('başlıksız ara bölüm ve olmayan bölüm reddedilir', function (): void {
    expect(fn (): array => BookSections::replace(bookSectionsBody(), 2, '  ', []))->toThrow(InvalidArgumentException::class, 'Bölüm başlığı boş olamaz.')
        ->and(fn (): array => BookSections::remove(bookSectionsBody(), 9))->toThrow(InvalidArgumentException::class, 'Bölüm bulunamadı');
})->group('TG-APP-12');

test('bölüm ekleme, silme ve taşıma; giriş yerinden oynamaz', function (): void {
    $appended = BookSections::append(bookSectionsBody(), ' Son Söz ', [bookSectionsP('Dua')]);
    $sections = BookSections::split(bookSectionsBody());

    expect(array_slice($appended, -2))->toBe([bookSectionsH2('Son Söz'), bookSectionsP('Dua')])
        ->and(array_column(BookSections::split(BookSections::remove(bookSectionsBody(), 2)), 'title'))->toBe([null, 'Giriş', 'Kaynakça'])
        ->and(array_column(BookSections::split(BookSections::move(bookSectionsBody(), 3, -1)), 'title'))->toBe([null, 'Giriş', 'Kaynakça', 'Sonuç'])
        ->and(array_column(BookSections::split(BookSections::move(bookSectionsBody(), 1, 1)), 'title'))->toBe([null, 'Sonuç', 'Giriş', 'Kaynakça'])
        ->and(BookSections::move(bookSectionsBody(), 1, -1))->toBe(bookSectionsBody())
        ->and(BookSections::move(bookSectionsBody(), 3, 1))->toBe(bookSectionsBody())
        ->and(BookSections::canMove($sections, 1, -1))->toBeFalse()
        ->and(BookSections::canMove($sections, 0, 1))->toBeFalse()
        ->and(BookSections::canMove($sections, 2, -1))->toBeTrue();
})->group('TG-APP-12');

test('parmak izi bölüm içeriği değişince değişir', function (): void {
    $sections = BookSections::split(bookSectionsBody());

    expect(BookSections::fingerprint($sections[1]))->toBe(BookSections::fingerprint(BookSections::split(bookSectionsBody())[1]))
        ->and(BookSections::fingerprint($sections[1]))->not->toBe(BookSections::fingerprint($sections[2]));
})->group('TG-APP-12');
