<?php

declare(strict_types=1);

use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Media;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Modules\KulliyatSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
});

test('tohum eski dört risaleyi ve "Yakında" serisini kurar; tekrar çalıştırmada kopya üretmez, düzenlemeye dokunmaz', function (): void {
    $this->seed(KulliyatSeeder::class);

    $irfan = BookSeries::query()->where('slug', KulliyatSeeder::IRFAN_SERIES_SLUG)->sole();
    $books = Book::query()->orderBy('series_number')->get();

    expect(DatabaseSeeder::moduleSeeders())->toContain(KulliyatSeeder::class)
        ->and($irfan->title)->toBe('İrfan Risaleleri')
        ->and($books->map(fn (Book $book): string => $book->series_number.':'.$book->slug.':'.$book->title)->all())
        ->toBe(['1:insan:İnsan', '2:hakiki-tevhid:Hakiki Tevhid', '3:ihsan:İhsan', '4:tevekkul:Tevekkül'])
        ->and($books->every(fn (Book $book): bool => $book->isVisible() && $book->series_id === $irfan->id))->toBeTrue()
        ->and($books->firstWhere('slug', 'ihsan')?->subtitle)->toBe('Allah\'ı Görüyormuşçasına Yaşamak')
        ->and($books->firstWhere('slug', 'ihsan')?->tableOfContents())->toHaveCount(10)
        ->and($books->firstWhere('slug', 'ihsan')?->readingMinutes())->toBe(22)
        ->and($books->every(fn (Book $book): bool => $book->firstMedia(MediaRole::Cover) instanceof Media && $book->firstMedia(MediaRole::Pdf) instanceof Media))->toBeTrue()
        ->and(BookSeries::query()->where('slug', KulliyatSeeder::COMING_SOON_SERIES_SLUG)->sole()->visibleBooks()->count())->toBe(0);

    $books->firstWhere('slug', 'insan')?->update(['title' => 'Editör değiştirdi', 'status' => ContentStatus::Draft]);
    $books->firstWhere('slug', 'tevekkul')?->delete();
    $mediaCount = Media::query()->count();

    $this->seed(KulliyatSeeder::class);

    expect(Book::query()->withTrashed()->count())->toBe(4)
        ->and(BookSeries::query()->count())->toBe(2)
        ->and(Media::query()->count())->toBe($mediaCount)
        ->and(Book::query()->where('slug', 'insan')->value('title'))->toBe('Editör değiştirdi')
        ->and(Book::query()->where('slug', 'tevekkul')->exists())->toBeFalse();
})->group('TG-DB-12', 'TG-APP-07');

test('tohum üretimde veri üretmez', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        $this->seed(KulliyatSeeder::class);
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }

    expect(Book::query()->count())->toBe(0)
        ->and(BookSeries::query()->count())->toBe(0);
});

test('hazırlıkta eserler örnek kapak ve PDF olmadan kurulur; gerçek dosyaları veri aktarımı bağlar (K-DE-05)', function (): void {
    app()->detectEnvironment(static fn (): string => 'staging');

    try {
        $this->seed(KulliyatSeeder::class);
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }

    expect(Book::query()->count())->toBe(4)
        ->and(Media::query()->count())->toBe(0);
})->group('TG-DB-12');
