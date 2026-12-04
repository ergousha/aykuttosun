<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Events\ConsentMethod;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Filament\Resources\EventRegistrations\Pages\CreateEventRegistration;
use App\Filament\Resources\EventRegistrations\Pages\EditEventRegistration;
use App\Filament\Resources\EventRegistrations\Pages\ListEventRegistrations;
use App\Filament\Resources\EventRegistrations\RegistrationTable;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\RegistrationsRelationManager;
use App\Filament\Resources\Participants\Pages\ViewParticipant;
use App\Models\AuditLog;
use App\Models\BlockedNumber;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Participant;
use App\Models\User;
use App\Support\Events\ParticipantDataExport;
use App\Support\Events\RegistrationExport;
use App\Support\Events\RegistrationTransfer;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\Support\Events\EventFixtures;

/*
| Başvuru yönetimi (İG §4.7.3; TG-APP-16, TG-SEC-13, TG-SEC-14, TG-SEC-15; docs/kararlar.md K-D1-06..08):
| beş durumlu iş akışı, CapacityGuard ile tekli/toplu onay, elle kayıt, aktarma, dışa aktarma, katılımcı verisi.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    EventFixtures::consent();
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
    $this->event = Event::factory()->published()->capacity(2)->create();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function relationManagerFor(Event $event): Testable
{
    return Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class]);
}

test('tekli onay CapacityGuard ile; kontenjan doluysa Yedek Liste; durum geçişleri makineye uyar', function (): void {
    [$first, $second, $third] = collect([1, 2, 3])->map(fn (int $i): EventRegistration => EventRegistration::factory()->for($this->event)->phone($i)->consented()->create())->all();

    relationManagerFor($this->event)
        ->callAction(TestAction::make('onayla')->table($first))
        ->callAction(TestAction::make('onayla')->table($second))
        ->callAction(TestAction::make('onayla')->table($third))
        ->assertNotified('Kontenjan dolu: başvuru yedek listeye alındı');

    expect($first->refresh()->status)->toBe(RegistrationStatus::Approved)
        ->and($first->decided_by)->toBe($this->editor->id)
        ->and($second->refresh()->status)->toBe(RegistrationStatus::Approved)
        ->and($third->refresh()->status)->toBe(RegistrationStatus::Waitlisted);

    relationManagerFor($this->event)
        ->assertActionHidden(TestAction::make('onayla')->table($first))
        ->assertActionHidden(TestAction::make('beklemeye-al')->table($first)) // onaylı → bekliyor yok
        ->callAction(TestAction::make('iptal-et')->table($first), ['note' => 'Katılamayacağını bildirdi.']);

    expect($first->refresh()->status)->toBe(RegistrationStatus::Cancelled)
        ->and($first->decision_note)->toBe('Katılamayacağını bildirdi.');

    relationManagerFor($this->event)->callAction(TestAction::make('onayla')->table($third));

    expect($third->refresh()->status)->toBe(RegistrationStatus::Approved);
})->group('TG-APP-16');

test('Seçilenleri Onayla kontenjanı aşmaz: başvuru sırasıyla onaylar, kalanı yedeğe alır ve kısmi sonucu bildirir', function (): void {
    $registrations = collect([1, 2, 3, 4])->map(function (int $i): EventRegistration {
        Carbon::setTestNow(Carbon::now()->addMinute());

        return EventRegistration::factory()->for($this->event)->phone($i)->create();
    });

    relationManagerFor($this->event)
        ->selectTableRecords($registrations->reverse()->pluck('id')->all())
        ->callAction(TestAction::make('secilenleri-onayla')->table()->bulk())
        ->assertNotified('2 başvuru onaylandı');

    expect($registrations->map(fn (EventRegistration $r): string => $r->refresh()->status->value)->all())
        ->toBe(['approved', 'approved', 'waitlisted', 'waitlisted'])
        ->and($this->event->approvedCount())->toBe(2);

    // Kısayol: bekleyenlerin hepsi (aynı yol); yer yoksa hepsi yedekte kalır.
    $late = EventRegistration::factory()->for($this->event)->phone(5)->create();
    relationManagerFor($this->event)
        ->callAction(TestAction::make('bekleyenlerin-hepsini-onayla')->table())
        ->assertNotified('0 başvuru onaylandı');

    expect($late->refresh()->status)->toBe(RegistrationStatus::Waitlisted);
})->group('TG-APP-16');

test('genel listede toplu onay etkinlik başına ayrı kilitle; toplu reddet geçişi olmayanları atlar', function (): void {
    $other = Event::factory()->published()->capacity(1)->create(['title' => 'Diğer Ders']);
    $a = EventRegistration::factory()->for($this->event)->phone(1)->create();
    $b = EventRegistration::factory()->for($other)->phone(2)->create();
    $c = EventRegistration::factory()->for($other)->phone(3)->create();

    Livewire::test(ListEventRegistrations::class)
        ->selectTableRecords([$a->id, $b->id, $c->id])
        ->callAction(TestAction::make('secilenleri-onayla')->table()->bulk());

    expect([$a->refresh()->status, $b->refresh()->status, $c->refresh()->status])->toBe([RegistrationStatus::Approved, RegistrationStatus::Approved, RegistrationStatus::Waitlisted]);

    $d = EventRegistration::factory()->for($this->event)->phone(4)->create();
    $a->transitionTo(RegistrationStatus::Cancelled)->save();

    Livewire::test(ListEventRegistrations::class)
        ->selectTableRecords([$a->id, $d->id])
        ->callAction(TestAction::make('secilenleri-reddet')->table()->bulk())
        ->assertNotified('1 başvuru: Reddedildi');

    expect($a->refresh()->status)->toBe(RegistrationStatus::Cancelled)->and($d->refresh()->status)->toBe(RegistrationStatus::Rejected);
})->group('TG-APP-16');

test('elle kayıt: kaynak panel, rıza editör beyanı, hemen onay; mükerrer ve engelli numara alan hatası', function (): void {
    relationManagerFor($this->event)
        ->callAction(TestAction::make('create')->table(), [
            'full_name' => 'Telefonla Arayan',
            'phone_e164' => '0555 000 00 05',
            'consent_attested' => true,
            'approve_now' => true,
        ])
        ->assertHasNoFormErrors();

    $manual = EventRegistration::query()->sole();

    expect($manual->source)->toBe(RegistrationSource::Panel)
        ->and($manual->status)->toBe(RegistrationStatus::Approved)
        ->and($manual->consent_method)->toBe(ConsentMethod::Attested)
        ->and($manual->created_by)->toBe($this->editor->id);

    relationManagerFor($this->event)
        ->callAction(TestAction::make('create')->table(), ['full_name' => 'Aynı Numara', 'phone_e164' => '+90 555 000 0005'])
        ->assertHasFormErrors(['phone_e164']);

    BlockedNumber::query()->create(['phone_e164' => '+905550000006']);
    Livewire::test(CreateEventRegistration::class)
        ->fillForm(['event_id' => $this->event->id, 'full_name' => 'Engelli', 'phone_e164' => '05550000006'])
        ->call('create')
        ->assertHasFormErrors(['phone_e164']);

    Livewire::test(CreateEventRegistration::class)
        ->fillForm(['event_id' => $this->event->id, 'full_name' => 'Rızasız', 'phone_e164' => '05550000007', 'approve_now' => false])
        ->call('create')
        ->assertHasNoFormErrors();

    $noConsent = EventRegistration::query()->where('phone_e164', '+905550000007')->sole();
    expect($noConsent->hasConsent())->toBeFalse()->and($noConsent->status)->toBe(RegistrationStatus::Pending);
})->group('TG-APP-16', 'TG-SEC-14');

test('düzenleme: numara düzeltilir; aynı etkinlikte var olan numaraya çevrilemez', function (): void {
    $a = EventRegistration::factory()->for($this->event)->phone(1)->create();
    EventRegistration::factory()->for($this->event)->phone(2)->create();

    Livewire::test(EditEventRegistration::class, ['record' => $a->getRouteKey()])
        ->assertFormSet(['phone_e164' => '+90 555 000 00 01'])
        ->fillForm(['phone_e164' => '0555 000 00 08'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($a->refresh()->phone_e164)->toBe('+905550000008');

    Livewire::test(EditEventRegistration::class, ['record' => $a->getRouteKey()])
        ->fillForm(['phone_e164' => '0555 000 00 02'])
        ->call('save')
        ->assertHasFormErrors(['phone_e164']);
})->group('TG-DB-07');

test('aktarma: başka etkinliğe kopya açılır, rıza taşınır, mükerrer ve engelli atlanır, isteğe bağlı onay', function (): void {
    $target = Event::factory()->published()->capacity(1)->startingAt(Carbon::parse('2026-12-09 19:00', 'UTC'))->create(['title' => 'Gelecek Hafta']);
    $a = EventRegistration::factory()->for($this->event)->phone(1)->consented()->create(['wants_continuation' => true, 'note' => 'Bu haftaya özel not']);
    $b = EventRegistration::factory()->for($this->event)->phone(2)->consented()->create();
    $c = EventRegistration::factory()->for($this->event)->phone(3)->create();
    EventRegistration::factory()->for($target)->phone(3)->create();
    $d = EventRegistration::factory()->for($this->event)->phone(4)->create();
    BlockedNumber::query()->create(['phone_e164' => $d->phone_e164]);

    Livewire::test(ListEventRegistrations::class)
        ->selectTableRecords([$a->id, $b->id, $c->id, $d->id])
        ->callAction(TestAction::make('secilenleri-aktar')->table()->bulk(), ['target_event_id' => $target->id, 'approve' => true])
        ->assertNotified('Aktarma tamamlandı: Gelecek Hafta');

    $copies = EventRegistration::query()->where('event_id', $target->id)->where('source', 'transfer')->orderBy('id')->get();

    expect($copies)->toHaveCount(2)
        ->and($copies[0]->transferred_from_id)->toBe($a->id)
        ->and($copies[0]->status)->toBe(RegistrationStatus::Approved)
        ->and($copies[0]->wants_continuation)->toBeTrue()
        ->and($copies[0]->note)->toBeNull()
        ->and($copies[0]->consent_version)->toBe($a->consent_version)
        ->and($copies[0]->consented_at?->toIso8601String())->toBe($a->consented_at?->toIso8601String())
        ->and($copies[1]->status)->toBe(RegistrationStatus::Waitlisted)
        ->and($a->refresh()->event_id)->toBe($this->event->id);
})->group('TG-APP-16', 'TG-SEC-14');

test('önceki haftadan aktar: kopyalandığı etkinlik önerilir; onaylılar ve devam etmek isteyenler aktarılır', function (): void {
    $previous = Event::factory()->published()->past()->create(['offers_continuation' => true]);
    $approved = EventRegistration::factory()->for($previous)->phone(1)->consented()->approved()->create();
    $continuing = EventRegistration::factory()->for($previous)->phone(2)->consented()->create(['wants_continuation' => true]);
    EventRegistration::factory()->for($previous)->phone(3)->status(RegistrationStatus::Rejected)->create(['wants_continuation' => true]);
    EventRegistration::factory()->for($previous)->phone(4)->create();
    $this->event->forceFill(['copied_from_id' => $previous->id, 'capacity' => null])->save();

    expect(app(RegistrationTransfer::class)->defaultSourceFor($this->event)?->id)->toBe($previous->id)
        ->and(app(RegistrationTransfer::class)->candidates($previous, RegistrationTransfer::SCOPE_APPROVED)->pluck('id')->all())->toBe([$approved->id])
        ->and(app(RegistrationTransfer::class)->candidates($previous, RegistrationTransfer::SCOPE_CONTINUATION)->pluck('id')->all())->toBe([$continuing->id]);

    relationManagerFor($this->event)
        ->mountAction(TestAction::make('onceki-haftadan-aktar')->table())
        ->assertActionDataSet(['source_event_id' => $previous->id, 'scope' => 'both'])
        ->unmountAction()
        ->callAction(TestAction::make('onceki-haftadan-aktar')->table(), ['source_event_id' => $previous->id, 'scope' => 'both', 'approve' => true])
        ->assertNotified('Aktarma tamamlandı: '.$this->event->title);

    expect($this->event->registrations()->approved()->pluck('phone_e164')->sort()->values()->all())->toBe(['+905550000001', '+905550000002']);
})->group('TG-APP-16');

test('dışa aktarma: CSV ve XLSX, Türkçe başlıklar, süzgeç uygulanır, formül koruması, denetim kaydı', function (): void {
    $a = EventRegistration::factory()->for($this->event)->phone(1)->consented()->approved()->create(['email' => 'ayse@ornek.test', 'city' => '=HYPERLINK("x")']);
    EventRegistration::factory()->for($this->event)->phone(2)->status(RegistrationStatus::Rejected)->create();

    $csv = app(RegistrationExport::class)->write(EventRegistration::query()->whereKey($a->id), RegistrationExport::CSV);
    $content = (string) file_get_contents($csv);
    @unlink($csv);

    expect($content)->toContain('Etkinlik,"Etkinlik tarihi","Ad Soyad",Telefon,E-posta')
        ->toContain('"Mehmet Demir","+90 555 000 00 01",ayse@ornek.test')
        ->toContain('"\'=HYPERLINK(""x"")"')
        ->toContain('"02.12.2026 22:00"')
        ->toContain(',Onaylandı,"Site formu",')
        ->toContain(',v1,');

    $xlsx = app(RegistrationExport::class)->write(EventRegistration::query(), RegistrationExport::XLSX);
    $reader = new XlsxReader;
    $reader->open($xlsx);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    @unlink($xlsx);

    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toBe(RegistrationExport::HEADINGS)
        ->and($rows[1][5])->toBe('=HYPERLINK("x")')
        ->and(RegistrationExport::filename($this->event, 'csv'))->toBe('basvurular-kelam-i-kadim-dersi-2026-12-02-2026-11-25.csv');

    relationManagerFor($this->event)
        ->set('tableFilters.status.values', ['approved'])
        ->callAction(TestAction::make('disari-aktar')->table(), ['format' => 'csv'])
        ->assertFileDownloaded('basvurular-kelam-i-kadim-dersi-2026-12-02-2026-11-25.csv');

    $log = AuditLog::query()->where('action', AuditAction::Export->value)->sole();
    expect($log->summary)->toBe(['scope' => 'basvurular', 'count' => 1, 'format' => 'csv'])
        ->and($log->user_id)->toBe($this->editor->id);
})->group('TG-APP-16', 'TG-SEC-13');

test('numara engelleme işlemi başvuruyu reddeder; silme yalnızca Admin', function (): void {
    $registration = EventRegistration::factory()->for($this->event)->phone(1)->create();

    relationManagerFor($this->event)
        ->assertActionHidden(TestAction::make('delete')->table($registration))
        ->callAction(TestAction::make('numarayi-engelle')->table($registration), ['reason' => 'Uygunsuz mesaj', 'reject' => true]);

    expect(BlockedNumber::isBlocked('+905550000001'))->toBeTrue()
        ->and($registration->refresh()->status)->toBe(RegistrationStatus::Rejected);

    $this->actingAs($this->admin);
    relationManagerFor($this->event)->callAction(TestAction::make('delete')->table($registration));

    expect(EventRegistration::query()->count())->toBe(0);
})->group('TG-APP-16', 'TG-SEC-15');

test('arama: ad veya telefon (her yazımla); müdavim bilgisi', function (): void {
    $past = Event::factory()->published()->past()->create();
    EventRegistration::factory()->for($past)->phone(1)->approved()->create();
    $a = EventRegistration::factory()->for($this->event)->phone(1)->create();
    $b = EventRegistration::factory()->for($this->event)->phone(2)->create();

    Livewire::test(ListEventRegistrations::class)
        ->searchTable('0555 000 00 01')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b])
        ->searchTable('Fatma')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a])
        ->searchTable('00002')->assertCanSeeTableRecords([$b]);

    expect(RegistrationTable::history($a->load(['participant' => fn ($q) => $q->withApprovedCount()])))->toBe('Daha önce 1 etkinliğe onaylandı');
})->group('TG-APP-16');

test('katılımcı verisi: Admin JSON dışa aktarır ve siler (denetim kaydıyla); Editör göremez', function (): void {
    $registration = EventRegistration::factory()->for($this->event)->phone(1)->consented()->create(['email' => 'ayse@ornek.test', 'note' => 'Merhaba']);
    $participant = Participant::query()->sole();

    Livewire::test(ViewParticipant::class, ['record' => $participant->getRouteKey()])
        ->assertActionHidden('verisini-disari-aktar')
        ->assertActionHidden('verisini-sil');

    $data = app(ParticipantDataExport::class)->toArray($participant);
    expect($data['katilimci']['telefon'])->toBe('+905550000001')
        ->and($data['basvurular'][0]['katilim_notu'])->toBe('Merhaba')
        ->and($data['basvurular'][0]['riza']['surum'])->toBe('v1')
        ->and($data['basvurular'][0]['riza']['metin'])->toContain('Etkinlik katılım bilgilendirmelerinin');

    $this->actingAs($this->admin);
    Livewire::test(ViewParticipant::class, ['record' => $participant->getRouteKey()])
        ->callAction('verisini-disari-aktar')
        ->assertFileDownloaded(ParticipantDataExport::filename($participant))
        ->callAction('verisini-sil');

    expect($participant->refresh()->isAnonymized())->toBeTrue()
        ->and($participant->phone_e164)->toBeNull()
        ->and($registration->refresh()->full_name)->toBeNull()
        ->and($registration->status)->toBe(RegistrationStatus::Pending)
        ->and(AuditLog::query()->where('action', 'export')->sole()->summary)->toBe(['scope' => 'katilimci', 'count' => 1, 'format' => 'json'])
        ->and(AuditLog::query()->where('action', 'anonymize')->sole()->auditable_id)->toBe($participant->id);

    Livewire::test(ViewParticipant::class, ['record' => $participant->getRouteKey()])->assertActionHidden('verisini-sil');
})->group('TG-SEC-15');
