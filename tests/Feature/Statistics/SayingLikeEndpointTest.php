<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Publishing\ContentStatus;
use App\Models\ContentStat;
use App\Providers\SecurityServiceProvider;
use App\Support\Statistics\ContentStatsRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\Support\DailyWisdom\WisdomFactory;

/*
| Söz beğeni sayacı (POST /i/begen/soz/{id}, docs/kararlar.md K-ED-11): yalnızca yayındaki sözleri
| content_stats_daily.likes sütununda İstanbul gününe göre atomik artırır; bot/prefetch isteklerini saymaz;
| hız sınırına (StrictThrottle:begeni) tabidir ve 204 + no-store + noindex döner.
*/

beforeEach(function (): void {
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-01 12:00:00', 'Europe/Istanbul'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('yayındaki söz için POST /i/begen/soz/{id} 204, no-store, noindex döner ve likes sayacını artırır', function (): void {
    $saying = WisdomFactory::saying('Kalp Allah’ın nazargâhıdır.');
    $headers = ['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36'];

    $this->withHeaders($headers)
        ->post('/i/begen/soz/'.$saying->id)
        ->assertNoContent()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->withHeaders($headers)
        ->post('/i/begen/soz/'.$saying->id)
        ->assertNoContent();

    $stat = ContentStat::query()
        ->where('content_type', ContentType::Soz->value)
        ->where('content_id', $saying->id)
        ->first();

    expect($stat)->not->toBeNull()
        ->and($stat?->likes)->toBe(2)
        ->and($stat?->views)->toBe(0)
        ->and($stat?->listens)->toBe(0)
        ->and($stat?->day?->toDateString())->toBe(ContentStatsRecorder::dayOf());
})->group('TG-APP-25', 'TG-TST-10');

test('taslak, zamanlanmış, silinmiş veya var olmayan söz için 404 döner ve istatistik yazmaz', function (): void {
    $draft = WisdomFactory::saying('Taslak söz.', ['status' => ContentStatus::Draft, 'published_at' => null]);
    $scheduled = WisdomFactory::saying('Zamanlanmış söz.', ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    $trashed = WisdomFactory::saying('Silinmiş söz.');
    $trashed->delete();

    foreach ([$draft->id, $scheduled->id, $trashed->id, 999_999] as $id) {
        $this->post('/i/begen/soz/'.$id)->assertNotFound();
    }

    expect(ContentStat::query()->count())->toBe(0);
})->group('TG-APP-25', 'TG-TST-10');

test('bot ve prefetch istekleri 204 alır ama beğeni sayacını artırmaz', function (): void {
    $saying = WisdomFactory::saying('Bot filtrelenir.');

    $this->withHeaders(['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])
        ->post('/i/begen/soz/'.$saying->id)
        ->assertNoContent();

    $this->withHeaders([
        'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36',
        'Purpose' => 'prefetch',
    ])
        ->post('/i/begen/soz/'.$saying->id)
        ->assertNoContent();

    expect(ContentStat::query()->count())->toBe(0);
})->group('TG-APP-25', 'TG-TST-10');

test('beğeni sayacı hız sınırını aşan isteklerde 429 döner', function (): void {
    $saying = WisdomFactory::saying('Hız sınırı denetimi.');
    $limit = SecurityServiceProvider::RATE_LIMITS['begeni'];

    for ($i = 0; $i < $limit; $i++) {
        $this->post('/i/begen/soz/'.$saying->id)->assertNoContent();
    }

    $this->post('/i/begen/soz/'.$saying->id)->assertStatus(429);
})->group('TG-SEC-10', 'TG-APP-25');
