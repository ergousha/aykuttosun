<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Publishing\ContentStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\ContentOverview;
use App\Filament\Widgets\OperationsOverview;
use App\Filament\Widgets\TodayWisdom;
use App\Filament\Widgets\TopContentLastWeek;
use App\Filament\Widgets\UpcomingEvents;
use App\Filament\Widgets\UpcomingScheduled;
use App\Filament\Widgets\WorkQueueOverview;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\ScheduledTaskRun;
use App\Models\User;
use App\Support\Backups\BackupRunner;
use App\Support\Operations\DashboardData;
use App\Support\Statistics\ContentStatsRecorder;
use App\Support\WhatsApp\MessageDispatcher;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Backups\BackupTesting;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\DailyWisdom\WisdomFactory;
use Tests\Support\WhatsApp\WhatsAppFixtures;

/*
| Özet ekranı (TG-APP-05, İG §3; docs/kararlar.md K-D3-06): içerik sayıları, zamanlanmışlar, yaklaşan etkinlikler ve
| bekleyen başvurular, en çok okunanlar, bugünün hikmeti; Admin'e bakım durumu (yedek, indirme uyarısı, çöp kutusu,
| anonimleştirme). Değerler 60 sn önbellekli; Editör yalnızca görebileceğini görür.
*/

uses(BackupTesting::class);

beforeEach(function (): void {
    Filament::setCurrentPanel('panel');
});

test('Özet bileşenleri: Admin hepsini, Editör bakım dışındakileri görür', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get('/panel')->assertOk()
        ->assertSeeLivewire(ContentOverview::class)
        ->assertSeeLivewire(OperationsOverview::class)
        ->assertSeeLivewire(WorkQueueOverview::class)
        ->assertSeeLivewire(UpcomingEvents::class)
        ->assertSeeLivewire(UpcomingScheduled::class)
        ->assertSeeLivewire(TopContentLastWeek::class)
        ->assertSeeLivewire(TodayWisdom::class);

    $this->actingAs(User::factory()->editor()->create())->get('/panel')->assertOk()
        ->assertSeeLivewire(ContentOverview::class)
        ->assertSeeLivewire(WorkQueueOverview::class)
        ->assertDontSeeLivewire(OperationsOverview::class)
        ->assertSee('Hızlı ekle');

    expect(OperationsOverview::canView())->toBeFalse();
})->group('TG-APP-05', 'TG-APP-01');

test('içerik sayıları duruma göre; tarihi gelmemiş yayın zamanlanmış sayılır; çöp kutusu sayılmaz', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    ContentFixtures::make(ContentType::Makale, 'Yayında 1');
    ContentFixtures::make(ContentType::Makale, 'Yayında 2');
    ContentFixtures::make(ContentType::Makale, 'Taslak', attributes: ['status' => ContentStatus::Draft]);
    ContentFixtures::make(ContentType::Makale, 'Yarın', attributes: ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    ContentFixtures::make(ContentType::Makale, 'Silinen')->delete();
    ContentFixtures::make(ContentType::Siir, 'Şiir');

    $counts = app(DashboardData::class)->contentCounts();

    expect(array_keys($counts))->toBe(['eser', 'makale', 'deneme', 'siir', 'soz', 'sohbet'])
        ->and($counts['makale'])->toBe(['label' => 'Makaleler', 'published' => 2, 'scheduled' => 1, 'draft' => 1, 'archived' => 0])
        ->and($counts['siir']['published'])->toBe(1);

    Livewire::test(ContentOverview::class)
        ->assertSee('Makaleler')
        ->assertSee('Yayında · 1 taslak, 1 zamanlanmış')
        ->assertSee('Onay bekleyen katılım talebi');

    Livewire::test(UpcomingScheduled::class)->assertSee('Yarın')->assertSee('Makale');
})->group('TG-APP-05', 'TG-APP-02');

test('değerler 60 saniye önbellekte', function (): void {
    ContentFixtures::make(ContentType::Makale, 'İlk');
    expect(app(DashboardData::class)->contentCounts()['makale']['published'])->toBe(1);

    ContentFixtures::make(ContentType::Makale, 'İkinci');
    expect(app(DashboardData::class)->contentCounts()['makale']['published'])->toBe(1);

    $this->travel(DashboardData::CACHE_TTL + 1)->seconds();
    expect(app(DashboardData::class)->contentCounts()['makale']['published'])->toBe(2);
})->group('TG-APP-05');

test('yaklaşan etkinlikler kontenjan ve bekleyen başvuru sayısıyla; geçmiş etkinliğin başvurusu sayılmaz', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $event = Event::factory()->published()->capacity(20)->startingAt(Carbon::now()->addDays(3))->create(['title' => 'Kelâm-ı Kadîm Dersi']);
    EventRegistration::factory()->for($event)->phone(1)->create();
    EventRegistration::factory()->for($event)->phone(2)->create();
    EventRegistration::factory()->for($event)->phone(3)->approved()->create();
    $past = Event::factory()->published()->past()->create(['title' => 'Geçmiş Ders']);
    EventRegistration::factory()->for($past)->phone(4)->create();

    $events = app(DashboardData::class)->upcomingEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0])->toMatchArray(['title' => 'Kelâm-ı Kadîm Dersi', 'approved' => 1, 'pending' => 2, 'capacity' => 20])
        ->and(app(DashboardData::class)->pendingRegistrations())->toBe(2)
        ->and(EventRegistration::query()->where('status', RegistrationStatus::Pending)->count())->toBe(3);

    Livewire::test(UpcomingEvents::class)->assertSee('Kelâm-ı Kadîm Dersi')->assertSee('1 / 20')->assertDontSee('Geçmiş Ders');
})->group('TG-APP-05', 'TG-APP-16');

test('Zoom etkinliğinde onaylılara giden Zoom bağlantısı mesajlarının durumu özette görünür (K-DE-04)', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    WhatsAppFixtures::configure();
    Http::fake([WhatsAppFixtures::MESSAGES_URL => static fn (Request $request) => $request['to'] === '905550000009'
        ? Http::response(WhatsAppFixtures::graphError(131026, 'Message undeliverable'), 400)
        : Http::response(['messages' => [['id' => 'wamid.'.$request['to']]]])]);
    $zoom = WhatsAppFixtures::event(['title' => 'Zoom Dersi', 'starts_at' => Carbon::now()->addDays(2)])->refresh();
    $template = WhatsAppFixtures::template();
    WhatsAppFixtures::approved($zoom, 1);
    WhatsAppFixtures::approved($zoom, 9);
    WhatsAppFixtures::approved($zoom, 3);
    $youtube = Event::factory()->published()->youtube()->startingAt(Carbon::now()->addDays(4))->create(['title' => 'Canlı Yayın']);

    app(MessageDispatcher::class)->sendNow($zoom, $template, SendAudience::Selected, EventRegistration::query()->where('event_id', $zoom->id)->where('phone_e164', '!=', '+905550000003')->pluck('id')->all());

    $rows = collect(app(DashboardData::class)->upcomingEvents())->keyBy('title');

    expect($rows['Zoom Dersi']['whatsapp'])->toBe(['delivered' => 0, 'failed' => 1, 'in_progress' => 1, 'not_sent' => 1])
        ->and($rows['Canlı Yayın']['whatsapp'])->toBeNull()
        ->and(UpcomingEvents::whatsappSummary($rows['Zoom Dersi']['whatsapp']))->toBe('İletildi 0 · Bekleyen 1 · İletilemedi 1 · Gönderilmedi 1');

    Livewire::test(UpcomingEvents::class)->assertSee('WhatsApp (Zoom bağlantısı)')->assertSee('İletilemedi 1')->assertSee($youtube->title);
})->group('TG-APP-05', 'TG-APP-18');

test('son 7 günün en çok okunanları', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $article = ContentFixtures::make(ContentType::Makale, 'Haftanın Yazısı');
    $recorder = app(ContentStatsRecorder::class);
    $recorder->recordView(ContentType::Makale, $article->id);
    $recorder->recordView(ContentType::Makale, $article->id);

    expect(app(DashboardData::class)->topContent()[0])->toMatchArray(['title' => 'Haftanın Yazısı', 'views' => 2]);

    Livewire::test(TopContentLastWeek::class)->assertSee('Haftanın Yazısı')->assertSee('İstatistikler');
})->group('TG-APP-05', 'TG-APP-25');

test('bugünün âyeti, hadisi ve sözü görünür', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    WisdomFactory::verse('Sabredenlerle beraberdir.', 'Bakara Suresi, 153');

    Livewire::test(TodayWisdom::class)->assertSee('Günün Âyeti')->assertSee('Günün Hadîs-i Şerîfi')->assertSee('Günün Sözü');
})->group('TG-APP-05');

test('Admin bakım durumunu görür: yedek yok uyarısı, çöp kutusu, anonimleştirmenin son çalışması', function (): void {
    Storage::fake('media');
    $this->useCommittedDataForBackups();
    $this->actingAs(User::factory()->admin()->create());
    ContentFixtures::make(ContentType::Makale, 'Çöpe')->delete();
    $run = ScheduledTaskRun::query()->create(['name' => 'participants-anonymize']);
    $run->forceFill(['last_started_at' => Carbon::now()->subHour(), 'last_succeeded_at' => Carbon::now()->subHour()])->save();

    $operations = app(DashboardData::class)->operations();

    expect($operations['backup']['name'])->toBeNull()
        ->and($operations['download']['due'])->toBeTrue()
        ->and($operations['trash'])->toBe(1)
        ->and($operations['anonymization']['last_run'])->not->toBeNull()
        ->and($operations['anonymization']['due'])->toBe(0);

    Livewire::test(OperationsOverview::class)
        ->assertSee('Henüz yedek alınmadı')
        ->assertSee('Hiç indirilmedi')
        ->assertSee('Çöp kutusu')
        ->assertSee('Anonimleştirme')
        ->assertSee('1 saat önce');

    app(BackupRunner::class)->runToCompletion();
    app(DashboardData::class)->forget();

    Livewire::test(OperationsOverview::class)->assertSee('Son yedek')->assertDontSee('Henüz yedek alınmadı');
})->group('TG-APP-05', 'TG-DB-11', 'TG-SEC-15');

test('Hızlı ekle yalnızca var olan oluşturma sayfalarına gider', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(Dashboard::class)
        ->assertActionExists('create-makale')
        ->assertActionExists('create-siir')
        ->assertActionExists('create-soz');
})->group('TG-APP-05');
