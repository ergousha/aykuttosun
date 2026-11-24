<?php

declare(strict_types=1);

use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Models\Article;
use App\Models\Essay;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Modules\YazilarSeeder;
use Illuminate\Support\Facades\Storage;

test('tohum eski yazıları ve örnekleri kurar; ikinci çalıştırma kopya üretmez ve editörün değişikliğine dokunmaz', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $legacy = YazilarSeeder::legacyWritings();

    $this->seed(YazilarSeeder::class);

    $sample = Article::query()->where('slug', YazilarSeeder::SAMPLE_SLUG)->sole();
    $first = $legacy['makaleler'][0];
    $legacyArticle = Article::query()->where('slug', $first['slug'])->sole();

    expect(Article::query()->count())->toBe(count($legacy['makaleler']) + 3)
        ->and(Essay::query()->count())->toBe(count($legacy['denemeler']))
        ->and($legacyArticle->signed_at?->format('Y-m-d'))->toBe($first['tarih'] ?? null)
        ->and($legacyArticle->status)->toBe(ContentStatus::Published)
        ->and(Essay::query()->orderBy('sort_order')->pluck('slug')->all())->toBe(array_column($legacy['denemeler'], 'slug'))
        ->and($sample->hasMediaFor(MediaRole::Audio))->toBeTrue()
        ->and($sample->hasMediaFor(MediaRole::Pdf))->toBeTrue()
        ->and(Article::query()->where('slug', YazilarSeeder::SCHEDULED_SLUG)->sole()->status)->toBe(ContentStatus::Scheduled)
        ->and(Article::query()->where('slug', YazilarSeeder::DRAFT_SLUG)->sole()->status)->toBe(ContentStatus::Draft)
        ->and(Article::query()->visible()->where('slug', YazilarSeeder::SCHEDULED_SLUG)->exists())->toBeFalse()
        ->and(DatabaseSeeder::moduleSeeders())->toContain(YazilarSeeder::class);

    $legacyArticle->update(['title' => 'Editörün başlığı']);
    $sample->delete();

    $this->seed(YazilarSeeder::class);

    expect(Article::withTrashed()->count())->toBe(count($legacy['makaleler']) + 3)
        ->and(Essay::query()->count())->toBe(count($legacy['denemeler']))
        ->and($legacyArticle->refresh()->title)->toBe('Editörün başlığı')
        ->and(Article::query()->where('slug', YazilarSeeder::SAMPLE_SLUG)->exists())->toBeFalse();
});

test('tohum üretimde hiçbir şey eklemez', function (): void {
    app()['env'] = 'production';

    $this->seed(YazilarSeeder::class);

    expect(Article::query()->count())->toBe(0)
        ->and(Essay::query()->count())->toBe(0);
});
