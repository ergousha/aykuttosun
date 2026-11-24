<?php

declare(strict_types=1);

use App\Models\Book;
use App\Models\BookSeries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CommitsForFullText;
use Tests\Support\Kulliyat\KulliyatFixtures;

uses(CommitsForFullText::class);

beforeEach(function (): void {
    // FULLTEXT yalnızca commit edilmiş satırları görür; book_series'e yabancı anahtar bağlı olduğundan ayrıca boşaltılır.
    $this->commitForFullTextSearch('books');
    $this->beforeApplicationDestroyed(static function (): void {
        Schema::withoutForeignKeyConstraints(static function (): void {
            DB::table('book_series')->truncate();
        });
    });
});

test('eser araması başlık, alt başlık ve tüm blok metnini Türkçe normalleştirmeyle kapsar', function (string $query): void {
    $series = KulliyatFixtures::series();
    $match = KulliyatFixtures::book($series, [
        'title' => 'İhsan',
        'subtitle' => 'Allah\'ı Görüyormuşçasına Yaşamak',
        'body' => [
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Murakabenin Sessiz İnşası']],
            ['type' => 'quote', 'data' => ['text' => 'Kulluk etmendir.', 'source' => 'Buhârî, Îmân, 37']],
            ['type' => 'couplet', 'data' => ['text' => "Gel, gel, ne olursan ol\nYine gel"]],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Kuşeyrî, er-Risâle']]],
            ['type' => 'signature', 'data' => ['author' => 'Aykut TOSUN', 'date' => '']],
        ],
    ]);
    KulliyatFixtures::book($series, ['title' => 'Tevekkül', 'subtitle' => 'Sebeplere sarılmak', 'body' => [['type' => 'paragraph', 'data' => ['text' => 'Başka metin.']]]]);

    expect(Book::query()->search($query)->pluck('id')->all())->toBe([$match->id]);
})->with([
    'başlık' => 'ihsan',
    'büyük harf ve şapka' => 'İHSÂN',
    'alt başlık' => 'görüyormuşçasına',
    'bölüm başlığı' => 'murakabe',
    'alıntı kaynağı' => 'buhari iman',
    'beyit' => 'olursan',
    'liste' => 'kuseyri',
    'imza' => 'aykut tosun',
])->group('TG-DB-06', 'TG-APP-22');

test('arama metni normalleştirilmiş saklanır ve çok büyük gövdede sınırı aşmaz', function (): void {
    $book = KulliyatFixtures::book(attributes: [
        'body' => [['type' => 'paragraph', 'data' => ['text' => str_repeat('İrfân ', 200_001)]]],
    ]);

    $stored = (string) DB::table('books')->where('id', $book->id)->value('search_text');

    expect(mb_substr($stored, 0, 44))->toBe('ihsan allah ı görüyormuşçasına yaşamak irfan')
        ->and(mb_strlen($stored))->toBeLessThanOrEqual(Book::SEARCH_TEXT_MAX_LENGTH)
        ->and(Book::query()->search('irfan')->pluck('id')->all())->toBe([$book->id]);
})->group('TG-DB-06');

test('seri araması ad ve kısa açıklamayı kapsar', function (): void {
    $series = KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler', 'description' => 'Mesnevî şerhleri']);
    KulliyatFixtures::series(['title' => 'Başka']);

    expect(BookSeries::query()->search('ilmi')->pluck('id')->all())->toBe([$series->id])
        ->and(BookSeries::query()->search('mesnevi')->pluck('id')->all())->toBe([$series->id]);
})->group('TG-DB-06');
