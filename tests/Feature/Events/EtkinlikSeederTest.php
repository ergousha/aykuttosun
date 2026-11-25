<?php

declare(strict_types=1);

use App\Domain\Events\EventSettings;
use App\Domain\Events\EventStatus;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Page;
use App\Models\Setting;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Modules\EtkinlikSeeder;
use Illuminate\Support\Facades\DB;

/*
| Etkinlik tohumu (docs/kararlar.md K-D0-07): her ortamda ayar varsayılanları, aydınlatma metni sayfası ve onay metni
| v1; yalnızca yerelde örnek etkinlikler ve yalnızca test numaralı başvurular (TG-TST-06). Tekrar çalıştırılabilir.
*/

test('her ortamda: ayarlar, şifreli WhatsApp anahtarları, taslak aydınlatma sayfası ve onay metni v1; örnek yok', function (): void {
    $this->seed(EtkinlikSeeder::class);
    $this->seed(EtkinlikSeeder::class);

    $settings = app(Settings::class);
    $settings->flush();
    $page = Page::query()->where('slug', EventSettings::PRIVACY_PAGE_DEFAULT_SLUG)->sole();

    expect($settings->string(EventSettings::EMPTY_MESSAGE))->toBe('Şu an planlanmış etkinlik yok.')
        ->and($settings->int(EventSettings::DEFAULT_CAPACITY))->toBe(0)
        ->and($settings->string(EventSettings::DEFAULT_APPROVAL_MODE))->toBe('manual')
        ->and($settings->bool(WhatsAppSettings::ENABLED, true))->toBeFalse()
        ->and($settings->string(WhatsAppSettings::GRAPH_BASE_URL))->toBe('http://whatsapp-mock:8090')
        ->and($settings->array(WhatsAppSettings::BACKOFF_SECONDS))->toBe([60, 300, 900, 3600])
        ->and(Setting::query()->whereIn('key', WhatsAppSettings::ENCRYPTED)->where('is_encrypted', true)->count())->toBe(3)
        ->and($page->status)->toBe(ContentStatus::Draft)
        ->and($page->title)->toBe(EtkinlikSeeder::PRIVACY_TITLE)
        ->and(ConsentText::query()->count())->toBe(1)
        ->and(ConsentText::current()?->version)->toBe('v1')
        ->and(ConsentText::current()?->privacy_page_id)->toBe($page->id)
        ->and(Event::query()->withTrashed()->count())->toBe(0)
        ->and(DatabaseSeeder::moduleSeeders())->toContain(EtkinlikSeeder::class);
})->group('TG-CFG-09', 'TG-SEC-14', 'TG-SEC-15');

test('var olan ayara ve editörün değiştirdiği sayfaya dokunmaz', function (): void {
    app(Settings::class)->set(EventSettings::EMPTY_MESSAGE, 'Editörün metni');
    $this->seed(EtkinlikSeeder::class);
    Page::query()->where('slug', EventSettings::PRIVACY_PAGE_DEFAULT_SLUG)->sole()->update(['title' => 'Aydınlatma (düzeltilmiş)']);

    $this->seed(EtkinlikSeeder::class);

    expect(app(Settings::class)->string(EventSettings::EMPTY_MESSAGE))->toBe('Editörün metni')
        ->and(Page::query()->where('slug', EventSettings::PRIVACY_PAGE_DEFAULT_SLUG)->sole()->title)->toBe('Aydınlatma (düzeltilmiş)');
});

test('yerelde örnek etkinlikler ve başvurular; yalnızca test numaraları; ikinci çalıştırma kopya üretmez', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    $this->seed(EtkinlikSeeder::class);
    $counts = [Event::query()->count(), EventRegistration::query()->count(), BlockedNumber::query()->count()];
    $this->seed(EtkinlikSeeder::class);

    $events = Event::query()->withApprovedCount()->get()->keyBy('slug');
    $phones = array_merge(
        EventRegistration::query()->pluck('phone_e164')->all(),
        DB::table('participants')->pluck('phone_e164')->all(),
        BlockedNumber::query()->pluck('phone_e164')->all(),
    );

    expect([Event::query()->count(), EventRegistration::query()->count(), BlockedNumber::query()->count()])->toBe($counts)
        ->and($events->keys()->sort()->values()->all())->toBe(collect(EtkinlikSeeder::SAMPLE_SLUGS)->sort()->values()->all())
        ->and($events['ornek-zoom-dersi-basvuruya-acik']->eventStatus())->toBe(EventStatus::RegistrationOpen)
        ->and($events['ornek-zoom-dersi-kontenjan-dolu']->eventStatus())->toBe(EventStatus::Full)
        ->and($events['ornek-zoom-dersi-son-basvuru-gecti']->eventStatus())->toBe(EventStatus::Planned)
        ->and($events['ornek-zoom-dersi-iptal']->eventStatus())->toBe(EventStatus::Cancelled)
        ->and($events['ornek-gecmis-zoom-dersi']->eventStatus())->toBe(EventStatus::Completed)
        ->and($events['ornek-youtube-canli-yayin']->talkSeries?->slug)->toBe('irfan')
        ->and($events['ornek-zoom-dersi-basvuruya-acik']->zoomAccess())->not->toBeNull()
        ->and($phones)->each->toMatch('/^\+90555000000\d$/')
        ->and(EventRegistration::query()->whereNull('consent_version')->count())->toBe(0)
        ->and(Page::query()->where('slug', EventSettings::PRIVACY_PAGE_DEFAULT_SLUG)->sole()->status)->toBe(ContentStatus::Published);
})->group('TG-TST-06');
