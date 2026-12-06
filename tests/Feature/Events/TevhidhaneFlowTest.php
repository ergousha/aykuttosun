<?php

declare(strict_types=1);

use App\Domain\Events\ApprovalMode;
use App\Domain\Events\EventMedium;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Settings\Settings;
use App\Domain\Site\MenuLocation;
use App\Http\Middleware\AuthenticateMember;
use App\Http\Middleware\EnsureMemberEmailIsVerified;
use App\Http\Middleware\MemberNoCacheHeaders;
use App\Http\Middleware\StrictThrottle;
use App\Mail\EventRegistrationApprovedMail;
use App\Models\BlockedEmail;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\Menu;
use App\Support\Search\SiteSearch;
use App\Support\Site\ServiceWorker;
use Database\Factories\EventFactory;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Events\EventFixtures;

/*
| İki sekmeli /etkinlikler (Açık Etkinlikler / Tevhidhâne), giriş kapısı, üye başvuruları,
| /hesabim "Başvurularım", mobil çekmece menüsü ve sitemap/SiteSearch izolasyonu (#65).
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    EventFixtures::consent();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('/etkinlikler yalnızca açık etkinlikleri listeler, iki sekmeyi gösterir ve site grubunda tam sayfa önbelleklidir', function (): void {
    config(['page-cache.enabled' => true]);

    $open = Event::factory()->published()->youtube()->create(['title' => 'Açık YouTube Sohbeti']);
    $tevhidhane = Event::factory()->published()->create(['title' => 'Gizli Tevhidhâne Dersi']);

    $response = $this->get('/etkinlikler')->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    $html = (string) preg_replace('/\s+/', ' ', (string) $response->getContent());

    expect($html)
        ->toContain('data-test="etkinlik-sekmeler"')
        ->toContain('data-test="etkinlik-sekme-acik"')
        ->toContain('data-test="etkinlik-sekme-tevhidhane"')
        ->toContain('Açık Etkinlikler')
        ->toContain('Tevhidhâne')
        ->toContain('Açık YouTube Sohbeti')
        ->not->toContain('Gizli Tevhidhâne Dersi')
        ->not->toContain(EventFactory::ZOOM_URL);

    $this->get('/etkinlikler')->assertOk()->assertHeader('X-Page-Cache', 'HIT');
    $this->get('/etkinlik/'.$open->slug)->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/etkinlik/'.$tevhidhane->slug)->assertNotFound();

    // Sitemap yalnızca açık etkinliği içerir; Tevhidhâne etkinliği sitemap ve SiteSearch'te yer almaz.
    $sitemap = (string) $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($sitemap)
        ->toContain('/etkinlik/'.$open->slug)
        ->not->toContain($tevhidhane->slug)
        ->not->toContain('/etkinlikler/tevhidhane');

    expect(app(SiteSearch::class)->search('Gizli Tevhidhâne'))->toBe([]);
    expect(ServiceWorker::BYPASS_PREFIXES)->toContain('/etkinlikler/tevhidhane');
})->group('TG-APP-14', 'TG-APP-24');

test('Tevhidhâne sekmesi giriş yapmamış ziyaretçiye etkinlik listesini gizler ve giriş/kayıt kapısı sunar', function (): void {
    Event::factory()->published()->create(['title' => 'Özel Cuma Dersi']);

    $response = $this->get('/etkinlikler/tevhidhane')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $html = (string) preg_replace('/\s+/', ' ', (string) $response->getContent());

    expect($html)
        ->toContain('data-test="etkinlik-sekmeler"')
        ->toContain('data-test="tevhidhane-misafir-kapi"')
        ->toContain('Giriş Yap')
        ->toContain('Kayıt Ol')
        ->not->toContain('Özel Cuma Dersi')
        ->not->toContain('data-test="tevhidhane-listesi"');
})->group('TG-APP-14', 'TG-SEC-09');

test('Tevhidhâne sekmesi e-postası doğrulanmamış üyeye etkinlik listesini gizler ve doğrulama hatırlatması sunar', function (): void {
    Event::factory()->published()->create(['title' => 'Özel Cuma Dersi']);
    $unverified = Member::factory()->unverified()->create(['email' => 'dogrulanmamis@ornek.test']);

    $response = $this->actingAs($unverified, 'member')
        ->get('/etkinlikler/tevhidhane')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $html = (string) $response->getContent();

    expect($html)
        ->toContain('data-test="tevhidhane-dogrulanmamis-kapi"')
        ->toContain('Doğrulama E-postasını Yeniden')
        ->toContain('dogrulanmamis@ornek.test')
        ->not->toContain('Özel Cuma Dersi');
})->group('TG-APP-14');

test('Tevhidhâne detay sayfası giriş yapmamış ve doğrulanmamış kullanıcıları engeller', function (): void {
    $event = Event::factory()->published()->create(['title' => 'Tevhidhâne Ders Detayı']);
    $unverified = Member::factory()->unverified()->create();

    $this->get('/etkinlikler/tevhidhane/'.$event->slug)->assertRedirect(route('site.uyelik.giris'));

    $this->actingAs($unverified, 'member')
        ->get('/etkinlikler/tevhidhane/'.$event->slug)
        ->assertRedirect(route('site.uyelik.dogrula'));

    $routes = app('router')->getRoutes();
    expect($routes->getByName('site.etkinlikler.tevhidhane')?->gatherMiddleware())
        ->toContain('web', MemberNoCacheHeaders::class)
        ->not->toContain('site')
        ->and($routes->getByName('site.etkinlikler.tevhidhane.show')?->gatherMiddleware())
        ->toContain('web', MemberNoCacheHeaders::class, AuthenticateMember::class, EnsureMemberEmailIsVerified::class)
        ->and($routes->getByName('site.etkinlikler.tevhidhane.basvur')?->gatherMiddleware())
        ->toContain('web', MemberNoCacheHeaders::class, AuthenticateMember::class, EnsureMemberEmailIsVerified::class, StrictThrottle::class.':katilim');
})->group('TG-APP-15', 'TG-SEC-07');

test('doğrulanmış üye Tevhidhâne listesinde tüm canlı durumları görür, tek tıkla ve formla başvurur, /hesabim listeler', function (): void {
    Mail::fake();

    $member = Member::factory()->create([
        'full_name' => 'Zeynep Şahin',
        'email' => 'zeynep@ornek.test',
        'city' => 'Konya',
        'phone_e164' => null, // telefon isteğe bağlı
    ]);

    $openForOneClick = Event::factory()->published()->create(['title' => 'Tek Tık Dersi', 'note_required' => false, 'offers_continuation' => false]);
    $withExtraFields = Event::factory()->published()->create([
        'title' => 'Notlu Ders',
        'note_required' => true,
        'offers_continuation' => true,
        'approval_mode' => ApprovalMode::Automatic,
    ]);
    $approvedEvent = Event::factory()->published()->create(['title' => 'Onaylı Ders']);
    $rejectedEvent = Event::factory()->published()->create(['title' => 'Reddedilen Ders']);
    $cancelledEvent = Event::factory()->published()->create(['title' => 'İptal Başvurulu Ders']);

    EventRegistration::factory()->for($approvedEvent)->forMember($member)->approved()->create();
    EventRegistration::factory()->for($rejectedEvent)->forMember($member)->status(RegistrationStatus::Rejected)->create();
    EventRegistration::factory()->for($cancelledEvent)->forMember($member)->status(RegistrationStatus::Cancelled)->create();

    $listHtml = (string) $this->actingAs($member, 'member')
        ->get('/etkinlikler/tevhidhane')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->getContent();

    expect($listHtml)
        ->toContain('Tek Tık Dersi')
        ->toContain('Notlu Ders')
        ->toContain('Onaylandı')
        ->toContain('Reddedildi')
        ->toContain('İptal')
        ->toContain('data-test="etkinlik-bilgi-karti"')
        ->not->toContain(EventFactory::ZOOM_URL)
        ->not->toContain(EventFactory::ZOOM_PASSCODE)
        ->not->toContain(EventFactory::ZOOM_MEETING_ID);

    // Tek tıkla başvuru (ek alan yok, telefonsuz üye).
    $this->actingAs($member, 'member')
        ->post('/etkinlikler/tevhidhane/'.$openForOneClick->slug.'/basvur', ['kaynak' => 'liste'])
        ->assertRedirect(route('site.etkinlikler.tevhidhane'))
        ->assertSessionHas('tevhidhane.basari');

    $oneClickReg = EventRegistration::query()->forMember($openForOneClick->id, $member->id)->sole();
    expect($oneClickReg->status)->toBe(RegistrationStatus::Pending)
        ->and($oneClickReg->email)->toBe('zeynep@ornek.test')
        ->and($oneClickReg->phone_e164)->toBeNull()
        ->and($oneClickReg->city)->toBe('Konya');

    // Mükerrer başvuru reddedilir (yeni satır açılmaz).
    $this->actingAs($member, 'member')
        ->post('/etkinlikler/tevhidhane/'.$openForOneClick->slug.'/basvur', ['kaynak' => 'liste'])
        ->assertRedirect(route('site.etkinlikler.tevhidhane'))
        ->assertSessionHas('tevhidhane.bilgi', EventRegistration::DUPLICATE_MESSAGE);

    expect(EventRegistration::query()->forMember($openForOneClick->id, $member->id)->count())->toBe(1);

    // Ek alanlı detay sayfası: not zorunlu doğrulaması ve otomatik onay + onay e-postası.
    $detailHtml = (string) $this->actingAs($member, 'member')
        ->get('/etkinlikler/tevhidhane/'.$withExtraFields->slug)
        ->assertOk()
        ->getContent();

    expect($detailHtml)
        ->toContain('Zeynep Şahin')
        ->toContain('zeynep@ornek.test')
        ->toContain('Konya')
        ->not->toContain(EventFactory::ZOOM_URL);

    $this->actingAs($member, 'member')
        ->from('/etkinlikler/tevhidhane/'.$withExtraFields->slug)
        ->post('/etkinlikler/tevhidhane/'.$withExtraFields->slug.'/basvur', ['kaynak' => 'detay', 'not' => ''])
        ->assertSessionHasErrors('not');

    $this->actingAs($member, 'member')
        ->post('/etkinlikler/tevhidhane/'.$withExtraFields->slug.'/basvur', [
            'kaynak' => 'detay',
            'sehir' => 'İstanbul',
            'not' => 'Her hafta katılmak istiyorum.',
            'devam' => '1',
        ])
        ->assertRedirect('/etkinlikler/tevhidhane/'.$withExtraFields->slug);

    $autoReg = EventRegistration::query()->forMember($withExtraFields->id, $member->id)->sole();
    expect($autoReg->status)->toBe(RegistrationStatus::Approved)
        ->and($autoReg->city)->toBe('İstanbul')
        ->and($autoReg->note)->toBe('Her hafta katılmak istiyorum.')
        ->and($autoReg->wants_continuation)->toBeTrue();

    Mail::assertSent(EventRegistrationApprovedMail::class, static fn (EventRegistrationApprovedMail $mail): bool => $mail->hasTo('zeynep@ornek.test'));

    // /hesabim "Başvurularım" listesi tüm başvuruları gösterir.
    $accountHtml = (string) $this->actingAs($member, 'member')
        ->get('/hesabim')
        ->assertOk()
        ->getContent();

    expect($accountHtml)
        ->toContain('data-test="uyelik-basvuru-listesi"')
        ->toContain('Tek Tık Dersi')
        ->toContain('Başvurunuz inceleniyor')
        ->toContain('Notlu Ders')
        ->toContain('Onaylandı');
})->group('TG-APP-14', 'TG-APP-15', 'TG-DB-07');

test('engellenen e-posta veya pasif üye Tevhidhâne başvurusu yapamaz ve oturumu kapatılır', function (): void {
    $member = Member::factory()->create(['email' => 'engelli@ornek.test']);
    $event = Event::factory()->published()->create();

    BlockedEmail::query()->create(['email' => 'engelli@ornek.test', 'reason' => 'Test engeli']);

    $this->actingAs($member, 'member')
        ->post('/etkinlikler/tevhidhane/'.$event->slug.'/basvur')
        ->assertRedirect(route('site.uyelik.giris'));

    expect(EventRegistration::query()->count())->toBe(0);
})->group('TG-APP-15', 'TG-SEC-03');

test('mobil çekmece menüsü Etkinlikler altında Açık Etkinlikler ve Tevhidhâne alt bağlantılarını taşır', function (): void {
    app(SiteShellSeeder::class)->run(app(Settings::class));

    $drawer = Menu::query()->where('location', MenuLocation::Drawer->value)->with('items.children')->sole();
    $group = $drawer->items->firstWhere('label', 'Etkinlikler');

    expect($group)->not->toBeNull()
        ->and($group->children->pluck('label')->all())->toBe(['Açık Etkinlikler', 'Tevhidhâne'])
        ->and($group->children->pluck('route_name')->all())->toBe(['site.etkinlikler', 'site.etkinlikler.tevhidhane']);
})->group('TG-APP-20');

test('Tevhidhâne detayında açık etkinlik (registration_required = false) 404 döner', function (): void {
    $open = Event::factory()->published()->youtube()->create(['medium' => EventMedium::YouTube]);
    $member = Member::factory()->create();

    $this->actingAs($member, 'member')
        ->get('/etkinlikler/tevhidhane/'.$open->slug)
        ->assertNotFound();
})->group('TG-APP-14');
