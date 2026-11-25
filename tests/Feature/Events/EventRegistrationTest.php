<?php

declare(strict_types=1);

use App\Domain\Events\RegistrationStatus;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Participant;
use App\Models\User;
use App\Support\Events\CapacityGuard;
use App\Support\PageCache\PageCache;
use Database\Factories\EventRegistrationFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
| Başvuru modeli (İG §4.7.2–4.7.3; docs/kararlar.md K-D0-02, K-D0-03): mükerrer başvurunun veritabanında reddi
| (TG-DB-07), E.164, katılımcı kimliği, durum geçişleri ve onayın yalnızca CapacityGuard ile verilmesi (TG-APP-16).
*/

function registration(Event $event, string $phone = '+90 555 000 00 01', array $attributes = []): EventRegistration
{
    return EventRegistration::query()->create(['event_id' => $event->id, 'full_name' => 'Ayşe Yılmaz', 'phone_e164' => $phone, ...$attributes]);
}

test('aynı numarayla aynı etkinliğe ikinci başvuru veritabanında reddedilir (yazım farkı olsa da)', function (): void {
    $event = Event::factory()->published()->create();
    registration($event, '0555 000 00 01');

    expect(fn (): EventRegistration => registration($event, '+90 555 000 00 01', ['full_name' => 'Başka Ad']))
        ->toThrow(UniqueConstraintViolationException::class)
        ->and(EventRegistration::query()->where('event_id', $event->id)->count())->toBe(1)
        ->and(EventRegistration::DUPLICATE_MESSAGE)->toBe('Bu etkinlik için katılım talebiniz zaten alınmıştır.');
})->group('TG-DB-07');

test('benzersizlik model atlanarak da veritabanı düzeyindedir', function (): void {
    $event = Event::factory()->published()->create();
    $row = ['event_id' => $event->id, 'full_name' => 'X', 'phone_e164' => '+905550000002', 'status' => 'pending', 'source' => 'form', 'created_at' => now(), 'updated_at' => now()];

    DB::table('event_registrations')->insert($row);

    expect(fn () => DB::table('event_registrations')->insert($row))->toThrow(UniqueConstraintViolationException::class);
})->group('TG-DB-07');

test('aynı numara farklı etkinliklere başvurabilir ve tek katılımcıya bağlanır; ad en son başvurudan', function (): void {
    $first = registration(Event::factory()->published()->create(), '0555 000 00 03', ['full_name' => 'Ahmet Çelik']);
    $second = registration(Event::factory()->published()->create(), '+905550000003', ['full_name' => 'Ahmet  Çelik Bey', 'email' => ' AHMET@ORNEK.TEST ']);

    $participant = Participant::query()->sole();

    expect($first->participant_id)->toBe($participant->id)
        ->and($second->participant_id)->toBe($participant->id)
        ->and($participant->phone_e164)->toBe('+905550000003')
        ->and($participant->full_name)->toBe('Ahmet Çelik Bey')
        ->and($participant->email)->toBe('ahmet@ornek.test')
        ->and($participant->maskedPhone())->toBe('+90********03')
        ->and($second->maskedPhone())->toBe('+90********03')
        ->and($participant->registrations()->count())->toBe(2);
})->group('TG-DB-07');

test('numara düzeltilince başvuru yeni kişiye bağlanır', function (): void {
    $registration = registration(Event::factory()->published()->create(), '+905550000004');
    $old = $registration->participant_id;

    $registration->update(['phone_e164' => '0555 000 00 05']);

    expect($registration->phone_e164)->toBe('+905550000005')
        ->and($registration->participant_id)->not->toBe($old)
        ->and($registration->participant?->phone_e164)->toBe('+905550000005');
});

test('ad, cep telefonu ve e-posta doğrulanır (Türkçe alan hataları)', function (array $attributes, string $field, string $message): void {
    try {
        registration(Event::factory()->published()->create(), ...$attributes);
        $this->fail('Doğrulama hatası bekleniyordu.');
    } catch (ValidationException $exception) {
        expect($exception->errors()[$field][0] ?? null)->toBe($message);
    }
})->with([
    'kısa numara' => [['12345'], 'phone_e164', 'Lütfen geçerli bir cep telefonu numarası girin.'],
    'harfli numara' => [['+90 212 abc'], 'phone_e164', 'Lütfen geçerli bir cep telefonu numarası girin.'],
    'sıfırlar' => [['0000000000'], 'phone_e164', 'Lütfen geçerli bir cep telefonu numarası girin.'],
    'sabit hat' => [['+90 212 000 00 00'], 'phone_e164', 'Lütfen geçerli bir cep telefonu numarası girin.'],
    'adsız' => [['+905550000001', ['full_name' => '   ']], 'full_name', 'Ad ve soyad zorunludur.'],
    'bozuk e-posta' => [['+905550000001', ['email' => 'ornek@']], 'email', 'Geçerli bir e-posta adresi girin.'],
])->group('TG-APP-15');

test('metin alanları kırpılır; not satır sonlarını korur; editör ekleyen olarak kaydedilir', function (): void {
    $editor = User::factory()->editor()->create();
    $this->actingAs($editor);

    $registration = registration(Event::factory()->published()->create(), '+905550000006', [
        'full_name' => "  Elif \n Aydın ",
        'city' => '  ',
        'note' => "Merhaba,\r\nderse katılmak istiyorum.\n",
    ]);

    expect($registration->full_name)->toBe('Elif Aydın')
        ->and($registration->city)->toBeNull()
        ->and($registration->note)->toBe("Merhaba,\nderse katılmak istiyorum.")
        ->and($registration->created_by)->toBe($editor->id);
});

test('onay yalnızca CapacityGuard ile verilir', function (): void {
    $event = Event::factory()->published()->create();

    expect(fn (): EventRegistration => registration($event, '+905550000001', ['status' => RegistrationStatus::Approved]))->toThrow(LogicException::class);

    $registration = registration($event, '+905550000002');

    expect(fn () => $registration->update(['status' => RegistrationStatus::Approved]))->toThrow(LogicException::class)
        ->and($registration->refresh()->status)->toBe(RegistrationStatus::Pending)
        ->and(fn (): EventRegistration => $registration->transitionTo(RegistrationStatus::Approved))->toThrow(LogicException::class)
        ->and($registration->refresh()->status)->toBe(RegistrationStatus::Pending);
})->group('TG-APP-16');

test('durum geçişleri kurala uyar; karar zamanı ve kişisi yazılır, beklemeye dönünce silinir', function (): void {
    $editor = User::factory()->editor()->create();
    $this->actingAs($editor);
    $registration = registration(Event::factory()->published()->create());

    $registration->transitionTo(RegistrationStatus::Rejected, 'Kurallara uymayan başvuru.')->save();

    expect($registration->decided_by)->toBe($editor->id)
        ->and($registration->decided_at)->not->toBeNull()
        ->and($registration->decision_note)->toBe('Kurallara uymayan başvuru.')
        ->and(AuditLog::query()->where('auditable_type', EventRegistration::class)->where('action', 'status_change')->exists())->toBeTrue();

    try {
        $registration->update(['status' => RegistrationStatus::Cancelled]);
        $this->fail('Geçiş reddedilmeliydi.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['status'][0])->toBe('“Reddedildi” durumundaki başvuru “İptal Edildi” durumuna alınamaz.');
    }

    $registration->refresh()->transitionTo(RegistrationStatus::Pending)->save();

    expect($registration->decided_at)->toBeNull()
        ->and($registration->decided_by)->toBeNull();
})->group('TG-APP-16');

test('onaylı sayısını değiştiren kayıt tam sayfa önbelleğini yeniler', function (): void {
    $registration = registration(Event::factory()->published()->create());
    $cache = app(PageCache::class);

    $before = $cache->version();
    app(CapacityGuard::class)->approve($registration);
    $afterApproval = $cache->version();

    $registration->refresh()->transitionTo(RegistrationStatus::Cancelled)->save();
    $afterCancel = $cache->version();

    expect($afterApproval)->toBeGreaterThan($before)
        ->and($afterCancel)->toBeGreaterThan($afterApproval);
})->group('TG-APP-24');

test('fabrika yalnızca test numaraları üretir', function (): void {
    $event = Event::factory()->published()->create();
    $registrations = EventRegistration::factory()->count(10)->for($event)->sequence(fn ($sequence): array => ['phone_e164' => EventRegistrationFactory::testPhone($sequence->index)])->create();

    expect($registrations->pluck('phone_e164')->every(fn (string $phone): bool => preg_match('/^\+90555000000\d$/', $phone) === 1))->toBeTrue()
        ->and($registrations->every(fn (EventRegistration $r): bool => $r->phone()?->isTestNumber() === true))->toBeTrue();
})->group('TG-TST-06');
