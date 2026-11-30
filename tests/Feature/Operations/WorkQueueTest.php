<?php

declare(strict_types=1);

use App\Domain\WorkQueue\WorkQueueIssueState;
use App\Filament\Pages\WorkQueue;
use App\Filament\Widgets\WorkQueueOverview;
use App\Models\User;
use App\Support\WorkQueue\GitHubWorkQueueClient;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function githubIssuePayload(int $number, array $overrides = []): array
{
    return array_merge([
        'number' => $number,
        'title' => sprintf('Görev #%d', $number),
        'state' => 'open',
        'created_at' => '2026-11-28T09:00:00Z',
        'closed_at' => null,
        'body' => "## Özet\n\nGörev açıklaması #{$number}",
        'html_url' => sprintf('https://github.com/ergousha/aykuttosun/issues/%d', $number),
        'user' => ['login' => 'ergousha'],
        'labels' => [
            ['name' => 'enhancement', 'color' => 'a2eeef'],
        ],
    ], $overrides);
}

beforeEach(function (): void {
    Filament::setCurrentPanel('panel');
    config([
        'services.github.enabled' => true,
        'services.github.repository' => 'ergousha/aykuttosun',
        'services.github.cache_ttl' => 300,
        'services.github.stale_ttl' => 86_400,
        'services.github.timeout' => 5,
        'services.github.max_pages' => 5,
        'services.github.refresh_cooldown' => 30,
    ]);
});

test('api.github.com giden HTTP izin listesinde yer alır', function (): void {
    expect(config('services.outbound_allowlist'))->toContain('api.github.com');
})->group('TG-SEC-16');

test('Yönetici ve Editör İş Kuyruğu sayfasına erişir, oturumsız kullanıcı girişe yönlendirilir', function (): void {
    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => Http::response([
            githubIssuePayload(37, ['title' => 'İş kuyruğu ekle']),
        ]),
    ]);

    $this->get('/panel/is-kuyrugu')->assertRedirect('/panel/login');

    $this->actingAs(User::factory()->admin()->create())
        ->get('/panel/is-kuyrugu')
        ->assertOk()
        ->assertSee('İş Kuyruğu')
        ->assertSee('#37 · İş kuyruğu ekle');

    $this->actingAs(User::factory()->editor()->create())
        ->get('/panel/is-kuyrugu')
        ->assertOk()
        ->assertSee('#37 · İş kuyruğu ekle');

    // İki istek de önbellekten karşılandı; GitHub'a yalnızca 1 istek gitti.
    Http::assertSentCount(1);
})->group('TG-APP-01', 'TG-APP-05');

test('Pull Request kayıtları elenir; sekmeler, Türkçe etiketler, arama ve detay modalı çalışır', function (): void {
    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => Http::response([
            githubIssuePayload(37, [
                'title' => 'İş kuyruğu sayfası',
                'state' => 'open',
                'body' => "## Amaç\n\n**Önemli** detay\n\n<script>alert(1)</script>",
                'labels' => [
                    ['name' => 'enhancement', 'color' => 'a2eeef'],
                ],
            ]),
            githubIssuePayload(32, [
                'title' => 'Editör görsel kenarlığı',
                'state' => 'closed',
                'created_at' => '2026-11-28T08:00:00Z',
                'closed_at' => '2026-11-29T10:00:00Z',
                'labels' => [
                    ['name' => 'bug', 'color' => 'd73a4a'],
                ],
            ]),
            array_merge(githubIssuePayload(34, ['title' => 'Bunu gizle PR']), [
                'pull_request' => ['url' => 'https://api.github.com/repos/ergousha/aykuttosun/pulls/34'],
            ]),
        ]),
    ]);

    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(WorkQueue::class)
        ->assertOk()
        // Varsayılan sekme: Açık
        ->assertSee('#37 · İş kuyruğu sayfası')
        ->assertSee('Geliştirme')
        ->assertDontSee('#32 · Editör görsel kenarlığı')
        ->assertDontSee('Bunu gizle PR')
        // Kapalı sekmesine geçiş: kapanma süresi ve Türkçe Hata etiketi görünür
        ->set('activeTab', WorkQueueIssueState::Closed->value)
        ->assertSee('#32 · Editör görsel kenarlığı')
        ->assertSee('Hata')
        ->assertSee('1 gün 2 saat')
        ->assertDontSee('#37 · İş kuyruğu sayfası')
        // Tümü sekmesi + etiket filtresi
        ->set('activeTab', WorkQueueIssueState::All->value)
        ->assertSee('#37 · İş kuyruğu sayfası')
        ->assertSee('#32 · Editör görsel kenarlığı')
        ->filterTable('label', 'bug')
        ->assertSee('#32 · Editör görsel kenarlığı')
        ->assertDontSee('#37 · İş kuyruğu sayfası')
        ->resetTableFilters()
        // Arama
        ->searchTable('#37')
        ->assertSee('#37 · İş kuyruğu sayfası')
        ->assertDontSee('#32 · Editör görsel kenarlığı')
        // Salt okunur detay modalı
        ->mountAction(TestAction::make('view')->table('37'))
        ->assertMountedActionModalSee('İş kuyruğu sayfası')
        ->assertMountedActionModalSee('Önemli')
        ->assertMountedActionModalDontSee("GitHub'da aç")
        ->assertMountedActionModalDontSeeHtml('<script>alert(1)</script>');
})->group('TG-APP-05', 'TG-SEC-08');

test('sayfalama performans için kayıtları sayfa başına böler', function (): void {
    $issues = [];
    for ($i = 1; $i <= 20; $i++) {
        $issues[] = githubIssuePayload($i, [
            'title' => sprintf('Görev kaydı %02d', $i),
            'created_at' => sprintf('2026-11-%02dT10:00:00Z', $i),
        ]);
    }

    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => Http::response($issues),
    ]);

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(WorkQueue::class)
        ->assertSee('#20 · Görev kaydı 20')
        ->assertSee('#6 · Görev kaydı 06')
        ->assertDontSee('#5 · Görev kaydı 05')
        ->call('gotoPage', 2, 'page')
        ->assertSee('#5 · Görev kaydı 05')
        ->assertDontSee('#20 · Görev kaydı 20');
})->group('TG-APP-05');

test('ETag 304 yanıtı saatlik kotayı tüketmeden taze önbelleği yeniler', function (): void {
    $call = 0;

    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => function (Request $request) use (&$call) {
            $call++;

            if ($call === 1) {
                return Http::response([
                    githubIssuePayload(37, ['title' => 'Önbellekli kayıt']),
                ], 200, ['ETag' => '"etag-v1"']);
            }

            expect($request->header('If-None-Match'))->toBe(['"etag-v1"']);

            return Http::response('', 304, ['ETag' => '"etag-v1"']);
        },
    ]);

    $client = app(GitHubWorkQueueClient::class);
    $first = $client->snapshot();

    expect($first->available)->toBeTrue()
        ->and($first->issues)->toHaveCount(1);

    // Önbellek süresi dolunca If-None-Match gönderilir ve 304 ile mevcut veri korunur.
    $this->travel(305)->seconds();
    $second = $client->snapshot();

    expect($second->available)->toBeTrue()
        ->and($second->stale)->toBeFalse()
        ->and($second->issues)->toHaveCount(1)
        ->and($second->issues[0]->title)->toBe('Önbellekli kayıt');

    Http::assertSentCount(2);
})->group('TG-APP-05', 'TG-TST-06');

test('oran sınırı veya bağlantı hatasında bayat önbellek uyarıyla korunur ve geri çekilme uygulanır', function (): void {
    $call = 0;

    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => function () use (&$call) {
            $call++;

            if ($call === 1) {
                return Http::response([
                    githubIssuePayload(37, ['title' => 'Kayıtlı veri']),
                ]);
            }

            return Http::response(['message' => 'API rate limit exceeded'], 403, [
                'X-RateLimit-Remaining' => '0',
            ]);
        },
    ]);

    $client = app(GitHubWorkQueueClient::class);
    $client->snapshot();

    $this->travel(305)->seconds();
    $stale = $client->snapshot();

    expect($stale->available)->toBeTrue()
        ->and($stale->stale)->toBeTrue()
        ->and($stale->warning)->toContain('saatlik istek sınırına ulaşıldı')
        ->and($stale->issues)->toHaveCount(1);

    // 60 saniyelik geri çekilme süresince ek HTTP isteği atılmaz.
    $client->snapshot();
    Http::assertSentCount(2);

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test(WorkQueue::class)
        ->assertSee('Önbellekteki veriler gösteriliyor')
        ->assertSee('#37 · Kayıtlı veri');
})->group('TG-APP-05', 'TG-TST-06');

test('soğuk önbellekte bağlantı kesilirse sayfa ve Dashboard çökmeden zarif uyarı gösterir', function (): void {
    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => fn (): never => throw new ConnectionException('zaman aşımı'),
    ]);

    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(WorkQueue::class)
        ->assertOk()
        ->assertSee('GitHub verisi alınamadı');

    Livewire::test(WorkQueueOverview::class)
        ->assertOk()
        ->assertSee('Açık işler')
        ->assertSee('Ortalama kapanma süresi')
        ->assertSee('—');
})->group('TG-APP-05', 'TG-TST-06');

test('Dashboard İş Kuyruğu bileşeni açık iş sayısını ve kapatılanların ortalama süresini gösterir', function (): void {
    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => Http::response([
            githubIssuePayload(37, ['state' => 'open']),
            githubIssuePayload(36, ['state' => 'open']),
            githubIssuePayload(33, [
                'state' => 'closed',
                'created_at' => '2026-11-28T08:00:00Z',
                'closed_at' => '2026-11-28T10:00:00Z',
            ]),
            githubIssuePayload(32, [
                'state' => 'closed',
                'created_at' => '2026-11-29T08:00:00Z',
                'closed_at' => '2026-11-29T14:00:00Z',
            ]),
        ]),
    ]);

    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(WorkQueueOverview::class)
        ->assertOk()
        ->assertSeeInOrder(['Açık işler', '2', 'Ortalama kapanma süresi', '4 saat'])
        ->assertSee('2 kapatılan işin ortalama açık kalma süresi');
})->group('TG-APP-05');

test('manuel yenileme eylemi bekleme süresine uyarak oran sınırını korur', function (): void {
    Http::fake([
        'https://api.github.com/repos/ergousha/aykuttosun/issues*' => Http::sequence()
            ->push([githubIssuePayload(1, ['title' => 'İlk durum'])])
            ->push([githubIssuePayload(1, ['title' => 'Güncel durum'])]),
    ]);

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(WorkQueue::class)
        ->assertSee('#1 · İlk durum')
        ->callAction('refresh')
        ->assertSee('#1 · Güncel durum')
        // Bekleme süresi dolmadan ikinci yenileme yeni HTTP isteği atmaz
        ->callAction('refresh');

    Http::assertSentCount(2);
})->group('TG-APP-05', 'TG-TST-06');
