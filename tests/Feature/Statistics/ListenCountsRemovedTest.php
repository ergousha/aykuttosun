<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Models\ContentStat;
use App\Support\Content\ListenCounter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Content\ContentFixtures;

/*
| Eski `listen_counts` tablosunun Dalga E'de kaldırılması (K-DD-04, K-D3-02, K-EE-01).
*/

test('eski listen_counts tablosu kaldırılmıştır ve dinleme sayacı content_stats_daily üzerinden çalışır', function (): void {
    expect(Schema::hasTable('listen_counts'))->toBeFalse();

    $article = ContentFixtures::make(ContentType::Makale, 'Dinleme Sayacı');
    app(ListenCounter::class)->increment(ContentType::Makale, $article->id);

    $row = ContentStat::query()->sole();

    expect($row->content_type)->toBe(ContentType::Makale)
        ->and($row->content_id)->toBe($article->id)
        ->and($row->listens)->toBe(1);
})->group('TG-APP-25', 'TG-DB-02');

test('listen_counts kaldırma migrationı tek adımda geri alınabilir ve yeniden uygulanabilir', function (): void {
    $path = 'database/migrations/2026_11_26_120000_drop_listen_counts_table.php';

    expect(Schema::hasTable('listen_counts'))->toBeFalse();

    try {
        Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);
        expect(Schema::hasTable('listen_counts'))->toBeTrue();
    } finally {
        Artisan::call('migrate', ['--path' => $path, '--force' => true]);
    }

    expect(Schema::hasTable('listen_counts'))->toBeFalse();
})->group('TG-DB-03', 'TG-APP-25');
