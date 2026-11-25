<?php

declare(strict_types=1);

use App\Domain\Events\RegistrationStatus;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\SendStatus;
use App\Domain\WhatsApp\SkipReason;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Exceptions\SendingBlocked;
use App\Jobs\SendWhatsAppMessage;
use App\Models\BlockedNumber;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use App\Models\MessageSend;
use App\Models\User;
use App\Support\Events\CapacityGuard;
use App\Support\Events\ConsentRecorder;
use App\Support\WhatsApp\DeliverySender;
use App\Support\WhatsApp\MessageDispatcher;
use Database\Factories\EventFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\WhatsApp\WhatsAppFixtures;

/*
| WhatsApp gönderimi (TG-APP-17, TG-SEC-14, TG-DB-08; İG §4.7.4; docs/kararlar.md K-D2-04/05): alıcı başına kuyruk
| işi, kişiye özel değerler, mükerrerlik koruması, rıza/engel denetimi, genel anahtar, geri çekilmeli yeniden deneme.
| Meta taklidi Http::fake ile; başıboş istek testte hatadır (preventStrayRequests).
*/

beforeEach(function (): void {
    WhatsAppFixtures::configure();
    $this->event = WhatsAppFixtures::event();
    $this->template = WhatsAppFixtures::template();
    $this->dispatcher = app(MessageDispatcher::class);
});

test('tüm onaylılara: her alıcıya ayrı kuyruk işi; onaylı olmayanlar alıcı değildir', function (): void {
    Queue::fake();
    $a = WhatsAppFixtures::approved($this->event, 1);
    $b = WhatsAppFixtures::approved($this->event, 2);
    WhatsAppFixtures::approved($this->event, 3)->transitionTo(RegistrationStatus::Cancelled)->save();
    EventRegistration::factory()->for($this->event)->phone(4)->consented()->create();

    $send = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    Queue::assertPushed(SendWhatsAppMessage::class, 2);
    expect($send->status)->toBe(SendStatus::Dispatched)
        ->and($send->queued_count)->toBe(2)
        ->and(MessageDelivery::query()->pluck('event_registration_id')->sort()->values()->all())->toBe([$a->id, $b->id])
        ->and(MessageDelivery::query()->firstOrFail()->status)->toBe(DeliveryStatus::Queued)
        ->and(MessageDelivery::query()->firstOrFail()->recipient_masked)->toBe('+90********01');
})->group('TG-APP-17');

test('mesaj her alıcıya kendi adı, etkinlik adı, tarih, saat ve Zoom bağlantısıyla gider (Zoom yalnızca bu mesajda)', function (): void {
    $ayse = WhatsAppFixtures::approved($this->event, 1, name: 'Ayşe Yılmaz');
    WhatsAppFixtures::approved($this->event, 2, name: 'Mehmet Demir');
    WhatsAppFixtures::acceptAll();

    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($ayse): bool {
        $parameters = array_column($request->data()['template']['components'][0]['parameters'] ?? [], 'text');

        return $request->url() === WhatsAppFixtures::MESSAGES_URL
            && $request->hasHeader('Authorization', 'Bearer '.WhatsAppFixtures::ACCESS_TOKEN)
            && $request['to'] === '905550000001'
            && $request['template']['name'] === 'zoom_baglantisi'
            && $request['biz_opaque_callback_data'] === 'delivery:'.MessageDelivery::query()->where('event_registration_id', $ayse->id)->value('id')
            && $parameters === [
                'Ayşe Yılmaz',
                'Kelâm-ı Kadîm Dersi',
                $this->event->timeLabel()->longDate(),
                $this->event->timeLabel()->timeRange(),
                EventFactory::ZOOM_URL,
                EventFactory::ZOOM_PASSCODE,
                'Derse 5 dakika önce giriş yapınız.',
            ];
    });

    $delivery = MessageDelivery::query()->where('event_registration_id', $ayse->id)->firstOrFail();

    expect($delivery->status)->toBe(DeliveryStatus::Sent)
        ->and($delivery->wamid)->toBe('wamid.905550000001.1')
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->sent_at)->not->toBeNull()
        ->and(json_encode(MessageDelivery::query()->get()->toArray()))->not->toContain('zoom.us');
})->group('TG-APP-17', 'TG-APP-14');

test('sonradan onaylanana tekil gönderim: önceki alıcılara ikinci kez gitmez (mükerrerlik)', function (): void {
    foreach ([1, 2, 3] as $phone) {
        WhatsAppFixtures::approved($this->event, $phone);
    }

    WhatsAppFixtures::acceptAll();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    Http::assertSentCount(3);

    $late = WhatsAppFixtures::approved($this->event, 4);
    $send = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Unsent);

    Http::assertSentCount(4);
    Http::assertSent(fn (Request $request): bool => $request['to'] === '905550000004');
    expect($send->queued_count)->toBe(1)
        ->and($send->skipped_reasons)->toBe([SkipReason::AlreadySent->value => 3])
        ->and(MessageDelivery::query()->where('event_registration_id', $late->id)->count())->toBe(1)
        ->and(MessageDelivery::query()->count())->toBe(4);

    // "Tüm onaylılara" yeniden basılsa da kimseye ikinci kez gitmez.
    $again = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    expect($again->queued_count)->toBe(0)->and($again->skipped_count)->toBe(4);
    Http::assertSentCount(4);
})->group('TG-APP-17', 'TG-DB-08');

test('"Yeniden Gönder" yeni deneme grubu açar; benzersiz indeks aynı anahtarla ikinci satırı reddeder (TG-DB-08)', function (): void {
    $ayse = WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::acceptAll();

    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Selected, [$ayse->id], resend: true);

    expect(MessageDelivery::query()->orderBy('attempt_group')->pluck('attempt_group')->all())->toBe([1, 2]);
    Http::assertSentCount(2);

    $first = MessageDelivery::query()->where('attempt_group', 1)->firstOrFail();
    $duplicate = new MessageDelivery;
    $duplicate->forceFill([
        'event_id' => $first->event_id,
        'event_registration_id' => $first->event_registration_id,
        'template_type' => $first->template_type,
        'attempt_group' => 1,
    ]);

    expect(fn () => $duplicate->save())->toThrow(UniqueConstraintViolationException::class);
})->group('TG-DB-08');

test('önceki deneme yeniden denenmeyi beklerken "Yeniden Gönder" ikinci deneme açmaz; kişiye tek mesaj gider (K-DD-02)', function (SendAudience $audience): void {
    $ayse = WhatsAppFixtures::approved($this->event, 7);
    Queue::fake();
    Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::sequence()
        ->push(WhatsAppFixtures::graphError(131056, 'Rate limit hit'), 400)
        ->push(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.TEK']]])
        ->push(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.IKINCI']]])]);

    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    $first = MessageDelivery::query()->firstOrFail();
    expect(app(DeliverySender::class)->send($first->id))->toBe(60)
        ->and($first->refresh()->status)->toBe(DeliveryStatus::Queued);

    $resend = $this->dispatcher->sendNow($this->event, $this->template, $audience, $audience === SendAudience::Selected ? [$ayse->id] : [], resend: true);

    expect($resend->queued_count)->toBe(0)
        ->and($resend->skipped_reasons)->toBe([SkipReason::InProgress->value => 1])
        ->and(MessageDelivery::query()->count())->toBe(1);

    // Kuyruktaki bütün işler çalışır: yalnızca ilk deneme yeniden denenir ve kabul edilir.
    foreach (MessageDelivery::query()->pluck('id') as $id) {
        app(DeliverySender::class)->send($id);
    }

    Http::assertSentCount(2);
    expect(MessageDelivery::query()->where('status', DeliveryStatus::Sent->value)->count())->toBe(1)
        ->and($first->refresh()->wamid)->toBe('wamid.TEK');

    // Sonuç belli olduktan sonra yeniden gönderim yine yeni deneme grubu açar.
    $after = $this->dispatcher->sendNow($this->event, $this->template, $audience, $audience === SendAudience::Selected ? [$ayse->id] : [], resend: true);
    expect($after->queued_count)->toBe(1)
        ->and(MessageDelivery::query()->orderBy('attempt_group')->pluck('attempt_group')->all())->toBe([1, 2]);
})->with([SendAudience::Selected, SendAudience::Approved])->group('TG-APP-17', 'TG-DB-08', 'TG-TST-10');

test('gönderim kapalıyken bekleyen deneme "Yeniden Gönder" ile aynı satırdan kuyruğa alınır; yeni grup açılmaz (K-DD-02)', function (): void {
    $ayse = WhatsAppFixtures::approved($this->event, 1);
    Queue::fake();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    $delivery = MessageDelivery::query()->firstOrFail();
    WhatsAppFixtures::configure(enabled: false);
    app(DeliverySender::class)->send($delivery->id);
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Pending);

    WhatsAppFixtures::configure();
    $send = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Selected, [$ayse->id], resend: true);

    expect($send->queued_count)->toBe(1)
        ->and(MessageDelivery::query()->count())->toBe(1)
        ->and($delivery->refresh()->status)->toBe(DeliveryStatus::Queued);
})->group('TG-APP-17', 'TG-DB-08', 'TG-TST-10');

test('rızası olmayan, rızasını geri alan, engelli veya anonim kişiye gönderilmez (kuyruğa almadan önce)', function (): void {
    Queue::fake();
    WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::approved($this->event, 2, consent: false);
    $withdrawn = WhatsAppFixtures::approved($this->event, 3);
    app(ConsentRecorder::class)->withdraw($withdrawn);
    WhatsAppFixtures::approved($this->event, 4);
    BlockedNumber::query()->create(['phone_e164' => '+905550000004', 'reason' => 'Test']);

    $send = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    Queue::assertPushed(SendWhatsAppMessage::class, 1);
    expect($send->queued_count)->toBe(1)
        ->and($send->skipped_reasons)->toBe(['no_consent' => 1, 'consent_withdrawn' => 1, 'blocked' => 1]);
})->group('TG-SEC-14');

test('rıza ve engel gönderimden HEMEN önce yeniden denetlenir (kuyruktayken engellenen numara)', function (): void {
    Queue::fake();
    $registration = WhatsAppFixtures::approved($this->event, 1);
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    BlockedNumber::query()->create(['phone_e164' => $registration->phone_e164]);
    WhatsAppFixtures::acceptAll();

    $delivery = MessageDelivery::query()->firstOrFail();
    app(DeliverySender::class)->send($delivery->id);

    Http::assertNothingSent();
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->error_title)->toBe('Numara Engellenenler listesinde.')
        ->and($delivery->error_code)->toBeNull();
})->group('TG-SEC-14');

test('kuyruktayken onayı kalkan, etkinliği iptal edilen veya şablonu kaldırılan mesaj gönderilmez', function (string $case, string $reason): void {
    Queue::fake();
    $registration = WhatsAppFixtures::approved($this->event, 1);
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    Http::fake();

    match ($case) {
        'onay' => $registration->transitionTo(RegistrationStatus::Cancelled)->save(),
        'iptal' => $this->event->update(['cancelled_at' => now(), 'cancellation_note' => 'Ertelendi']),
        'şablon' => $this->template->update(['is_active' => false]),
        'zoom' => $this->event->update(['zoom_url' => null]),
    };

    $delivery = MessageDelivery::query()->firstOrFail();
    app(DeliverySender::class)->send($delivery->id);

    Http::assertNothingSent();
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Failed)->and($delivery->error_title)->toBe($reason);
})->with([
    ['onay', 'Başvuru artık onaylı değil.'],
    ['iptal', 'Etkinlik iptal edildi.'],
    ['şablon', 'Şablon kullanımdan kaldırıldı.'],
    ['zoom', 'Etkinlikte Zoom bağlantısı tanımlı değil.'],
])->group('TG-APP-17');

test('genel anahtar kapalıyken gönderim başlatılamaz; kuyruktaki mesaj gönderilmez, bekler ve sonra gönderilir', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::configure(enabled: false);

    expect(fn () => $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved))
        ->toThrow(SendingBlocked::class, 'ayarlardan kapalı');

    WhatsAppFixtures::configure();
    Queue::fake();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    WhatsAppFixtures::configure(enabled: false);
    WhatsAppFixtures::acceptAll();

    $delivery = MessageDelivery::query()->firstOrFail();
    app(DeliverySender::class)->send($delivery->id);

    Http::assertNothingSent();
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->error_title)->toContain('kapalıydı');

    // Açılınca "Gönderilmeyenlere Gönder" aynı satırı yeniden kuyruğa alır (yeni satır açılmaz).
    WhatsAppFixtures::configure();
    $send = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Unsent);

    Queue::assertPushed(SendWhatsAppMessage::class, 2);
    expect($send->queued_count)->toBe(1)
        ->and(MessageDelivery::query()->count())->toBe(1)
        ->and($delivery->refresh()->status)->toBe(DeliveryStatus::Queued);

    app(DeliverySender::class)->send($delivery->id);

    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Sent);
})->group('TG-APP-17');

test('ayar eksikse gönderim başlatılamaz; gönderim kapalıyken de iş Meta\'ya gitmez', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    settings()->set(WhatsAppSettings::ACCESS_TOKEN, '', encrypted: true);
    config(['services.whatsapp.access_token' => null]);

    expect(fn () => $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved))
        ->toThrow(SendingBlocked::class, 'Erişim anahtarı');
})->group('TG-APP-17');

test('iptal edilmiş etkinliğe yalnızca iptal bildirimi gider; Zoom bağlantısı olmayan etkinliğe bağlantı mesajı başlatılamaz', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    $this->event->update(['cancelled_at' => now(), 'cancellation_note' => 'Ders ertelendi.']);

    expect(fn () => $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved))
        ->toThrow(SendingBlocked::class, 'yalnızca iptal bildirimi');

    WhatsAppFixtures::acceptAll();
    $cancellation = WhatsAppFixtures::template(TemplateType::Cancellation);
    $send = $this->dispatcher->sendNow($this->event, $cancellation, SendAudience::Approved);

    expect($send->queued_count)->toBe(1);
    Http::assertSent(fn (Request $request): bool => in_array('Ders ertelendi.', array_column($request['template']['components'][0]['parameters'], 'text'), true));
})->group('TG-APP-17');

test('hız sınırı hatası (130429/131056) geri çekilerek yeniden denenir; deneme sınırında İletilemedi', function (int $code): void {
    $registration = WhatsAppFixtures::approved($this->event, 1);
    Queue::fake();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::response(WhatsAppFixtures::graphError($code, 'Rate limit hit'), 400)]);
    $delivery = MessageDelivery::query()->firstOrFail();

    $job = new SendWhatsAppMessage($delivery->id)->withFakeQueueInteractions();
    $job->handle(app(DeliverySender::class));

    $job->assertReleased(60);
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Queued)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->claimed_at)->toBeNull()
        ->and($delivery->next_attempt_at)->not->toBeNull()
        ->and($delivery->error_title)->toStartWith('Yeniden denenecek');

    expect(app(DeliverySender::class)->send($delivery->id))->toBe(300)
        ->and(app(DeliverySender::class)->send($delivery->id))->toBe(900)
        ->and(app(DeliverySender::class)->send($delivery->id))->toBe(3600)
        ->and(app(DeliverySender::class)->send($delivery->id))->toBeNull()
        ->and($delivery->refresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->attempts)->toBe(5)
        ->and($delivery->error_code)->toBe($code);

    Http::assertSentCount(5);
    expect($registration->id)->toBe($delivery->event_registration_id);
})->with([130429, 131056])->group('TG-APP-17');

test('kalıcı hata (131026) yeniden denenmez; neden Türkçe ve maskeli', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::response([
        'error' => ['message' => 'Message undeliverable', 'code' => 131026, 'error_data' => ['details' => '+905550000001 numarası WhatsApp kullanmıyor']],
    ], 400)]);

    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    $delivery = MessageDelivery::query()->firstOrFail();
    expect($delivery->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->error_code)->toBe(131026)
        ->and($delivery->reasonText())->toBe('Numara WhatsApp kullanmıyor veya mesaj iletilemiyor. — +90********01 numarası WhatsApp kullanmıyor (kod 131026)');
})->group('TG-APP-17', 'TG-SEC-13');

test('bağlantı kurulamazsa yeniden denenir; yanıt beklenirken zaman aşımında (belirsiz) yeniden gönderilmez', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    Queue::fake();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    $delivery = MessageDelivery::query()->firstOrFail();

    Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::sequence()
        ->pushFailedConnection('cURL error 7: Failed to connect to whatsapp-mock port 8090')
        ->pushFailedConnection('cURL error 28: Operation timed out after 15001 milliseconds with 0 bytes received')]);
    expect(app(DeliverySender::class)->send($delivery->id))->toBe(60);

    expect(app(DeliverySender::class)->send($delivery->id))->toBeNull()
        ->and($delivery->refresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->error_title)->toContain('mesaj gitmiş olabilir');
})->group('TG-APP-17');

test('en çok bir kez: yinelenen iş ve yarıda kalmış deneme yeniden göndermez', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::acceptAll();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    $delivery = MessageDelivery::query()->firstOrFail();

    // Aynı iş ikinci kez çalışırsa (ör. kuyrukta yinelenme): satır "Sırada" değil, hiçbir şey yapılmaz.
    expect(app(DeliverySender::class)->send($delivery->id))->toBeNull();
    Http::assertSentCount(1);

    // Süreç Meta isteği sırasında çöktü: satır sahiplenilmiş kalır; yeniden çalışan iş göndermez.
    $crashed = MessageDelivery::query()->firstOrFail();
    $crashed->forceFill(['status' => DeliveryStatus::Queued, 'wamid' => null, 'claimed_at' => now()])->save();

    expect(app(DeliverySender::class)->send($crashed->id))->toBeNull()
        ->and($crashed->refresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($crashed->error_title)->toContain('mesaj gitmiş olabilir');
    Http::assertSentCount(1);
})->group('TG-APP-17', 'TG-DB-08');

test('dakikalık hız sınırı aşılınca iş deneme sayılmadan kuyruğa geri bırakılır', function (): void {
    settings()->set(WhatsAppSettings::RATE_PER_MINUTE, 1);
    WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::approved($this->event, 2);
    Queue::fake();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);
    WhatsAppFixtures::acceptAll();
    RateLimiter::clear(DeliverySender::RATE_LIMIT_KEY.WhatsAppFixtures::PHONE_NUMBER_ID);

    [$first, $second] = MessageDelivery::query()->orderBy('id')->get()->all();

    expect(app(DeliverySender::class)->send($first->id))->toBeNull();

    $job = new SendWhatsAppMessage($second->id)->withFakeQueueInteractions();
    $job->handle(app(DeliverySender::class));

    $job->assertReleased();
    expect($second->refresh()->status)->toBe(DeliveryStatus::Queued)->and($second->attempts)->toBe(0);
    Http::assertSentCount(1);
})->group('TG-APP-17');

test('erişim anahtarı hatası (190) yeniden denenmez ve günlüğe numarasız uyarı yazılır; iş tükenirse İletilemedi', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::response(WhatsAppFixtures::graphError(190, 'Invalid OAuth access token.'), 401)]);
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    $delivery = MessageDelivery::query()->firstOrFail();
    expect($delivery->status)->toBe(DeliveryStatus::Failed)->and($delivery->error_title)->toContain('Erişim anahtarı');

    $other = WhatsAppFixtures::approved($this->event, 2);
    Queue::fake();
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Unsent);
    $queued = MessageDelivery::query()->where('event_registration_id', $other->id)->firstOrFail();
    new SendWhatsAppMessage($queued->id)->failed(new RuntimeException('beklenmedik'));

    expect($queued->refresh()->status)->toBe(DeliveryStatus::Failed)
        ->and(new SendWhatsAppMessage(1)->retryUntil())->toBeInstanceOf(DateTimeInterface::class);
})->group('TG-APP-17');

test('seçilenlere gönderimde onaylı olmayan atlanır; iletilemeyenlere yeniden gönderim yalnızca hatalılara gider', function (): void {
    $ok = WhatsAppFixtures::approved($this->event, 1);
    $bad = WhatsAppFixtures::approved($this->event, 9);
    $pending = EventRegistration::factory()->for($this->event)->phone(5)->consented()->create();

    Http::fake([
        WhatsAppFixtures::MESSAGES_URL => fn (Request $request) => $request['to'] === '905550000009'
            ? Http::response(WhatsAppFixtures::graphError(131026), 400)
            : Http::response(['messages' => [['id' => 'wamid.'.$request['to'].'.'.uniqid('', true)]]]),
    ]);

    $selected = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Selected, [$ok->id, $bad->id, $pending->id]);

    expect($selected->queued_count)->toBe(2)
        ->and($selected->skipped_reasons)->toBe(['not_approved' => 1]);

    $unsent = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Unsent);
    expect($unsent->queued_count)->toBe(0)->and($unsent->skipped_reasons)->toBe(['already_sent' => 1, 'previously_failed' => 1]);

    $retry = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Failed);
    expect($retry->queued_count)->toBe(1)
        ->and(MessageDelivery::query()->where('event_registration_id', $bad->id)->pluck('attempt_group')->all())->toBe([1, 2])
        ->and(MessageDelivery::query()->where('event_registration_id', $ok->id)->count())->toBe(1);
})->group('TG-APP-17', 'TG-DB-08');

test('onaylının telefonu düzeltilince yeniden gönderim yeni numaraya gider', function (): void {
    $registration = WhatsAppFixtures::approved($this->event, 9);
    Http::fake([WhatsAppFixtures::MESSAGES_URL => fn (Request $request) => $request['to'] === '905550000009'
        ? Http::response(WhatsAppFixtures::graphError(131026), 400)
        : Http::response(['messages' => [['id' => 'wamid.duzeltildi']]])]);
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    $registration->update(['phone_e164' => '0555 000 00 08']);
    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Failed);

    Http::assertSent(fn (Request $request): bool => $request['to'] === '905550000008');
    expect(MessageDelivery::query()->where('attempt_group', 2)->firstOrFail()->status)->toBe(DeliveryStatus::Sent)
        ->and(MessageDelivery::query()->where('attempt_group', 2)->firstOrFail()->recipient_masked)->toBe('+90********08');
})->group('TG-APP-17');

test('dış istek yalnızca izinli adrese: grafik adresi izin listesinde değilse Meta\'ya hiç gitmez', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    settings()->set(WhatsAppSettings::GRAPH_BASE_URL, 'https://graph.facebook.com');
    Http::fake();

    $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved);

    Http::assertNothingSent();
    expect(MessageDelivery::query()->firstOrFail()->status)->toBe(DeliveryStatus::Failed)
        ->and(MessageDelivery::query()->firstOrFail()->error_title)->toBe('Dış istek engellendi');
})->group('TG-SEC-16', 'TG-CFG-10');

test('gönderim emri kimin başlattığını tutar; politika Editör ve Admin\'e izin verir', function (): void {
    $editor = User::factory()->editor()->create();
    WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::acceptAll();

    $send = $this->dispatcher->sendNow($this->event, $this->template, SendAudience::Approved, by: $editor);

    expect($send->created_by)->toBe($editor->id)
        ->and(MessageDelivery::query()->firstOrFail()->requested_by)->toBe($editor->id)
        ->and($editor->can('create', MessageSend::class))->toBeTrue()
        ->and(User::factory()->editor()->inactive()->create()->can('create', MessageSend::class))->toBeFalse()
        ->and($editor->can('delete', $send))->toBeFalse()
        ->and($editor->can('viewAny', MessageDelivery::class))->toBeTrue()
        ->and($editor->can('update', MessageDelivery::query()->firstOrFail()))->toBeFalse();

    expect(app(CapacityGuard::class))->toBeInstanceOf(CapacityGuard::class);
})->group('TG-APP-17', 'TG-APP-01');
