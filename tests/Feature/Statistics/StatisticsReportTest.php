<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Statistics\StatsPeriod;
use App\Filament\Pages\Statistics;
use App\Filament\Widgets\Statistics\StatisticsChart;
use App\Filament\Widgets\Statistics\StatisticsTotals;
use App\Filament\Widgets\Statistics\TopContentTable;
use App\Models\User;
use App\Support\Statistics\ContentStatsRecorder;
use App\Support\Statistics\ContentStatsReport;
use App\Support\Statistics\StatsRow;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\DailyWisdom\WisdomFactory;

/*
| İstatistik ekranı (TG-APP-25, İG §8 "Sade İstatistik"): en çok okunan yazılar, şiirler, risaleler ve en çok
| dinlenenler; dönem seçimi; günlük grafik. Editör ve Admin.
*/

beforeEach(function (): void {
    Filament::setCurrentPanel('panel');
    Carbon::setTestNow(CarbonImmutable::parse('2026-11-25 12:00:00', 'Europe/Istanbul'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<int, int>  $views  kaç gün önce → okunma
 */
function seedViews(ContentType $type, int $id, array $views, int $listens = 0): void
{
    $recorder = app(ContentStatsRecorder::class);

    foreach ($views as $daysAgo => $count) {
        foreach (range(1, $count) as $ignored) {
            $recorder->recordView($type, $id, Carbon::now()->subDays($daysAgo));
        }
    }

    foreach (range(1, max(1, $listens)) as $index) {
        if ($listens > 0) {
            $recorder->recordListen($type, $id, Carbon::now());
        }
    }
}

test('dönemin en çok okunanları tür grubuna göre; silinen içerik adıyla, kalıcı silinen "Silinmiş içerik"', function (): void {
    $sabir = ContentFixtures::make(ContentType::Makale, 'Sabır');
    $sukur = ContentFixtures::make(ContentType::Deneme, 'Şükür');
    $eski = ContentFixtures::make(ContentType::Makale, 'Eski Okunan');
    $poem = ContentFixtures::make(ContentType::Siir, 'Hâl Dili');
    $trashed = ContentFixtures::make(ContentType::Makale, 'Çöpteki');

    seedViews(ContentType::Makale, $sabir->id, [0 => 3, 2 => 2]);
    seedViews(ContentType::Deneme, $sukur->id, [1 => 4], listens: 2);
    seedViews(ContentType::Makale, $eski->id, [20 => 9]);
    seedViews(ContentType::Siir, $poem->id, [0 => 1]);
    seedViews(ContentType::Makale, $trashed->id, [0 => 1]);
    seedViews(ContentType::Makale, 99_999, [0 => 1]);
    $trashed->delete();

    $report = app(ContentStatsReport::class);
    $week = $report->topForGroup('yazilar', StatsPeriod::Last7Days);

    expect(array_map(fn (StatsRow $row): array => [$row->title, $row->views], $week))->toBe([
        ['Sabır', 5],
        ['Şükür', 4],
        ['Çöpteki', 1],
        ['Silinmiş içerik', 1],
    ])
        ->and($week[2]->trashed)->toBeTrue()
        ->and($week[3]->missing)->toBeTrue()
        ->and($report->topForGroup('yazilar', StatsPeriod::Last30Days)[0]->title)->toBe('Eski Okunan')
        ->and($report->topForGroup('siirler', StatsPeriod::Last7Days)[0]->title)->toBe('Hâl Dili')
        ->and(array_map(fn (StatsRow $row): string => $row->title, $report->topForGroup('dinlenenler', StatsPeriod::AllTime)))->toBe(['Şükür'])
        ->and($report->topForGroup('bilinmeyen', StatsPeriod::AllTime))->toBe([])
        ->and($report->totals(StatsPeriod::Last7Days))->toBe(['views' => 12, 'listens' => 2, 'likes' => 0, 'contents' => 5])
        ->and($report->totals(StatsPeriod::AllTime)['views'])->toBe(21);
})->group('TG-APP-25');

test('günlük seri dönemin her gününü içerir, boş günler sıfır', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Günlük');
    seedViews(ContentType::Makale, $article->id, [0 => 2, 3 => 1]);

    $series = app(ContentStatsReport::class)->daily(StatsPeriod::Last7Days);

    expect(array_keys($series))->toHaveCount(7)
        ->and(array_key_first($series))->toBe('2026-11-19')
        ->and($series['2026-11-25'])->toBe(['views' => 2, 'listens' => 0, 'likes' => 0])
        ->and($series['2026-11-22'])->toBe(['views' => 1, 'listens' => 0, 'likes' => 0])
        ->and($series['2026-11-20'])->toBe(['views' => 0, 'listens' => 0, 'likes' => 0])
        ->and(app(ContentStatsReport::class)->daily(StatsPeriod::AllTime))->toHaveCount(365);
})->group('TG-APP-25');

test('İstatistikler ekranı Editör ve Admin içindir; menüde Yönetim grubunda', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get(Statistics::getUrl())->assertOk()
        ->assertSee('data-test="istatistikler"', false)
        ->assertSee('çerez, IP adresi ve tarayıcı bilgisi saklanmaz');
    $this->actingAs(User::factory()->admin()->create())->get(Statistics::getUrl())->assertOk();
    $this->actingAs(User::factory()->create())->get(Statistics::getUrl())->assertForbidden();

    expect(Statistics::getUrl())->toEndWith('/panel/istatistikler');
})->group('TG-APP-25', 'TG-APP-01');

test('ekranın bileşenleri dönem süzgecine göre sayar', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $article = ContentFixtures::make(ContentType::Makale, 'Dönemli Yazı');
    seedViews(ContentType::Makale, $article->id, [0 => 2, 40 => 5]);

    Livewire::test(TopContentTable::class, ['group' => 'yazilar', 'pageFilters' => ['period' => '7']])
        ->assertSee('En çok okunan yazılar')
        ->assertSee('Dönemli Yazı')
        ->assertCanSeeTableRecords(['makale:'.$article->id]);

    $week = Livewire::test(StatisticsTotals::class, ['pageFilters' => ['period' => '7']])->assertSee('Son 7 gün');
    $all = Livewire::test(StatisticsTotals::class, ['pageFilters' => ['period' => 'tumu']])->assertSee('Tüm zamanlar');

    expect($week->html())->toMatch('/data-test="istatistik-okunma".*?stat-value[^>]*>\s*2\s*</s')
        ->and($all->html())->toMatch('/data-test="istatistik-okunma".*?stat-value[^>]*>\s*7\s*</s');
    Livewire::test(TopContentTable::class, ['group' => 'risaleler', 'pageFilters' => ['period' => '7']])->assertSee('Bu dönemde kayıt yok');
    Livewire::test(StatisticsChart::class, ['pageFilters' => ['period' => '30']])->assertSee('Günlük okunma, dinleme ve beğeni');

    Livewire::test(Statistics::class)->assertSet('filters.period', '30');
})->group('TG-APP-25');

test('en çok beğenilen sözler döneme göre sıralanır, toplam kartı ve grafikte görünür', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $first = WisdomFactory::saying('En çok beğenilen söz.');
    $second = WisdomFactory::saying('İkinci beğenilen söz.');
    $trashed = WisdomFactory::saying('Çöpteki beğenilen söz.');
    $old = WisdomFactory::saying('Eski dönem sözü.');

    $recorder = app(ContentStatsRecorder::class);
    foreach (range(1, 5) as $ignored) {
        $recorder->recordLike(ContentType::Soz, $first->id, Carbon::now());
    }
    foreach (range(1, 2) as $ignored) {
        $recorder->recordLike(ContentType::Soz, $second->id, Carbon::now()->subDays(2));
    }
    $recorder->recordLike(ContentType::Soz, $trashed->id, Carbon::now()->subDay());
    $recorder->recordLike(ContentType::Soz, 88_888, Carbon::now());
    foreach (range(1, 9) as $ignored) {
        $recorder->recordLike(ContentType::Soz, $old->id, Carbon::now()->subDays(20));
    }
    $trashed->delete();

    $report = app(ContentStatsReport::class);
    $week = $report->topForGroup('begenilen_sozler', StatsPeriod::Last7Days);

    expect(array_map(fn (StatsRow $row): array => [$row->title, $row->likes], $week))->toBe([
        ['En çok beğenilen söz.', 5],
        ['İkinci beğenilen söz.', 2],
        ['Çöpteki beğenilen söz.', 1],
        ['Silinmiş içerik', 1],
    ])
        ->and($week[2]->trashed)->toBeTrue()
        ->and($week[3]->missing)->toBeTrue()
        ->and($report->topForGroup('begenilen_sozler', StatsPeriod::Last30Days)[0]->title)->toBe('Eski dönem sözü.')
        ->and($report->totals(StatsPeriod::Last7Days)['likes'])->toBe(9)
        ->and($report->daily(StatsPeriod::Last7Days)['2026-11-25']['likes'])->toBe(6);

    Livewire::test(TopContentTable::class, ['group' => 'begenilen_sozler', 'pageFilters' => ['period' => '7']])
        ->assertSee('En çok beğenilen sözler')
        ->assertSee('Beğeni')
        ->assertSee('En çok beğenilen söz.')
        ->assertSee('Çöpteki beğenilen söz. (çöp kutusunda)')
        ->assertSee('Silinmiş içerik')
        ->assertSeeHtml('data-test="istatistik-begenilen-sozler"');

    $totals = Livewire::test(StatisticsTotals::class, ['pageFilters' => ['period' => '7']]);
    expect($totals->html())->toMatch('/data-test="istatistik-begeni".*?stat-value[^>]*>\s*9\s*</s');
})->group('TG-APP-25', 'TG-TST-10');
