<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Events\EventMedium;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\TemplateType;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\HomeFeaturedItem;
use App\Models\MessageDelivery;
use App\Models\MessageSend;
use App\Models\MessageTemplate;
use App\Models\Page;
use App\Models\Saying;
use App\Models\TalkSeries;
use App\Models\User;
use App\Support\DailyWisdom\WisdomCalendar;
use App\Support\Operations\DashboardData;
use App\Support\Statistics\ContentStatsRecorder;
use Database\Seeders\Modules\SiteShellSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\DailyWisdom\WisdomFactory;
use Tests\Support\Kulliyat\KulliyatFixtures;
use Tests\Support\Media\CreatesMedia;

/*
| Sorgu bütçesi (TG-APP-24, Dalga E3): içerik sayısı 1x -> 10x ölçeklendiğinde ziyaretçi sayfaları
| (/, en büyük risale, /sozler, /etkinlikler) ile panel Özet (/panel) ekranının veritabanı sorgu sayısı
| sabit kalmalıdır (N+1 yok).
*/

function countQueriesDuring(callable $callback): int
{
    $count = 0;
    $listener = static function () use (&$count): void {
        $count++;
    };

    DB::listen($listener);

    try {
        $callback();
    } finally {
        // Test başına tek dinleyici birikmesin diye log yerine dinleme kapanışa kadar sayar.
    }

    return $count;
}

function seedScaleBatch(
    int $batchSize,
    BookSeries $series,
    MessageTemplate $template,
    User $admin,
    int $offset,
): Book {
    $largestBook = null;

    for ($i = 1; $i <= $batchSize; $i++) {
        $n = $offset + $i;
        ContentFixtures::make(ContentType::Makale, 'Ölçek Makale '.$n);
        ContentFixtures::make(ContentType::Deneme, 'Ölçek Deneme '.$n);
        ContentFixtures::make(ContentType::Siir, 'Ölçek Şiir '.$n);

        $saying = WisdomFactory::saying('Ölçek Söz '.$n.' hikmeti.');
        $saying->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, attributes: ['duration' => 15]));

        $blocks = [];
        for ($s = 1; $s <= 6; $s++) {
            $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Bölüm '.$s]];
            $blocks[] = ['type' => 'paragraph', 'data' => ['text' => 'İrfan risalesi metni '.$n.' bölüm '.$s.'.']];
        }

        $book = KulliyatFixtures::withMedia(KulliyatFixtures::book($series, [
            'title' => 'Ölçek Risale '.$n,
            'series_number' => $n,
            'sort_order' => $n,
            'body' => $blocks,
        ]));
        $largestBook = $book;

        $talk = TalkSeries::query()->create([
            'title' => 'Ölçek Sohbet '.$n,
            'summary' => 'Özet '.$n,
            'description' => ['Açıklama '.$n],
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now()->subDay(),
        ]);

        $event = Event::factory()->published()->capacity(50)->startingAt(Carbon::now()->addDays(2 + $n))->create([
            'title' => 'Ölçek Etkinlik '.$n,
            'medium' => EventMedium::Zoom,
            'talk_series_id' => $talk->id,
        ]);
        $event->syncMedia(MediaRole::Cover, CreatesMedia::make(MediaType::Image));

        $approved = EventRegistration::factory()->for($event)->phone(1)->approved()->create();
        EventRegistration::factory()->for($event)->phone(2)->approved()->create();
        EventRegistration::factory()->for($event)->phone(3)->create(['status' => RegistrationStatus::Pending]);

        $send = MessageSend::query()->create([
            'event_id' => $event->id,
            'message_template_id' => $template->id,
            'template_type' => TemplateType::ZoomLink,
            'audience' => 'approved',
            'created_by' => $admin->id,
        ]);

        MessageDelivery::query()->forceCreate([
            'message_send_id' => $send->id,
            'message_template_id' => $template->id,
            'event_id' => $event->id,
            'event_registration_id' => $approved->id,
            'template_type' => TemplateType::ZoomLink,
            'attempt_group' => 1,
            'recipient_masked' => '+90555***0001',
            'status' => DeliveryStatus::Delivered,
            'requested_by' => $admin->id,
        ]);
    }

    assert($largestBook instanceof Book);

    return $largestBook;
}

test('ana sayfa, risale, sözler, etkinlikler ve panel özeti 1x -> 10x içerikte sabit sorgu sayısıyla çalışır', function (): void {
    Storage::fake('media', ['url' => '/media']);
    config(['page-cache.enabled' => false]);
    $this->seed([RoleSeeder::class, SettingsSeeder::class, SiteShellSeeder::class]);

    $admin = User::factory()->admin()->create();
    Filament::setCurrentPanel('panel');

    $today = Carbon::now('Europe/Istanbul')->toDateString();
    $verse = WisdomFactory::verse('Günün âyeti.', 'Bakara, 2/153');
    $hadith = WisdomFactory::hadith('Günün hadisi.', 'Buhârî, İman, 1');
    $saying = WisdomFactory::saying('Günün sözü.');
    $saying->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, attributes: ['duration' => 10]));

    $calendar = app(WisdomCalendar::class);
    $calendar->assign(WisdomKind::Verse, $verse->id, $today);
    $calendar->assign(WisdomKind::Hadith, $hadith->id, $today);
    $calendar->assign(WisdomKind::Saying, $saying->id, $today);

    $bio = Page::factory()->system(PageTemplate::Biography)->published()->create();
    $bio->syncMedia(MediaRole::Portrait, CreatesMedia::make(MediaType::Image));

    $article = ContentFixtures::make(ContentType::Makale, 'Vitrin Makalesi');
    $essay = ContentFixtures::make(ContentType::Deneme, 'Vitrin Denemesi');
    $poem = ContentFixtures::make(ContentType::Siir, 'Vitrin Şiiri');

    foreach ([[ContentType::Makale, $article->getKey(), 1], [ContentType::Deneme, $essay->getKey(), 2], [ContentType::Siir, $poem->getKey(), 3]] as [$type, $id, $order]) {
        HomeFeaturedItem::query()->create(['content_type' => $type, 'content_id' => $id, 'sort_order' => $order]);
    }

    $series = KulliyatFixtures::series(['title' => 'İrfan Risaleleri']);
    $template = MessageTemplate::factory()->create();

    $largest1x = seedScaleBatch(2, $series, $template, $admin, offset: 0);

    app(ContentStatsRecorder::class)->recordView(ContentType::Makale, (int) $article->getKey());

    $measure = function (string $risaleSlug) use ($admin): array {
        // İlk ziyaret isteğinde oluşan oturum/önbellek başlatmasını ölçüm dışına al.
        test()->get('/')->assertOk();

        $counts = [];
        $counts['home'] = countQueriesDuring(fn () => test()->get('/')->assertOk());
        $counts['risale'] = countQueriesDuring(fn () => test()->get('/risale/'.$risaleSlug)->assertOk());
        $counts['sozler'] = countQueriesDuring(fn () => test()->get('/sozler')->assertOk());
        $counts['etkinlikler'] = countQueriesDuring(fn () => test()->get('/etkinlikler')->assertOk());

        app(DashboardData::class)->forget();
        test()->actingAs($admin);
        // İlk istekte oturum satırı oluşsun; ölçülen panel isteği oturum ısınmış hâli yansıtır.
        test()->get('/panel')->assertOk();
        app(DashboardData::class)->forget();
        $counts['panel'] = countQueriesDuring(fn () => test()->get('/panel')->assertOk());

        auth()->logout();
        session()->flush();

        return $counts;
    };

    $queries1x = $measure($largest1x->slug);

    // 10x içerik ekle (+18 kayıt daha -> toplam 20x ölçekli kayıt kümesi)
    $largest10x = seedScaleBatch(18, $series, $template, $admin, offset: 100);

    $queries10x = $measure($largest10x->slug);

    expect($queries10x['home'])->toBe($queries1x['home'])
        ->and($queries10x['risale'])->toBe($queries1x['risale'])
        ->and($queries10x['sozler'])->toBe($queries1x['sozler'])
        ->and($queries10x['etkinlikler'])->toBe($queries1x['etkinlikler'])
        ->and($queries10x['panel'])->toBe($queries1x['panel']);
})->group('TG-APP-24');

test('tam sayfa önbelleği açıkken önbellekli ziyaretçi sayfaları sıfır veritabanı sorgusuyla sunulur', function (): void {
    Storage::fake('media', ['url' => '/media']);
    config(['page-cache.enabled' => true]);
    $this->seed([RoleSeeder::class, SettingsSeeder::class, SiteShellSeeder::class]);

    $series = KulliyatFixtures::series(['title' => 'İrfan Risaleleri']);
    $book = KulliyatFixtures::book($series, ['title' => 'İnsan']);
    Saying::query()->create(['text' => 'Örnek söz.', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    Event::factory()->published()->create();

    foreach (['/', '/risale/'.$book->slug, '/sozler', '/etkinlikler'] as $path) {
        $this->get($path)->assertOk()->assertHeader('X-Page-Cache', 'MISS');
        $queries = countQueriesDuring(fn () => test()->get($path)->assertOk()->assertHeader('X-Page-Cache', 'HIT'));
        expect($queries)->toBe(0);
    }
})->group('TG-APP-24');
