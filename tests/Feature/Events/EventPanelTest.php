<?php

declare(strict_types=1);

use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSettings;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Filament\Actions\PreviewAction;
use App\Filament\NavigationGroup;
use App\Filament\Pages\EventSettingsPage;
use App\Filament\Resources\BlockedNumbers\BlockedNumberResource;
use App\Filament\Resources\BlockedNumbers\Pages\CreateBlockedNumber;
use App\Filament\Resources\ConsentTexts\ConsentTextResource;
use App\Filament\Resources\ConsentTexts\Pages\CreateConsentText;
use App\Filament\Resources\EventRegistrations\EventRegistrationResource;
use App\Filament\Resources\Events\EventPanelExtensions;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Events\RelationManagers\RegistrationsRelationManager;
use App\Filament\Resources\Events\Schemas\EventForm;
use App\Filament\Resources\Participants\ParticipantResource;
use App\Models\AuditLog;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Page;
use App\Models\User;
use Database\Factories\EventFactory;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Events\EventFixtures;

/*
| Panel: Etkinlikler grubu (İG §4.7.1, §4.7.3; TG-APP-01, TG-APP-14, TG-APP-16; docs/kararlar.md K-D1-05..10).
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    EventFixtures::consent();
    $this->editor = User::factory()->editor()->create();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->editor);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('Etkinlikler grubu: ekranlar sırasıyla, Editör ve Admin için açılır; giriş yapmamış kullanıcı girişe gider', function (): void {
    $event = Event::factory()->published()->create();
    $registration = EventRegistration::factory()->for($event)->consented()->create();

    expect(EventResource::getNavigationGroup())->toBe(NavigationGroup::Events)
        ->and([EventResource::getNavigationSort(), EventRegistrationResource::getNavigationSort(), ParticipantResource::getNavigationSort(), BlockedNumberResource::getNavigationSort(), ConsentTextResource::getNavigationSort(), EventSettingsPage::getNavigationSort()])->toBe([10, 20, 30, 40, 60, 70]);

    foreach ([$this->editor, $this->admin] as $user) {
        $this->actingAs($user);
        $this->get(EventResource::getUrl('index'))->assertOk()->assertSee('Kelâm-ı Kadîm Dersi')->assertSee('Yaklaşan')->assertSee('Geçmiş (arşiv)');
        $this->get(EventResource::getUrl('create'))->assertOk()->assertSee('Katılımcılara özel bilgiler');
        $this->get(EventResource::getUrl('edit', ['record' => $event]))->assertOk()->assertSee('Önizle')->assertSee('Sürüm geçmişi')->assertSee('Başvurular')->assertSee('Sonraki haftaya kopyala');
        $this->get(EventRegistrationResource::getUrl('index'))->assertOk()->assertSee((string) $registration->full_name);
        $this->get(EventRegistrationResource::getUrl('create'))->assertOk();
        $this->get(EventRegistrationResource::getUrl('edit', ['record' => $registration]))->assertOk();
        $this->get(ParticipantResource::getUrl('index'))->assertOk();
        $this->get(ParticipantResource::getUrl('view', ['record' => $registration->participant_id]))->assertOk();
        $this->get(BlockedNumberResource::getUrl('index'))->assertOk();
        $this->get(ConsentTextResource::getUrl('index'))->assertOk()->assertSee('v1');
        $this->get(EventSettingsPage::getUrl())->assertOk();
    }

    $this->actingAs($this->editor);
    $this->get(ConsentTextResource::getUrl('create'))->assertForbidden();

    auth()->logout();
    $this->get(EventResource::getUrl('index'))->assertRedirect();
})->group('TG-APP-01');

test('Zoom bilgileri listede yoktur; düzenleme formunda yalnızca yetkili kullanıcıya görünür', function (): void {
    $event = Event::factory()->published()->create();

    $list = (string) $this->get(EventResource::getUrl('index'))->getContent();
    $edit = (string) $this->get(EventResource::getUrl('edit', ['record' => $event]))->getContent();

    expect($list)->not->toContain(EventFactory::ZOOM_URL)->not->toContain(EventFactory::ZOOM_PASSCODE)->not->toContain('zoom.us')
        ->and($edit)->toContain('Zoom katılım bağlantısı');

    Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
        ->assertFormSet(['zoom_url' => EventFactory::ZOOM_URL, 'zoom_passcode' => EventFactory::ZOOM_PASSCODE])
        ->assertFormFieldVisible('zoom_url')
        ->fillForm(['title' => 'Kelâm-ı Kadîm Dersi (güncel)'])
        ->call('save')
        ->assertHasNoFormErrors();

    // Kaydetme gizli alanları silmez (form doldurulurken açıkça eklenir).
    expect($event->refresh()->zoomAccess()?->url)->toBe(EventFactory::ZOOM_URL)
        ->and($event->joining_note)->toBe('Derse 5 dakika önce giriş yapınız.');

    $inactive = User::factory()->editor()->inactive()->create();
    expect(EventForm::canSeeJoinDetails($event))->toBeTrue();
    $this->actingAs($inactive);
    expect(EventForm::canSeeJoinDetails($event))->toBeFalse();
})->group('TG-APP-14', 'TG-SEC-13');

test('yeni Zoom etkinliği: İstanbul saati UTC yazılır, Zoom bilgileri şifreli, kısa ad tarihten', function (): void {
    Livewire::test(CreateEvent::class)
        ->fillForm([
            'title' => 'İrfan Sohbetleri',
            'medium' => 'zoom',
            'starts_at' => '2026-12-09 22:00',
            'ends_at' => '2026-12-09 23:30',
            'approval_mode' => 'automatic',
            'zoom_url' => 'https://us02web.zoom.us/j/81234567890?pwd=YeniParola',
            'zoom_passcode' => 'gizli123',
            'joining_note' => 'Kameranız açık olsun.',
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $event = Event::query()->sole();

    expect($event->slug)->toBe('irfan-sohbetleri-2026-12-09')
        ->and($event->starts_at->toIso8601String())->toBe('2026-12-09T19:00:00+00:00')
        ->and($event->registration_required)->toBeTrue()
        ->and($event->zoomAccess()?->passcode)->toBe('gizli123')
        ->and(DB::table('events')->value('zoom_passcode'))->not->toBe('gizli123')
        ->and($event->created_by)->toBe($this->editor->id);
})->group('TG-APP-14', 'TG-CFG-09');

test('model kuralı ihlali ilgili alanın altında Türkçe görünür (yüz yüzede yer, Zoom adresi)', function (): void {
    Livewire::test(CreateEvent::class)
        ->fillForm(['title' => 'Salon Sohbeti', 'medium' => 'in_person', 'starts_at' => '2026-12-09 20:00', 'location' => null])
        ->call('create')
        ->assertHasFormErrors(['location']);

    Livewire::test(CreateEvent::class)
        ->fillForm(['title' => 'Zoom Dersi', 'medium' => 'zoom', 'starts_at' => '2026-12-09 20:00', 'zoom_url' => 'https://ornek.com/toplanti'])
        ->call('create')
        ->assertHasFormErrors(['zoom_url'])
        ->assertSee('Zoom bağlantısı https ile başlayan bir zoom.us adresi olmalıdır.');

    expect(Event::query()->count())->toBe(0);
});

test('iptal: anahtar açılınca iptal anı yazılır, kapatılınca silinir', function (): void {
    $event = Event::factory()->published()->create();

    Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
        ->fillForm(['cancelled_at' => true, 'cancellation_note' => 'Ders ertelendi.'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($event->refresh()->cancelled_at?->toIso8601String())->toBe('2026-11-25T10:00:00+00:00')
        ->and($event->cancellation_note)->toBe('Ders ertelendi.');

    Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
        ->fillForm(['cancelled_at' => false])
        ->call('save');

    expect($event->refresh()->cancelled_at)->toBeNull()->and($event->cancellation_note)->toBeNull();
});

test('sonraki haftaya kopyala: taslak kopya, kaymış tarihler, kaynak bağlantısı; başvurular kopyalanmaz', function (): void {
    $event = Event::factory()->published()->create(['registration_closes_at' => Carbon::parse('2026-12-02 18:00', 'UTC')]);
    EventRegistration::factory()->for($event)->create();

    Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
        ->callAction('sonraki-haftaya-kopyala', ['starts_at' => '2026-12-09 22:00'])
        ->assertHasNoActionErrors();

    $copy = Event::query()->where('copied_from_id', $event->id)->sole();

    expect($copy->status)->toBe(ContentStatus::Draft)
        ->and($copy->starts_at->toIso8601String())->toBe('2026-12-09T19:00:00+00:00')
        ->and($copy->ends_at?->toIso8601String())->toBe('2026-12-09T20:30:00+00:00')
        ->and($copy->registration_closes_at?->toIso8601String())->toBe('2026-12-09T18:00:00+00:00')
        ->and($copy->slug)->toBe('kelam-i-kadim-dersi-2026-12-09')
        ->and($copy->zoomAccess()?->url)->toBe(EventFactory::ZOOM_URL)
        ->and($copy->registrations()->count())->toBe(0);
})->group('TG-APP-16');

test('liste sekmeleri: yaklaşan ve geçmiş arşiv; tablo onaylı ve bekleyeni gösterir', function (): void {
    $upcoming = Event::factory()->published()->create(['title' => 'Gelecek Ders']);
    EventRegistration::factory()->for($upcoming)->phone(1)->approved()->create();
    EventRegistration::factory()->for($upcoming)->phone(2)->create();
    $past = Event::factory()->published()->past()->create(['title' => 'Geçen Ders']);

    Livewire::test(ListEvents::class)
        ->assertCanSeeTableRecords([$upcoming])
        ->assertCanNotSeeTableRecords([$past])
        ->set('activeTab', 'gecmis')
        ->assertCanSeeTableRecords([$past])
        ->assertCanNotSeeTableRecords([$upcoming])
        ->assertSee('Tamamlandı');
});

test('önizleme işlemi imzalı etkinlik adresini açar', function (): void {
    $event = Event::factory()->create();

    Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
        ->assertActionExists(TestAction::make('preview'));

    expect(PreviewAction::make()->previewType('etkinlik'))->toBeInstanceOf(PreviewAction::class);
})->group('TG-APP-03');

test('aydınlatma metni yayında değilse etkinlik formunda uyarı görünür', function (): void {
    $event = Event::factory()->published()->create();
    $this->get(EventResource::getUrl('edit', ['record' => $event]))->assertDontSee('yeni üye kaydı kapalıdır');

    Page::query()->where('slug', 'aydinlatma-metni')->update(['status' => 'draft']);
    $this->get(EventResource::getUrl('edit', ['record' => $event]))->assertSee('yeni üye kaydı kapalıdır');
})->group('TG-SEC-15');

test('Engellenenler: numara E.164 yazılır, aynı numara ikinci kez eklenemez', function (): void {
    Livewire::test(CreateBlockedNumber::class)
        ->fillForm(['phone_e164' => '0555 000 00 09', 'reason' => 'Kural dışı'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(BlockedNumber::query()->sole()->phone_e164)->toBe('+905550000009')
        ->and(BlockedNumber::query()->sole()->blocked_by)->toBe($this->editor->id);

    Livewire::test(CreateBlockedNumber::class)
        ->fillForm(['phone_e164' => '+90 555 000 0009'])
        ->call('create')
        ->assertHasFormErrors(['phone_e164']);

    Livewire::test(CreateBlockedNumber::class)
        ->fillForm(['phone_e164' => '12345'])
        ->call('create')
        ->assertHasFormErrors(['phone_e164']);
})->group('TG-APP-16');

test('Onay Metinleri: yalnızca Admin yeni sürüm açar; sürüm ve sayfa sürümü otomatik', function (): void {
    $this->actingAs($this->admin);
    $page = Page::query()->where('slug', 'aydinlatma-metni')->sole();

    Livewire::test(CreateConsentText::class)
        ->fillForm(['checkbox_text' => 'Güncel onay metni. Aydınlatma Metni’ni okudum.', 'privacy_page_id' => $page->id])
        ->call('create')
        ->assertHasNoFormErrors();

    $current = ConsentText::current();

    expect($current?->version)->toBe('v2')->and($current?->privacy_page_id)->toBe($page->id);

    $this->actingAs($this->editor);
    Livewire::test(CreateConsentText::class)->assertForbidden();
})->group('TG-SEC-14');

test('Etkinlik Ayarları: Editör metinleri ve hatırlatma süresini değiştirir, saklama süresini değiştiremez; Admin değiştirir', function (): void {
    Livewire::test(EventSettingsPage::class)
        ->fillForm(['empty_message' => 'Yakında yeni dersler.', 'reminder_minutes' => 45, 'anonymize_after_months' => 3])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(settings(EventSettings::EMPTY_MESSAGE))->toBe('Yakında yeni dersler.')
        ->and(app(Settings::class)->int(EventSettings::REMINDER_MINUTES))->toBe(45)
        ->and(app(Settings::class)->get(EventSettings::ANONYMIZE_AFTER_MONTHS, 12))->toBe(12)
        ->and(AuditLog::query()->whereNotNull('summary')->latest('id')->first()?->summary['settings'] ?? [])->toContain(EventSettings::EMPTY_MESSAGE, EventSettings::REMINDER_MINUTES)->not->toContain(EventSettings::ANONYMIZE_AFTER_MONTHS);

    $this->actingAs($this->admin);
    Livewire::test(EventSettingsPage::class)
        ->fillForm(['anonymize_after_months' => 6])
        ->call('save');

    expect(app(Settings::class)->get(EventSettings::ANONYMIZE_AFTER_MONTHS))->toBe(6);
})->group('TG-SEC-15');

test('genişletme noktası: ilişki yöneticisi, üst işlem, başvuru sorgusu, kolonları ve işlemleri anahtarla kaydedilir', function (): void {
    $extensions = app(EventPanelExtensions::class);
    $extensions->eventHeaderActions('deneme', static fn (): array => [Action::make('deneme-test')->label('Deneme işlemi')]);
    $extensions->eventHeaderActions('deneme', static fn (): array => [Action::make('deneme-test')->label('Deneme işlemi')]);
    $extensions->registrationRecordActions('deneme', static fn (): array => [Action::make('yeniden-gonder')]);
    $extensions->registrationColumns('deneme', static fn (): array => [TextColumn::make('deneme_kolonu')->label('Deneme kolonu')]);
    $extensions->registrationQuery('deneme', static fn ($query) => $query->addSelect(DB::raw("'x' AS deneme_kolonu")));
    $extensions->relationManager(RegistrationsRelationManager::class);

    $event = Event::factory()->published()->create();
    $labels = array_map(static fn (Action $action): ?string => $action->getLabel(), $extensions->eventHeaderActionsFor());

    // WhatsApp (D2) parçaları AppServiceProvider'da aynı noktaya kaydedilir (K-DE-03); aynı anahtar ikinci kez yazılmaz.
    expect(array_count_values(array_filter($labels, is_string(...)))['Deneme işlemi'] ?? 0)->toBe(1)
        ->and(EventResource::getRelations())->toContain(RegistrationsRelationManager::class)
        ->and(array_count_values(EventResource::getRelations())[RegistrationsRelationManager::class])->toBe(1)
        ->and(app(EventPanelExtensions::class))->toBe($extensions);

    $this->get(EventResource::getUrl('edit', ['record' => $event]))->assertSee('Deneme işlemi');
    $this->get(EventRegistrationResource::getUrl('index'))->assertSee('Deneme kolonu');
});

test('etkinlik ve kişisel veri kaynakları panelin genel aramasına kapalı veya search_text ile aranır', function (): void {
    expect(new ReflectionProperty(EventRegistrationResource::class, 'isGloballySearchable')->getValue())->toBeFalse()
        ->and(new ReflectionProperty(ParticipantResource::class, 'isGloballySearchable')->getValue())->toBeFalse()
        ->and(new ReflectionProperty(BlockedNumberResource::class, 'isGloballySearchable')->getValue())->toBeFalse()
        ->and(EventResource::getGloballySearchableAttributes())->toBe(['search_text'])
        ->and(EventMedium::Zoom->getLabel())->toBe('Zoom');
})->group('TG-SEC-13');
