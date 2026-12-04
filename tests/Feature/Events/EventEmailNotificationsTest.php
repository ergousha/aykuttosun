<?php

declare(strict_types=1);

use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use App\Domain\Events\EventSettings;
use App\Domain\Settings\Settings;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\EmailDeliveriesRelationManager;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Widgets\UpcomingEvents;
use App\Jobs\SendEventEmail;
use App\Mail\EventAnnouncementMail;
use App\Mail\EventCancelledMail;
use App\Mail\EventRegistrationApprovedMail;
use App\Mail\EventReminderMail;
use App\Mail\EventScheduleChangedMail;
use App\Models\EmailDelivery;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\Participant;
use App\Models\User;
use App\Support\Events\EventEmailDispatcher;
use App\Support\Events\EventReminderScheduler;
use App\Support\Events\ParticipantAnonymizer;
use App\Support\Events\RegistrationApprover;
use App\Support\Members\MemberAnonymizer;
use App\Support\Operations\DashboardData;
use Database\Factories\EventFactory;
use Filament\Actions\Testing\TestAction;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Support\Events\EventFixtures;

/*
| Hibrit e-posta bildirim sistemi (#65): onay (.ics + joining_note, ham Zoom yok), zamanlanmış hatırlatma,
| saat değişikliği, iptal, panel EmailDeliveriesRelationManager (yeniden gönderme + duyuru),
| UpcomingEvents e-posta özeti, MemberResource müdavim sayısı ve KVKK anonimleştirme temizliği (TG-SEC-15).
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    EventFixtures::consent();
    $this->editor = User::factory()->editor()->create();
    $this->actingAs($this->editor);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('onay e-postası otomatik kuyruğa alınır, İstanbul saati, katılım notu, .ics eki taşır ve ham Zoom sızdırmaz', function (): void {
    Mail::fake();

    $event = Event::factory()->published()->create([
        'title' => 'Kelâm-ı Kadîm Dersi',
        'joining_note' => 'Derse 10 dakika önce hazır olunuz.',
    ]);
    $member = Member::factory()->create(['full_name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.test']);
    $registration = EventRegistration::factory()->for($event)->forMember($member)->create();

    app(RegistrationApprover::class)->approve($registration, $this->editor);

    $delivery = EmailDelivery::query()->sole();
    expect($delivery->type)->toBe(EmailDeliveryType::Approval)
        ->and($delivery->status)->toBe(EmailDeliveryStatus::Sent)
        ->and($delivery->event_id)->toBe($event->id)
        ->and($delivery->event_registration_id)->toBe($registration->id)
        ->and($delivery->member_id)->toBe($member->id)
        ->and($delivery->sent_at)->not->toBeNull();

    Mail::assertSent(EventRegistrationApprovedMail::class, function (EventRegistrationApprovedMail $mail) use ($event): bool {
        $html = $mail->render();
        $attachments = $mail->attachments();

        expect($html)
            ->toContain('Ayşe Yılmaz')
            ->toContain('Kelâm-ı Kadîm Dersi')
            ->toContain('2 Aralık 2026 Çarşamba')
            ->toContain('22:00–23:30')
            ->toContain('Derse 10 dakika önce hazır olunuz.')
            ->toContain('/etkinlikler/tevhidhane/'.$event->slug)
            ->not->toContain(EventFactory::ZOOM_URL)
            ->not->toContain('zoom.us')
            ->not->toContain(EventFactory::ZOOM_MEETING_ID)
            ->not->toContain(EventFactory::ZOOM_PASSCODE)
            ->and($attachments)->toHaveCount(1)
            ->and($attachments[0]->as)->toBe('etkinlik-'.$event->slug.'.ics');

        return $mail->hasTo('ayse@ornek.test');
    });
})->group('TG-APP-14', 'TG-APP-16');

test('zamanlanmış hatırlatma ayarlanan süre içindeki onaylılara tek kez gider', function (): void {
    Mail::fake();
    app(Settings::class)->set(EventSettings::REMINDER_MINUTES, 60);

    $soon = Event::factory()->published()->startingAt(Carbon::parse('2026-11-25 10:45:00', 'UTC'))->create(['title' => 'Yaklaşan Ders']);
    $far = Event::factory()->published()->startingAt(Carbon::parse('2026-11-25 14:00:00', 'UTC'))->create(['title' => 'Uzak Ders']);
    $cancelled = Event::factory()->published()->cancelled()->startingAt(Carbon::parse('2026-11-25 10:30:00', 'UTC'))->create();

    $member = Member::factory()->create(['email' => 'hatirlatma@ornek.test']);
    EventRegistration::factory()->for($soon)->forMember($member)->approved()->create();
    EventRegistration::factory()->for($soon)->phone(2)->create(); // pending → gitmez
    EventRegistration::factory()->for($far)->forMember($member)->approved()->create();
    EventRegistration::factory()->for($cancelled)->forMember($member)->approved()->create();

    $firstRun = app(EventReminderScheduler::class)->dispatchDue();
    $secondRun = app(EventReminderScheduler::class)->dispatchDue();

    expect($firstRun)->toBe(1)
        ->and($secondRun)->toBe(0);

    Mail::assertSent(EventReminderMail::class, 1);
    Mail::assertSent(EventReminderMail::class, function (EventReminderMail $mail): bool {
        $html = $mail->render();
        expect($html)
            ->toContain('Yaklaşan Ders')
            ->not->toContain(EventFactory::ZOOM_URL)
            ->not->toContain(EventFactory::ZOOM_PASSCODE);

        return $mail->hasTo('hatirlatma@ornek.test');
    });

    // Hatırlatma 0 yapılırsa gönderilmez.
    app(Settings::class)->set(EventSettings::REMINDER_MINUTES, 0);
    expect(app(EventReminderScheduler::class)->dispatchDue())->toBe(0);
})->group('TG-ARC-02');

test('saat değişikliği ve etkinlik iptali onaylı katılımcılara otomatik Türkçe e-posta gönderir', function (): void {
    Mail::fake();

    $event = Event::factory()->published()->create(['title' => 'Mesnevî Dersi']);
    $member = Member::factory()->create(['email' => 'katilimci@ornek.test']);
    EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    // Başlangıç saati değişti → EventScheduleChangedMail
    $event->update([
        'starts_at' => $event->starts_at->addHour(),
        'ends_at' => $event->ends_at?->addHour(),
    ]);

    Mail::assertSent(EventScheduleChangedMail::class, function (EventScheduleChangedMail $mail): bool {
        $html = $mail->render();
        expect($html)
            ->toContain('Mesnevî Dersi')
            ->toContain('23:00–00:30')
            ->not->toContain(EventFactory::ZOOM_URL)
            ->and($mail->attachments())->toHaveCount(1);

        return $mail->hasTo('katilimci@ornek.test');
    });

    // Etkinlik iptal edildi → EventCancelledMail (cancellation_note ile)
    $event->update([
        'cancelled_at' => Carbon::now(),
        'cancellation_note' => 'Teknik bakım nedeniyle ertelendi.',
    ]);

    Mail::assertSent(EventCancelledMail::class, function (EventCancelledMail $mail): bool {
        $html = $mail->render();
        expect($html)
            ->toContain('Mesnevî Dersi')
            ->toContain('Teknik bakım nedeniyle ertelendi.');

        return $mail->hasTo('katilimci@ornek.test');
    });
});

test('Filament EmailDeliveriesRelationManager: yeniden gönderme, gönderilmeyenlere onay e-postası ve onaylılara duyuru', function (): void {
    Mail::fake();

    $event = Event::factory()->published()->create(['title' => 'Duyuru Dersi']);
    $memberA = Member::factory()->create(['full_name' => 'Mehmet Demir', 'email' => 'mehmet@ornek.test']);
    $memberB = Member::factory()->create(['full_name' => 'Fatma Kaya', 'email' => 'fatma@ornek.test']);

    $regA = EventRegistration::factory()->for($event)->forMember($memberA)->approved()->create();
    $regB = EventRegistration::factory()->for($event)->forMember($memberB)->approved()->create();

    $failedDelivery = EmailDelivery::factory()->failed('SMTP hata')->create([
        'event_id' => $event->id,
        'event_registration_id' => $regA->id,
        'member_id' => $memberA->id,
        'type' => EmailDeliveryType::Approval,
    ]);

    // 1. Satır bazlı Yeniden Gönder
    Livewire::test(EmailDeliveriesRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
        ->callAction(TestAction::make('yeniden-gonder')->table($failedDelivery))
        ->assertNotified('E-posta yeniden kuyruğa alındı');

    expect($failedDelivery->refresh()->status)->toBe(EmailDeliveryStatus::Sent)
        ->and($failedDelivery->error_summary)->toBeNull();

    // 2. Gönderilmeyenlere Onay E-postası Gönder (yalnızca regB için gitmeli; regA zaten Sent)
    Livewire::test(EmailDeliveriesRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
        ->callAction(TestAction::make('gonderilmeyenlere-onay-epostasi')->table())
        ->assertNotified('1 katılımcı için onay e-postası kuyruğa alındı');

    Mail::assertSent(EventRegistrationApprovedMail::class, 2);

    // 3. Onaylılara Duyuru Gönder (her ikisine birden)
    Livewire::test(EmailDeliveriesRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
        ->callAction(TestAction::make('onaylilara-duyuru-gonder')->table(), [
            'subject' => 'Ders Öncesi Not',
            'body' => "Lütfen defterlerinizi hazır bulundurun.\n\nTeşekkürler.",
        ])
        ->assertNotified('2 onaylı katılımcıya duyuru kuyruğa alındı');

    Mail::assertSent(EventAnnouncementMail::class, 2);
    Mail::assertSent(EventAnnouncementMail::class, function (EventAnnouncementMail $mail): bool {
        $html = $mail->render();
        expect($html)
            ->toContain('Lütfen defterlerinizi hazır bulundurun.')
            ->not->toContain(EventFactory::ZOOM_URL);

        return true;
    });
});

test('e-posta gönderim hatasında error_summary kişisel veri içermez', function (): void {
    $event = Event::factory()->published()->create();
    $member = Member::factory()->create(['email' => 'gizli.kisi@ornek.test']);
    $reg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    $delivery = EmailDelivery::query()->create([
        'event_id' => $event->id,
        'event_registration_id' => $reg->id,
        'member_id' => $member->id,
        'type' => EmailDeliveryType::Reminder,
        'status' => EmailDeliveryStatus::Queued,
    ]);

    $failingMailer = Mockery::mock(Mailer::class);
    $failingMailer->shouldReceive('to')->andThrow(new RuntimeException('550 Mailbox unavailable for gizli.kisi@ornek.test (+90 555 000 00 01)'));

    expect(static fn () => new SendEventEmail($delivery->id)->handle($failingMailer))
        ->toThrow(RuntimeException::class);

    $delivery->refresh();
    expect($delivery->status)->toBe(EmailDeliveryStatus::Failed)
        ->and($delivery->error_summary)->toContain('[eposta]')
        ->and($delivery->error_summary)->not->toContain('gizli.kisi@ornek.test')
        ->and($delivery->error_summary)->not->toContain('555 000');
})->group('TG-SEC-13');

test('UpcomingEvents dashboard bileşeni ve MemberResource onaylı etkinlik sayısı ile e-posta özetini gösterir', function (): void {
    $event = Event::factory()->published()->create(['title' => 'Özet Etkinliği']);
    $member = Member::factory()->create(['full_name' => 'Müdavim Üye']);
    $reg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    EmailDelivery::factory()->sent()->create(['event_id' => $event->id, 'event_registration_id' => $reg->id, 'member_id' => $member->id]);
    EmailDelivery::factory()->create(['event_id' => $event->id, 'event_registration_id' => $reg->id, 'member_id' => $member->id]);
    EmailDelivery::factory()->failed()->create(['event_id' => $event->id, 'event_registration_id' => $reg->id, 'member_id' => $member->id]);

    app(DashboardData::class)->forget();
    $rows = app(DashboardData::class)->upcomingEvents();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['email_sent'])->toBe(1)
        ->and($rows[0]['email_queued'])->toBe(1)
        ->and($rows[0]['email_failed'])->toBe(1);

    Livewire::test(UpcomingEvents::class)
        ->assertSee('Özet Etkinliği')
        ->assertSee('1 / 1 / 1');

    $this->get(MemberResource::getUrl('index'))->assertOk()->assertSee('Müdavim Üye');
    $this->get(MemberResource::getUrl('view', ['record' => $member]))->assertOk()->assertSee('Onaylandığı etkinlik sayısı');
})->group('TG-APP-05');

test('KVKK anonimleştirme akışı üye ve katılımcı anonimleştirildiğinde email_deliveries hassas bağlarını temizler', function (): void {
    $event = Event::factory()->published()->create();

    // 1. Üye anonimleştirme
    $member = Member::factory()->create(['full_name' => 'Silinecek Üye', 'email' => 'silinecek@ornek.test']);
    $memberReg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();
    $memberDelivery = EmailDelivery::factory()->failed('Hata mesajı')->create([
        'event_id' => $event->id,
        'event_registration_id' => $memberReg->id,
        'member_id' => $member->id,
    ]);

    app(MemberAnonymizer::class)->anonymize($member);

    expect($memberReg->refresh()->isAnonymized())->toBeTrue()
        ->and($memberReg->full_name)->toBeNull()
        ->and($memberReg->email)->toBeNull()
        ->and($memberDelivery->refresh()->member_id)->toBeNull()
        ->and($memberDelivery->event_registration_id)->toBeNull()
        ->and($memberDelivery->error_summary)->toBeNull()
        ->and($memberDelivery->event_id)->toBe($event->id);

    // 2. Katılımcı anonimleştirme (eski phone_e164 satırları)
    $legacyReg = EventRegistration::factory()->for($event)->phone(7)->approved()->create();
    $participant = Participant::query()->findOrFail($legacyReg->participant_id);
    $legacyDelivery = EmailDelivery::factory()->sent()->create([
        'event_id' => $event->id,
        'event_registration_id' => $legacyReg->id,
    ]);

    app(ParticipantAnonymizer::class)->anonymize($participant);

    expect($legacyDelivery->refresh()->event_registration_id)->toBeNull()
        ->and($legacyDelivery->member_id)->toBeNull()
        ->and($legacyDelivery->error_summary)->toBeNull()
        ->and($legacyDelivery->event_id)->toBe($event->id);
})->group('TG-SEC-15');

test('EventEmailDispatcher::withoutAutoDispatch otomatik gönderimleri bastırır', function (): void {
    Mail::fake();
    $event = Event::factory()->published()->create();
    $reg = EventRegistration::factory()->for($event)->create();

    EventEmailDispatcher::withoutAutoDispatch(static function () use ($reg): void {
        app(RegistrationApprover::class)->approve($reg);
    });

    expect(EmailDelivery::query()->count())->toBe(0);
    Mail::assertNothingSent();
});
