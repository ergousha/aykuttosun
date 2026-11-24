<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;
use App\Models\TalkSeries;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Modules\TalkSeriesSeeder;

test('eski sitenin dört serisi yayında olarak eklenir; ikinci çalıştırma kopya üretmez', function (): void {
    $this->seed(TalkSeriesSeeder::class);
    $this->seed(TalkSeriesSeeder::class);

    $series = TalkSeries::query()->ordered()->get();

    expect($series->pluck('slug')->all())->toBe(['mesnevi', 'irfan', 'nutuklar', 'kelam-i-kadim'])
        ->and($series->pluck('title')->all())->toBe(['Mesnevî-i Şerîf Sohbetleri', 'İrfan Sohbetleri', 'Nutukların İrfân Dili', 'Kelâm-ı Kadîm Dersi'])
        ->and($series->every(fn (TalkSeries $item): bool => $item->status === ContentStatus::Published && $item->isVisible()))->toBeTrue()
        ->and($series->firstWhere('slug', 'nutuklar')?->hasPodcast())->toBeFalse()
        ->and($series->firstWhere('slug', 'kelam-i-kadim')?->apple_podcasts_url)->toBe('https://podcasts.apple.com/us/podcast/kel%C3%A2m-%C4%B1-kad%C3%AEm-dersi-aykut-tosun/id6821729221')
        ->and($series->firstWhere('slug', 'mesnevi')?->description)->toHaveCount(2)
        ->and(TalkSeries::query()->visible()->withPodcast()->count())->toBe(3)
        ->and(TalkSeries::query()->where('slug', TalkSeriesSeeder::DEVELOPMENT_SERIES['slug'])->exists())->toBeFalse();
});

test('editörün değiştirdiği ya da çöp kutusuna attığı seri yeniden tohumlamada ezilmez', function (): void {
    $this->seed(TalkSeriesSeeder::class);

    TalkSeries::query()->where('slug', 'irfan')->sole()->update(['title' => 'Editörün başlığı']);
    TalkSeries::query()->where('slug', 'nutuklar')->sole()->delete();

    $this->seed(TalkSeriesSeeder::class);

    expect(TalkSeries::query()->where('slug', 'irfan')->sole()->title)->toBe('Editörün başlığı')
        ->and(TalkSeries::withTrashed()->where('slug', 'nutuklar')->count())->toBe(1)
        ->and(TalkSeries::withTrashed()->count())->toBe(4)
        ->and(DatabaseSeeder::moduleSeeders())->toContain(TalkSeriesSeeder::class);
});

test('yerel geliştirmede bilgi kartı yolu için listesiz ve podcast\'siz örnek seri de eklenir', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    $this->seed(TalkSeriesSeeder::class);
    $this->seed(TalkSeriesSeeder::class);

    $example = TalkSeries::query()->where('slug', TalkSeriesSeeder::DEVELOPMENT_SERIES['slug'])->sole();

    expect($example->hasPlaylist())->toBeFalse()
        ->and($example->hasPodcast())->toBeFalse()
        ->and($example->isVisible())->toBeTrue()
        ->and($example->sort_order)->toBe(5)
        ->and(TalkSeries::query()->count())->toBe(5);
});
