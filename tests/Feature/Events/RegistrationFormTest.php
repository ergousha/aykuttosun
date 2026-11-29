<?php

declare(strict_types=1);

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationResult;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Http\Middleware\StrictThrottle;
use App\Models\BlockedNumber;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Page;
use App\Models\Participant;
use App\Support\Events\ConsentRecorder;
use App\Support\Events\EventCatalog;
use App\Support\Events\RegistrationSubmission;
use App\Support\Events\VisitorRegistrar;
use App\Support\Http\Turnstile;
use App\Support\Logging\MaskPhoneNumbers;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\Events\EventFixtures;

/*
| Katılım talebi formu (İG §4.7.2; TG-APP-15, TG-DB-07, TG-SEC-07, TG-SEC-10, TG-SEC-13, TG-SEC-14;
| docs/kararlar.md K-D1-02..04). Bot doğrulaması testlerde sahte sürücüdedir: gerçek Turnstile çağrılmaz
| (TG-TST-06); gerçek sürücünün davranışı Http::fake ile sınanır. Telefonlar yalnızca +90 555 000 00 0X.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    EventFixtures::consent();
    RateLimiter::clear('katilim');
    $this->event = Event::factory()->published()->create();
    $this->formUrl = $this->event->path().'/katilim';
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('form ayrı adreste, web grubunda: CSRF belirteci, no-store, önbelleğe girmez; etkinlik sayfası belirteç taşımaz', function (): void {
    config(['page-cache.enabled' => true]);

    $form = $this->get($this->formUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('X-Page-Cache');
    $html = (string) preg_replace('/\s+/', ' ', (string) $form->getContent());

    expect($html)->toContain('name="_token"')
        ->toContain('data-test="katilim-formu"')
        ->toContain('name="onay_surumu" value="v1"')
        ->toContain('<a href="/sayfa/aydinlatma-metni" target="_blank" rel="noopener" data-test="aydinlatma-metni-baglantisi">Aydınlatma Metni</a>')
        ->toMatch('/<option value="TR"\s*selected\s*>\s*Türkiye \(\+90\)<\/option>/')
        ->toMatch('/<option value="DE"\s*>\s*Almanya \(\+49\)<\/option>/')
        ->toContain('name="web_sitesi"')
        ->toContain('value="'.Turnstile::FAKE_PASSING_TOKEN.'"')
        ->toContain('noindex')
        ->not->toContain('challenges.cloudflare.com');

    $this->get($this->event->path())->assertHeader('X-Page-Cache', 'MISS');
    expect((string) $this->get($this->event->path())->assertHeader('X-Page-Cache', 'HIT')->getContent())->not->toContain('name="_token"');

    $routes = app('router')->getRoutes();
    expect($routes->getByName('site.etkinlik')?->gatherMiddleware())->toContain('site')
        ->and($routes->getByName('site.etkinlik.katilim')?->gatherMiddleware())->toContain('web')->not->toContain('site')
        ->and($routes->getByName('site.etkinlik.katilim.gonder')?->gatherMiddleware())->toContain('web', StrictThrottle::class.':katilim');
})->group('TG-APP-15', 'TG-SEC-07', 'TG-APP-24');

test('geçerli başvuru: Onay Bekliyor, E.164 telefon, katılımcı, rıza sürümü ve zamanı; başarı sayfası', function (): void {
    $this->post($this->formUrl, EventFixtures::form(1, ['telefon' => '0 (555) 000 00 01', 'devam' => '1', 'eposta' => 'AYSE@Ornek.test']))
        ->assertRedirect($this->event->path().'/katilim/alindi')
        ->assertSessionHasNoErrors();

    $registration = EventRegistration::query()->sole();

    expect($registration->status)->toBe(RegistrationStatus::Pending)
        ->and($registration->phone_e164)->toBe('+905550000001')
        ->and($registration->full_name)->toBe('Ayşe Yılmaz')
        ->and($registration->email)->toBe('ayse@ornek.test')
        ->and($registration->city)->toBe('Konya')
        ->and($registration->note)->toBe('Derslere düzenli katılmak istiyorum.')
        ->and($registration->wants_continuation)->toBeFalse() // etkinlik devamlılık sunmuyor
        ->and($registration->source)->toBe(RegistrationSource::Form)
        ->and($registration->consent_version)->toBe('v1')
        ->and($registration->consent_method)->toBe(ConsentMethod::Form)
        ->and($registration->consented_at?->toIso8601String())->toBe('2026-11-25T10:00:00+00:00')
        ->and($registration->participant_id)->toBe(Participant::query()->sole()->id);

    $this->followRedirects($this->post($this->formUrl, EventFixtures::form(2)))
        ->assertOk()
        ->assertSee('Katılım talebiniz alınmıştır.')
        ->assertSee('Talebiniz onaylandığında Zoom bağlantısı etkinlik öncesinde WhatsApp üzerinden size iletilecektir.');

    // Başarı sayfası doğrudan açılırsa etkinliğe döner (yenileme formu yeniden göndermez).
    $this->get($this->event->path().'/katilim/alindi')->assertRedirect($this->event->path());
})->group('TG-APP-15', 'TG-SEC-14');

test('devamlılık tercihi sunulan etkinlikte kaydedilir; yabancı numara seçilen ülkeye göre okunur', function (): void {
    $event = Event::factory()->published()->create(['title' => 'Haftalık Ders', 'offers_continuation' => true]);

    expect((string) preg_replace('/\s+/', ' ', (string) $this->get($event->path().'/katilim')->getContent()))
        ->toContain('Bu ders serisinin sonraki haftalardaki oturumlarına da katılmak istiyorum.');
    $this->post($event->path().'/katilim', EventFixtures::form(1, ['ulke' => 'DE', 'telefon' => '0151 23456789', 'devam' => '1']))->assertSessionHasNoErrors();

    $registration = EventRegistration::query()->sole();

    expect($registration->wants_continuation)->toBeTrue()
        ->and($registration->phone_e164)->toBe('+4915123456789');
})->group('TG-APP-15');

test('geçersiz cep telefonu reddedilir (TG §9.2 örnekleri ve sabit hat)', function (string $number): void {
    $this->from($this->formUrl)->post($this->formUrl, EventFixtures::form(1, ['telefon' => $number]))
        ->assertRedirect($this->formUrl)
        ->assertSessionHasErrors(['telefon' => 'Lütfen geçerli bir cep telefonu numarası girin.']);

    expect(EventRegistration::query()->count())->toBe(0);

    $this->followRedirects($this->from($this->formUrl)->post($this->formUrl, EventFixtures::form(1, ['telefon' => $number])))
        ->assertSee('Lütfen geçerli bir cep telefonu numarası girin.')
        ->assertSee('aria-invalid="true"', false);
})->with(['12345', '+90 212 abc', '0000000000', '0212 000 00 00', ''])->group('TG-APP-15');

test('zorunlu alanlar ve onay kutusu sunucuda denetlenir; not zorunluluğu etkinliğe göredir', function (): void {
    $event = Event::factory()->published()->create(['title' => 'Notlu Ders', 'note_required' => true]);

    $this->post($event->path().'/katilim', EventFixtures::form(1, ['ad_soyad' => ' ', 'sehir' => ' ', 'onay' => null, 'not' => '', 'eposta' => 'gecersiz', 'ulke' => 'XX']))
        ->assertSessionHasErrors([
            'ad_soyad' => 'Lütfen adınızı ve soyadınızı yazın.',
            'sehir' => 'Lütfen şehir / ülke bilginizi yazın.',
            'onay' => 'Başvurunun alınabilmesi için açık rıza onay kutusunu işaretlemelisiniz.',
            'not' => 'Bu etkinlik için kısa bir katılım notu yazmanız gerekiyor.',
            'eposta',
            'ulke' => 'Lütfen listeden bir ülke kodu seçin.',
        ]);

    $this->post($this->formUrl, EventFixtures::form(1, ['not' => '']))->assertSessionHasNoErrors();

    expect(EventRegistration::query()->count())->toBe(1);
})->group('TG-APP-15', 'TG-SEC-14');

test('aynı numarayla ikinci başvuru yeni kayıt açmaz ve dostça uyarı gösterir (farklı yazımla da)', function (): void {
    $this->post($this->formUrl, EventFixtures::form(3))->assertRedirect($this->event->path().'/katilim/alindi');
    $this->post($this->formUrl, EventFixtures::form(3, ['telefon' => '+90 555 000 0003', 'ad_soyad' => 'Başka Ad']))
        ->assertRedirect($this->formUrl)
        ->assertSessionHas('katilim.bilgi', EventRegistration::DUPLICATE_MESSAGE);

    $this->get($this->formUrl)->assertSee('Bu etkinlik için katılım talebiniz zaten alınmıştır.');

    expect(EventRegistration::query()->where('phone_e164', '+905550000003')->count())->toBe(1)
        ->and(RegistrationResult::Duplicate->message($this->event->medium))->toBe(EventRegistration::DUPLICATE_MESSAGE);
})->group('TG-DB-07', 'TG-APP-15');

test('ön denetimi aynı anda geçen ikinci kayıt veritabanının benzersiz indeksine takılır', function (): void {
    $event = app(EventCatalog::class)->findVisible($this->event->slug);
    $phone = PhoneNumber::parseMobile('05550000004');

    // Ön denetimden sonra, INSERT'ten hemen önce başka bir isteğin kaydı yazılmış gibi.
    EventRegistration::creating(static function (EventRegistration $registration) use ($phone): void {
        if ($registration->full_name === 'İkinci İstek') {
            DB::table('event_registrations')->insert(['event_id' => $registration->event_id, 'full_name' => 'Birinci İstek', 'phone_e164' => $phone->e164(), 'status' => 'pending', 'source' => 'form', 'wants_continuation' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    $result = app(VisitorRegistrar::class)->register($event, new RegistrationSubmission('İkinci İstek', $phone, null, null, null, false, 'v1', Turnstile::FAKE_PASSING_TOKEN, false));

    expect($result)->toBe(RegistrationResult::Duplicate)
        ->and(EventRegistration::query()->where('phone_e164', $phone->e164())->count())->toBe(1);
})->group('TG-DB-07');

test('engellenen numaranın talebi Reddedildi açılır; ziyaretçi engellendiğini öğrenmez', function (): void {
    BlockedNumber::query()->create(['phone_e164' => '0555 000 00 09', 'reason' => 'Kurallara uymayan mesajlar']);

    $this->followRedirects($this->post($this->formUrl, EventFixtures::form(9)))->assertSee('Katılım talebiniz alınmıştır.');

    $registration = EventRegistration::query()->sole();

    expect($registration->status)->toBe(RegistrationStatus::Rejected)
        ->and($registration->decision_note)->toBe(VisitorRegistrar::BLOCKED_NOTE)
        ->and($registration->hasConsent())->toBeTrue();
})->group('TG-APP-15', 'TG-APP-16');

test('otomatik onaylı etkinlikte yer varsa Onaylandı, eşzamanlı başvuruyla yer bittiyse Yedek Liste', function (): void {
    $event = Event::factory()->published()->automaticApproval()->capacity(1)->create(['title' => 'Otomatik Ders']);

    $this->followRedirects($this->post($event->path().'/katilim', EventFixtures::form(1)))
        ->assertSee('Katılım talebiniz alınmıştır ve onaylanmıştır.');

    expect(EventRegistration::query()->sole()->status)->toBe(RegistrationStatus::Approved);

    $second = Event::factory()->published()->automaticApproval()->capacity(1)->create(['title' => 'Yarışlı Ders']);
    $stale = app(EventCatalog::class)->findVisible($second->slug); // onaylı sayısı 0 iken okundu
    EventRegistration::factory()->for($second)->phone(5)->approved()->create();

    $result = app(VisitorRegistrar::class)->register($stale, new RegistrationSubmission('Ali Veli', PhoneNumber::parseMobile('05550000006'), null, null, null, false, 'v1', Turnstile::FAKE_PASSING_TOKEN, false));

    expect($result)->toBe(RegistrationResult::Waitlisted)
        ->and(EventRegistration::query()->where('phone_e164', '+905550000006')->sole()->status)->toBe(RegistrationStatus::Waitlisted)
        ->and($result->message($second->medium))->toContain('yedek listeye alındınız');
})->group('TG-APP-16');

test('kapalı form (kontenjan dolu, son başvuru geçti, iptal) kayıt almaz ve nedenini gösterir', function (string $state, string $message): void {
    $event = match ($state) {
        'dolu' => Event::factory()->published()->capacity(1)->create(['title' => 'Dolu']),
        'son-basvuru' => Event::factory()->published()->registrationClosed()->create(['title' => 'Kapalı']),
        'iptal' => Event::factory()->published()->cancelled()->create(['title' => 'İptal']),
    };

    if ($state === 'dolu') {
        EventRegistration::factory()->for($event)->phone(8)->approved()->create();
    }

    $this->get($event->path().'/katilim')->assertOk()->assertSee($message)->assertDontSee('data-test="katilim-formu"', false);
    $this->post($event->path().'/katilim', EventFixtures::form(1))->assertRedirect($event->path().'/katilim');

    expect(EventRegistration::query()->where('phone_e164', '+905550000001')->exists())->toBeFalse();
})->with([
    ['dolu', 'Kontenjan dolmuştur.'],
    ['son-basvuru', 'Son başvuru tarihi geçmiştir.'],
    ['iptal', 'Bu etkinlik iptal edilmiştir.'],
])->group('TG-APP-15', 'TG-APP-16');

test('kayıt gerektirmeyen (YouTube) ve görünmeyen etkinliğin formu yoktur', function (): void {
    $youtube = Event::factory()->published()->youtube()->create();

    $this->get($youtube->path().'/katilim')->assertOk()->assertSee('Bu etkinlik için katılım talebi gerekmez.');
    $this->get(Event::factory()->create(['title' => 'Taslak'])->path().'/katilim')->assertNotFound();
    $this->post('/etkinlik/olmayan/katilim', EventFixtures::form())->assertNotFound();
})->group('TG-APP-15');

test('aydınlatma metni yayında değilse form açılmaz ve kayıt alınmaz', function (): void {
    Page::query()->where('slug', 'aydinlatma-metni')->sole()->update(['status' => 'draft', 'published_at' => null]);

    $this->get($this->formUrl)->assertSee('Başvurular şu an alınamıyor.')->assertDontSee('data-test="katilim-formu"', false);
    $this->post($this->formUrl, EventFixtures::form())->assertRedirect($this->formUrl);

    expect(EventRegistration::query()->count())->toBe(0);
})->group('TG-SEC-15');

test('bot doğrulaması başarısız veya eksikse kayıt alınmaz', function (?string $token): void {
    $this->post($this->formUrl, EventFixtures::form(1, [Turnstile::FIELD => $token]))
        ->assertRedirect($this->formUrl)
        ->assertSessionHasErrors(['katilim' => RegistrationResult::BotCheckFailed->message($this->event->medium)]);

    expect(EventRegistration::query()->count())->toBe(0);
})->with([Turnstile::FAKE_FAILING_TOKEN, null])->group('TG-APP-15');

test('bal küpü dolu gönderim kaydedilmez ama ziyaretçiye başarı görünür', function (): void {
    Log::spy();

    $this->post($this->formUrl, EventFixtures::form(1, ['web_sitesi' => 'http://spam.example']))
        ->assertRedirect($this->event->path().'/katilim/alindi');

    expect(EventRegistration::query()->count())->toBe(0);
})->group('TG-APP-15');

test('onay metni o arada yenilendiyse yeniden onay istenir', function (): void {
    app(ConsentRecorder::class)->publishText('Yeni onay metni. Aydınlatma Metni’ni okudum.');

    $this->post($this->formUrl, EventFixtures::form(1, ['onay_surumu' => 'v1']))
        ->assertSessionHasErrors(['katilim' => RegistrationResult::ConsentOutdated->message($this->event->medium)]);
    $this->get($this->formUrl)->assertSee('name="onay_surumu" value="v2"', false);
    $this->post($this->formUrl, EventFixtures::form(1, ['onay_surumu' => 'v2']))->assertSessionHasNoErrors();

    expect(EventRegistration::query()->sole()->consent_version)->toBe('v2');
})->group('TG-SEC-14');

test('IP başına dakikada 5 gönderim; altıncısı 429', function (): void {
    foreach (range(1, 5) as $phone) {
        $this->post($this->formUrl, EventFixtures::form($phone))->assertRedirect();
    }

    $this->post($this->formUrl, EventFixtures::form(6))->assertStatus(429);

    expect(EventRegistration::query()->count())->toBe(5);

    Carbon::setTestNow(Carbon::now()->addMinutes(2));
    $this->post($this->formUrl, EventFixtures::form(6))->assertRedirect();
})->group('TG-SEC-10');

test('CSRF belirteci olmadan gönderim reddedilir', function (): void {
    $this->app->bind(PreventRequestForgery::class, fn ($app): PreventRequestForgery => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    $this->post($this->formUrl, EventFixtures::form())->assertStatus(419);

    expect(EventRegistration::query()->count())->toBe(0);
})->group('TG-SEC-07');

test('günlüğe tam telefon ve e-posta yazılmaz', function (): void {
    $path = storage_path('logs/katilim-'.bin2hex(random_bytes(4)).'.log');
    config(['logging.channels.katilim_testi' => ['driver' => 'single', 'path' => $path, 'tap' => [MaskPhoneNumbers::class]], 'logging.default' => 'katilim_testi']);

    try {
        $this->post($this->formUrl, EventFixtures::form(7))->assertRedirect();
        $log = (string) file_get_contents($path);

        expect($log)->toContain('Katılım talebi alındı.')
            ->toContain('+90********07')
            ->not->toContain('5550000007')
            ->not->toContain('ayse@ornek.test')
            ->not->toContain('Ayşe');
    } finally {
        @unlink($path);
    }
})->group('TG-SEC-13');

test('Cloudflare sürücüsü: siteverify izin listesinden geçer; başarısız, hatalı ve ulaşılamayan yanıt reddedilir', function (): void {
    config(['services.turnstile.driver' => 'cloudflare', 'services.turnstile.secret_key' => 'gizli-test', 'services.turnstile.site_key' => '1x00000000000000000000AA']);
    $turnstile = app(Turnstile::class);

    Http::fake([Turnstile::VERIFY_URL => Http::sequence()
        ->push(['success' => true])
        ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
        ->push('hata', 500)
        ->pushFailedConnection()]);

    expect($turnstile->usesFake())->toBeFalse()
        ->and($turnstile->verify('belirtec', '203.0.113.5'))->toBeTrue()
        ->and($turnstile->verify('belirtec'))->toBeFalse()
        ->and($turnstile->verify('belirtec'))->toBeFalse()
        ->and($turnstile->verify('belirtec'))->toBeFalse()
        ->and($turnstile->verify(''))->toBeFalse()
        ->and($turnstile->verify(str_repeat('a', Turnstile::MAX_TOKEN_LENGTH + 1)))->toBeFalse();

    Http::assertSent(static fn (Request $request): bool => $request->url() === Turnstile::VERIFY_URL
        && $request->data() === ['secret' => 'gizli-test', 'response' => 'belirtec', 'remoteip' => '203.0.113.5']);
    expect(config('services.outbound_allowlist'))->toContain('challenges.cloudflare.com');

    config(['services.turnstile.secret_key' => null]);
    expect(app(Turnstile::class)->verify('belirtec'))->toBeFalse();
})->group('TG-APP-15', 'TG-SEC-16');

test('Cloudflare sürücüsünde CSP yalnızca form sayfasında challenges.cloudflare.com\'a izin verir', function (): void {
    config(['services.turnstile.driver' => 'cloudflare', 'services.turnstile.site_key' => '1x00000000000000000000AA']);

    $form = $this->get($this->formUrl)->assertOk();
    $policy = (string) $form->headers->get('Content-Security-Policy');

    expect($policy)->toContain("script-src 'self' 'nonce-")->toContain('https://challenges.cloudflare.com')
        ->and($policy)->toMatch('/frame-src [^;]*https:\/\/challenges\.cloudflare\.com/')
        ->and($policy)->toMatch("/frame-ancestors 'none'/")
        ->and((string) $form->getContent())->toContain('<div class="cf-turnstile" data-sitekey="1x00000000000000000000AA"')
        ->toMatch('/<script src="https:\/\/challenges\.cloudflare\.com\/turnstile\/v0\/api\.js" nonce="[^"]+" async defer><\/script>/')
        ->and((string) $this->get($this->event->path())->headers->get('Content-Security-Policy'))->not->toContain('cloudflare')
        ->and((string) $this->get('/etkinlikler')->headers->get('Content-Security-Policy'))->not->toContain('cloudflare');
})->group('TG-SEC-09', 'TG-APP-15');

test('üretimde sahte bot doğrulaması yok sayılır', function (): void {
    config(['services.turnstile.driver' => 'fake', 'services.turnstile.secret_key' => null]);
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        expect(app(Turnstile::class)->usesFake())->toBeFalse()
            ->and(app(Turnstile::class)->verify(Turnstile::FAKE_PASSING_TOKEN))->toBeFalse();
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }
})->group('TG-APP-15', 'TG-TST-06');
