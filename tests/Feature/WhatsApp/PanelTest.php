<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\SendStatus;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Filament\Pages\EventMessagesPage;
use App\Filament\Pages\WhatsAppSettingsPage;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Filament\Resources\MessageTemplates\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\EditMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\ListMessageTemplates;
use App\Filament\WhatsApp\RelationManagers\MessageDeliveriesRelationManager;
use App\Filament\WhatsApp\WhatsAppActions;
use App\Filament\WhatsApp\WhatsAppColumns;
use App\Models\AuditLog;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use App\Models\MessageSend;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\WhatsApp\EventMessaging;
use App\Support\WhatsApp\MessageDispatcher;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\WhatsApp\WhatsAppFixtures;

/*
| Panel: Etkinlikler › Mesaj Şablonları, Etkinlikler › WhatsApp Gönderimi, Site › WhatsApp Ayarları (İG §4.7.4–4.7.5,
| §6; TG-APP-17/18, TG-APP-01; docs/kararlar.md K-D2-07, K-D2-09).
*/

beforeEach(function (): void {
    Filament::setCurrentPanel('panel');
    WhatsAppFixtures::configure();
    $this->admin = User::factory()->admin()->create();
    $this->editor = User::factory()->editor()->create();
});

describe('Mesaj Şablonları', function (): void {
    test('Editör listeyi görür ama ekleyemez/düzenleyemez; Admin yönetir', function (): void {
        $template = WhatsAppFixtures::template();

        $this->actingAs($this->editor)->get(MessageTemplateResource::getUrl('index'))->assertOk()->assertSee('Zoom bağlantısı');
        $this->actingAs($this->editor)->get(MessageTemplateResource::getUrl('create'))->assertForbidden();
        $this->actingAs($this->editor)->get(MessageTemplateResource::getUrl('edit', ['record' => $template]))->assertForbidden();
        $this->actingAs($this->admin)->get(MessageTemplateResource::getUrl('create'))->assertOk();

        expect($this->editor->can('viewAny', MessageTemplate::class))->toBeTrue()
            ->and($this->editor->can('create', MessageTemplate::class))->toBeFalse()
            ->and($this->editor->can('delete', $template))->toBeFalse()
            ->and($this->admin->can('update', $template))->toBeTrue()
            ->and(User::factory()->admin()->inactive()->create()->can('create', MessageTemplate::class))->toBeFalse();

        Livewire::actingAs($this->editor)->test(ListMessageTemplates::class)
            ->assertActionHidden(TestAction::make('edit')->table($template))
            ->assertActionVisible(TestAction::make('view')->table($template));
    })->group('TG-APP-01', 'TG-APP-17');

    test('Admin şablon ekler: amaç seçilince önerilen değişkenler gelir; önizleme örnek değerlerle; denetim kaydı', function (): void {
        Livewire::actingAs($this->admin)->test(CreateMessageTemplate::class)
            ->fillForm(['label' => 'Hatırlatma', 'name' => 'Hatirlatma_Mesaji', 'language' => 'tr'])
            ->fillForm(['type' => TemplateType::Reminder->value])
            ->fillForm(['body' => 'Merhaba {{1}}, {{2}} {{3}} {{4}} başlıyor.'])
            ->assertSee('Merhaba Ayşe Yılmaz, Kelâm-ı Kadîm Dersi')
            ->call('create')
            ->assertHasNoFormErrors();

        $template = MessageTemplate::query()->firstOrFail();

        expect($template->name)->toBe('hatirlatma_mesaji')
            ->and($template->variables)->toBe(['participant_name', 'event_title', 'event_date', 'event_time'])
            ->and($template->type)->toBe(TemplateType::Reminder)
            ->and($template->created_by)->toBe($this->admin->id)
            ->and(AuditLog::query()->where('auditable_type', MessageTemplate::class)->exists())->toBeTrue();
    })->group('TG-APP-17');

    test('yer tutucu sayısı değişkenlerle uyuşmazsa ve Meta adı geçersizse kaydedilmez', function (): void {
        Livewire::actingAs($this->admin)->test(CreateMessageTemplate::class)
            ->fillForm([
                'label' => 'Bozuk',
                'type' => TemplateType::ZoomLink->value,
                'name' => 'gecersiz ad!',
                'language' => 'tr',
                'variables' => ['participant_name'],
                'body' => '{{1}} {{2}}',
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => 'regex', 'body']);

        expect(MessageTemplate::query()->count())->toBe(0)
            ->and(fn () => MessageTemplate::query()->create(['label' => 'x', 'name' => 'x', 'type' => 'zoom_link', 'variables' => ['olmayan']]))->toThrow(ValidationException::class)
            ->and(fn () => MessageTemplate::query()->create(['label' => 'x', 'name' => 'x', 'language' => 'türkçe', 'type' => 'zoom_link', 'variables' => []]))->toThrow(ValidationException::class)
            ->and(fn () => MessageTemplate::query()->create(['label' => ' ', 'name' => 'x', 'type' => 'zoom_link', 'variables' => [], 'body' => '{{1}}']))->toThrow(ValidationException::class);
    })->group('TG-APP-17');

    test('Admin şablonu düzenler ve kullanımdan kaldırır', function (): void {
        $template = WhatsAppFixtures::template();

        Livewire::actingAs($this->admin)->test(EditMessageTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($template->refresh()->is_active)->toBeFalse()
            ->and(WhatsAppActions::templateOptions(TemplateType::ZoomLink))->toBe([]);
    })->group('TG-APP-17');
});

describe('WhatsApp Ayarları', function (): void {
    test('yalnızca Admin açar; gizli değer sayfada yoktur', function (): void {
        $this->actingAs($this->admin)->get(WhatsAppSettingsPage::getUrl())->assertOk()->assertSee('Webhook adresi')->assertDontSee(WhatsAppFixtures::ACCESS_TOKEN);
        $this->actingAs($this->editor)->get(WhatsAppSettingsPage::getUrl())->assertForbidden();
    })->group('TG-APP-01', 'TG-CFG-09');

    // Filament menüsü istek başına bir kez kurulur; roller ayrı testlerde (K-B1-17).
    test('Editör menüde WhatsApp Ayarları\'nı görmez', function (): void {
        $this->actingAs($this->editor)->get('/panel')->assertOk()->assertDontSee(WhatsAppSettingsPage::getUrl());
    })->group('TG-APP-01');

    test('Admin menüde WhatsApp Ayarları\'nı görür', function (): void {
        $this->actingAs($this->admin)->get('/panel')->assertOk()->assertSee(WhatsAppSettingsPage::getUrl());
    })->group('TG-APP-01');

    test('kaydet: gizli alan boşsa korunur, yazılırsa şifreli değişir; denetim kaydında değer yok', function (): void {
        Livewire::actingAs($this->admin)->test(WhatsAppSettingsPage::class)
            ->assertSet('data.access_token', '')
            ->fillForm(['enabled' => false, 'phone_number_id' => '100000000000009', 'app_secret' => 'sahte-yeni-sir', 'backoff_seconds' => '30, 120', 'rate_per_minute' => 20])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('WhatsApp ayarları kaydedildi');

        expect(settings()->bool(WhatsAppSettings::ENABLED))->toBeFalse()
            ->and(settings()->string(WhatsAppSettings::PHONE_NUMBER_ID))->toBe('100000000000009')
            ->and(settings()->string(WhatsAppSettings::ACCESS_TOKEN))->toBe(WhatsAppFixtures::ACCESS_TOKEN)
            ->and(settings()->string(WhatsAppSettings::APP_SECRET))->toBe('sahte-yeni-sir')
            ->and(settings()->array(WhatsAppSettings::BACKOFF_SECONDS))->toBe([30, 120])
            ->and(settings()->int(WhatsAppSettings::RATE_PER_MINUTE))->toBe(20)
            ->and(json_encode(AuditLog::query()->latest('id')->firstOrFail()->toArray()))->not->toContain('sahte-yeni-sir')
            ->toContain('whatsapp.app_secret');

        Livewire::actingAs($this->admin)->test(WhatsAppSettingsPage::class)
            ->fillForm(['phone_number_id' => 'abc', 'backoff_seconds' => 'x'])
            ->call('save')
            ->assertHasFormErrors(['phone_number_id', 'backoff_seconds']);
    })->group('TG-CFG-09');

    test('bağlantıyı sına: taklide istek gider, sonuç bildirilir; hata Türkçe', function (): void {
        Http::fake([
            WhatsAppSettings::MOCK_GRAPH_BASE_URL.'/v23.0/'.WhatsAppFixtures::PHONE_NUMBER_ID.'*' => Http::sequence()
                ->push(['display_phone_number' => '+90 555 000 00 00', 'verified_name' => 'Tefekkür Denizi', 'quality_rating' => 'GREEN'])
                ->push(WhatsAppFixtures::graphError(190, 'Invalid OAuth access token.'), 401),
        ]);

        Livewire::actingAs($this->admin)->test(WhatsAppSettingsPage::class)
            ->call('testConnection')
            ->assertNotified('Bağlantı başarılı')
            ->call('testConnection')
            ->assertNotified('Bağlantı kurulamadı');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && str_contains($request->url(), 'fields=display_phone_number'));
    })->group('TG-APP-17');
});

describe('WhatsApp Gönderimi', function (): void {
    beforeEach(function (): void {
        $this->event = WhatsAppFixtures::event();
        $this->template = WhatsAppFixtures::template();
        $this->ayse = WhatsAppFixtures::approved($this->event, 1, name: 'Ayşe Yılmaz');
        $this->mehmet = WhatsAppFixtures::approved($this->event, 9, name: 'Mehmet Demir');
        EventRegistration::factory()->for($this->event)->phone(5)->consented()->create();

        Http::fake([WhatsAppFixtures::MESSAGES_URL => fn (Request $request) => $request['to'] === '905550000009'
            ? Http::response(WhatsAppFixtures::graphError(131026, 'Message undeliverable'), 400)
            : Http::response(['messages' => [['id' => 'wamid.'.$request['to'].'.'.MessageDelivery::query()->count()]]])]);
    });

    test('Editör ekranı açar; etkinlik özeti ve onaylı katılımcılar görünür; menüde Etkinlikler altında', function (): void {
        $this->actingAs($this->editor)
            ->get(EventMessagesPage::getUrl(['etkinlik' => $this->event->id]))
            ->assertOk()
            ->assertSee('Etkinlik özeti')
            ->assertSee('Ayşe Yılmaz')
            ->assertSee('Henüz Gönderilmedi')
            ->assertSee('data-test="ozet-onayli"', false);

        $this->actingAs($this->editor)->get('/panel')->assertSee(EventMessagesPage::getUrl())->assertSee(MessageTemplateResource::getUrl('index'));
        $this->actingAs(User::factory()->editor()->inactive()->create())->get(EventMessagesPage::getUrl())->assertForbidden();
    })->group('TG-APP-18');

    test('Tüm Onaylılara Gönder: herkese kendi mesajı; iletilemeyen hata nedeniyle görünür ve süzülür', function (): void {
        $page = Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->assertSet('eventId', $this->event->id)
            ->callAction(TestAction::make('sendApproved')->table(), data: ['template_id' => $this->template->id, 'timing' => 'now'])
            ->assertHasNoActionErrors()
            ->assertNotified('Gönderim başlatıldı');

        Http::assertSentCount(2);
        expect(MessageDelivery::query()->where('event_registration_id', $this->ayse->id)->value('status'))->toBe(DeliveryStatus::Sent)
            ->and(MessageDelivery::query()->where('event_registration_id', $this->mehmet->id)->value('status'))->toBe(DeliveryStatus::Failed);

        $page->set('deliveryFilter', DeliveryStatus::Failed->value)
            ->assertCanSeeTableRecords([$this->mehmet])
            ->assertCanNotSeeTableRecords([$this->ayse])
            ->assertSee('Numara WhatsApp kullanmıyor veya mesaj iletilemiyor. (kod 131026)')
            ->set('deliveryFilter', WhatsAppColumns::NOT_SENT)
            ->assertCountTableRecords(0)
            ->set('deliveryFilter', '')
            ->assertCountTableRecords(2)
            ->assertSee('data-test="ozet-iletilemeyen"', false);

        expect($page->instance()->shouldPoll())->toBeTrue();
    })->group('TG-APP-17', 'TG-APP-18');

    test('numarayı düzelt ve yeniden gönder; satırdan yeniden gönder yeni deneme açar', function (): void {
        $page = Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->callAction(TestAction::make('sendApproved')->table(), data: ['template_id' => $this->template->id, 'timing' => 'now']);

        Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->callAction(TestAction::make('whatsappFixPhone')->table($this->mehmet), data: ['phone' => '12345', 'template_id' => $this->template->id])
            ->assertHasActionErrors(['phone']);

        $page->assertActionHidden(TestAction::make('whatsappFixPhone')->table($this->ayse))
            ->callAction(TestAction::make('whatsappFixPhone')->table($this->mehmet), data: ['phone' => '0555 000 00 08', 'template_id' => $this->template->id])
            ->assertHasNoActionErrors();

        expect($this->mehmet->refresh()->phone_e164)->toBe('+905550000008')
            ->and(MessageDelivery::query()->where('event_registration_id', $this->mehmet->id)->where('attempt_group', 2)->value('status'))->toBe(DeliveryStatus::Sent);

        $page->callAction(TestAction::make('whatsappResend')->table($this->ayse), data: ['template_id' => $this->template->id]);

        expect(MessageDelivery::query()->where('event_registration_id', $this->ayse->id)->pluck('attempt_group')->all())->toBe([1, 2]);
    })->group('TG-APP-17');

    test('Gönderilmeyenlere ve İletilemeyenlere gönder; toplu "Seçilenlere"; önizleme kişiye özel', function (): void {
        $page = Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->callAction(TestAction::make('sendUnsent')->table(), data: ['template_id' => $this->template->id])
            ->assertNotified('Gönderim başlatıldı');

        Http::assertSentCount(2);
        $page->callAction(TestAction::make('sendUnsent')->table(), data: ['template_id' => $this->template->id])
            ->assertNotified('Gönderilecek mesaj yok');
        Http::assertSentCount(2);

        $page->callAction(TestAction::make('resendFailed')->table(), data: ['template_id' => $this->template->id]);
        Http::assertSentCount(3);

        $page->selectTableRecords([$this->ayse->id])
            ->callAction(TestAction::make('whatsappSendSelected')->table()->bulk(), data: ['template_id' => $this->template->id, 'resend' => true]);
        Http::assertSentCount(4);

        $page->assertActionVisible(TestAction::make('whatsappPreview')->table($this->ayse));

        expect(WhatsAppActions::previewFor($this->ayse, $this->template))->toContain('Merhaba Ayşe Yılmaz')->toContain('zoom.us')
            ->and(WhatsAppActions::previewFor($this->ayse, null))->toBe('Şablon seçin.');
    })->group('TG-APP-17');

    test('zamanla (etkinlikten önce) ve iptal et; gönderim kapalıyken "Şimdi" başlatılamaz ama uyarı görünür', function (): void {
        Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->callAction(TestAction::make('sendApproved')->table(), data: ['template_id' => $this->template->id, 'timing' => 'before', 'offset' => 45])
            ->assertNotified('Gönderim zamanlandı')
            ->assertSee('etkinlikten 45 dk önce');

        $send = MessageSend::query()->firstOrFail();
        expect($send->status)->toBe(SendStatus::Scheduled)->and($send->offset_minutes)->toBe(45);
        Http::assertNothingSent();

        Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->callAction(TestAction::make('cancelScheduled')->table(), data: ['send_id' => $send->id])
            ->assertNotified('Zamanlanmış gönderim iptal edildi');

        expect($send->refresh()->status)->toBe(SendStatus::Cancelled);

        WhatsAppFixtures::configure(enabled: false);

        Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->assertSee('Gönderim kapalı')
            ->callAction(TestAction::make('sendApproved')->table(), data: ['template_id' => $this->template->id, 'timing' => 'now'])
            ->assertNotified('Gönderim başlatılamadı');

        Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class)
            ->callAction(TestAction::make('sendApproved')->table(), data: ['template_id' => $this->template->id, 'timing' => 'at', 'at' => Carbon::now()->subHour()->toDateTimeString()])
            ->assertNotified('Gönderim zamanlanamadı');
    })->group('TG-APP-17');

    test('canlı izleme yalnızca son işlemden sonraki pencere içinde ve sonucu beklenen mesaj varken', function (): void {
        $page = Livewire::actingAs($this->editor)->withQueryParams(['etkinlik' => $this->event->id])->test(EventMessagesPage::class);
        expect($page->instance()->shouldPoll())->toBeFalse();

        $page->callAction(TestAction::make('sendApproved')->table(), data: ['template_id' => $this->template->id, 'timing' => 'now']);
        expect($page->instance()->shouldPoll())->toBeTrue();

        Carbon::setTestNow(Carbon::now()->addSeconds(EventMessagesPage::POLL_WINDOW_SECONDS + 1));
        expect($page->instance()->shouldPoll())->toBeFalse();
        Carbon::setTestNow();
    })->group('TG-APP-18');

    test('etkinlik yoksa boş liste; geçersiz tür Zoom bağlantısına döner; varsayılan etkinlik yaklaşan', function (): void {
        Livewire::actingAs($this->editor)->withQueryParams(['tur' => 'olmayan'])->test(EventMessagesPage::class)
            ->assertSet('templateType', TemplateType::ZoomLink->value)
            ->assertSet('eventId', $this->event->id);

        $this->event->delete();

        Livewire::actingAs($this->editor)->test(EventMessagesPage::class)
            ->assertSet('eventId', null)
            ->assertCountTableRecords(0);
    })->group('TG-APP-18');

    test('D1 başvuru tablosu için kolonlar, süzgeç ve ilişki yöneticisi', function (): void {
        app(MessageDispatcher::class)->sendNow($this->event, $this->template, SendAudience::Approved);
        $query = EventMessaging::withLatestDelivery(EventRegistration::query()->where('event_id', $this->event->id), TemplateType::ZoomLink);
        $rows = $query->orderBy('id')->get()->keyBy('id');

        expect(WhatsAppColumns::statusOf($rows[$this->ayse->id]))->toBe(DeliveryStatus::Sent)
            ->and(WhatsAppColumns::reasonOf($rows[$this->mehmet->id]))->toContain('kod 131026')
            ->and(WhatsAppColumns::summaryOf($rows[$this->ayse->id]))->toBe('WhatsApp: Gönderildi')
            ->and(WhatsAppColumns::summaryOf($rows->last()))->toBe('WhatsApp: Henüz Gönderilmedi')
            ->and(WhatsAppColumns::status()->getName())->toBe('whatsapp_status')
            ->and(WhatsAppColumns::filter(TemplateType::ZoomLink)->getOptions())->toHaveKey(WhatsAppColumns::NOT_SENT);

        $failed = EventRegistration::query()->where('event_id', $this->event->id);
        EventMessaging::whereLatestStatus($failed, TemplateType::ZoomLink, DeliveryStatus::Failed);
        expect($failed->pluck('id')->all())->toBe([$this->mehmet->id]);

        $this->actingAs($this->editor);
        expect(MessageDeliveriesRelationManager::canViewForRecord($this->event, EventMessagesPage::class))->toBeTrue();
        Livewire::test(MessageDeliveriesRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EventMessagesPage::class])
            ->assertCanSeeTableRecords(MessageDelivery::query()->get())
            ->assertSee('Numara WhatsApp kullanmıyor');

        expect(WhatsAppActions::openEventMessages()->record($this->event)->getUrl())->toContain('etkinlik='.$this->event->id);
    })->group('TG-APP-18');
});
