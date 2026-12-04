<?php

declare(strict_types=1);

use App\Domain\Events\ParticipantRetention;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Settings\Settings;
use App\Events\ParticipantAnonymized;
use App\Models\BlockedNumber;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Participant;
use App\Support\Events\ParticipantAnonymizer;
use App\Support\Events\RegistrationApprover;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event as EventBus;

/*
| Katılımcı verisinin anonimleştirilmesi (TG-SEC-15; docs/kararlar.md K-D0-03): son etkinlikten 12 ay sonra ad,
| telefon ve e-posta silinir, sayısal özet kalır; Admin'in "verisini sil" işlemi aynı servistir.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function registrationOn(string $startsAt, int $phone, array $attributes = []): EventRegistration
{
    $event = Event::factory()->published()->startingAt(Carbon::parse($startsAt, 'UTC'))->create();

    return EventRegistration::factory()->for($event)->phone($phone)->consented()->create($attributes);
}

test('son etkinliği sınırdan önce olanlar anonimleştirilir; yeni etkinliğe başvuran kişi korunur', function (): void {
    $old = registrationOn('2025-10-01 19:00', 1);
    $returning = registrationOn('2025-09-01 19:00', 2);
    registrationOn('2026-11-01 19:00', 2);
    $recent = registrationOn('2026-01-10 19:00', 3);
    $orphan = Participant::query()->create(['phone_e164' => '+905550000004', 'full_name' => 'Başvurusuz']);

    $cutoff = ParticipantRetention::cutoff(Carbon::now(), 12);
    $due = Participant::query()->dueForAnonymization($cutoff)->pluck('id')->all();

    expect($due)->toEqualCanonicalizing([$old->participant_id, $orphan->id])
        ->and($returning->participant?->lastEventStartsAt()?->toDateTimeString())->toBe('2026-11-01 19:00:00')
        ->and($orphan->lastEventStartsAt())->toBeNull()
        ->and($recent->participant_id)->not->toBeIn($due);
})->group('TG-SEC-15');

test('çöp kutusundaki etkinlik de son etkinlik sayılır', function (): void {
    $registration = registrationOn('2026-06-01 19:00', 1);
    $registration->event->delete();

    expect(Participant::query()->dueForAnonymization(ParticipantRetention::cutoff(Carbon::now(), 12))->exists())->toBeFalse();
})->group('TG-SEC-15');

test('anonimleştirme kişisel veriyi siler, durum ve sayıları bırakır, olay yayınlar; tekrar zararsızdır', function (): void {
    EventBus::fake([ParticipantAnonymized::class]);

    $registration = registrationOn('2025-10-01 19:00', 1, ['email' => 'ayse@ornek.test', 'city' => 'Konya', 'note' => 'Merhaba']);
    app(RegistrationApprover::class)->approve($registration);
    BlockedNumber::query()->create(['phone_e164' => '+905550000001']);
    $participant = $registration->participant;

    app(ParticipantAnonymizer::class)->anonymize($participant);
    app(ParticipantAnonymizer::class)->anonymize($participant->refresh());

    $registration->refresh();

    expect($participant->phone_e164)->toBeNull()
        ->and($participant->full_name)->toBeNull()
        ->and($participant->email)->toBeNull()
        ->and($participant->isAnonymized())->toBeTrue()
        ->and($participant->maskedPhone())->toBe('—')
        ->and($registration->full_name)->toBeNull()
        ->and($registration->phone_e164)->toBeNull()
        ->and($registration->email)->toBeNull()
        ->and($registration->city)->toBeNull()
        ->and($registration->note)->toBeNull()
        ->and($registration->isAnonymized())->toBeTrue()
        ->and($registration->status)->toBe(RegistrationStatus::Approved)
        ->and($registration->consent_version)->toBe('v1')
        ->and($registration->event->approvedCount())->toBe(1)
        ->and(Participant::query()->withApprovedCount()->find($participant->id)?->approved_registrations_count)->toBe(1)
        ->and(BlockedNumber::isBlocked('+905550000001'))->toBeTrue();

    EventBus::assertDispatched(ParticipantAnonymized::class, fn (ParticipantAnonymized $event): bool => $event->participantId === $participant->id
        && $event->registrationIds === [$registration->id]);
})->group('TG-SEC-15');

test('anonimleştirilen başvuru kaydedilebilir; aynı numara yeniden başvurunca yeni katılımcı açılır', function (): void {
    $registration = registrationOn('2025-10-01 19:00', 1);
    app(ParticipantAnonymizer::class)->anonymize($registration->participant);

    $registration->refresh()->update(['wants_continuation' => true]);
    $again = registrationOn('2026-12-01 19:00', 1);

    expect($again->participant_id)->not->toBe($registration->participant_id)
        ->and(Participant::query()->count())->toBe(2);
})->group('TG-SEC-15');

test('zamanlanmış toplu anonimleştirme ayardaki süreyi kullanır', function (): void {
    registrationOn('2026-03-01 19:00', 1);
    registrationOn('2026-08-01 19:00', 2);

    expect(app(ParticipantAnonymizer::class)->anonymizeDue())->toBe(0);

    app(Settings::class)->set(ParticipantRetention::SETTING, 6);

    expect(app(ParticipantAnonymizer::class)->anonymizeDue())->toBe(1)
        ->and(Participant::query()->whereNotNull('anonymized_at')->count())->toBe(1)
        ->and(app(ParticipantAnonymizer::class)->anonymizeDue())->toBe(0);
})->group('TG-SEC-15');
