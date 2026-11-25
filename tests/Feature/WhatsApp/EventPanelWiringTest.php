<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Filament\Resources\EventRegistrations\EventRegistrationResource;
use App\Filament\Resources\EventRegistrations\Pages\ListEventRegistrations;
use App\Filament\Resources\Events\EventPanelExtensions;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\RegistrationsRelationManager;
use App\Filament\WhatsApp\RelationManagers\MessageDeliveriesRelationManager;
use App\Filament\WhatsApp\WhatsAppActions;
use App\Filament\WhatsApp\WhatsAppColumns;
use App\Filament\WhatsApp\WhatsAppEventPanel;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use App\Models\User;
use App\Support\WhatsApp\MessageDispatcher;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\WhatsApp\WhatsAppFixtures;

/*
| Entegrasyon (K-D2-09, K-DE-03): WhatsApp parçaları D1'in etkinlik düzenleme sayfasına ve başvuru tablosuna
| (etkinliğin "Başvurular" sekmesi + genel Başvurular listesi) bağlıdır.
*/

beforeEach(function (): void {
    Filament::setCurrentPanel('panel');
    WhatsAppFixtures::configure();
    WhatsAppFixtures::acceptAll();
    $this->editor = User::factory()->editor()->create();
    $this->event = WhatsAppFixtures::event()->refresh();
    $this->template = WhatsAppFixtures::template();
    $this->sent = WhatsAppFixtures::approved($this->event, 1, name: 'Ayşe Yılmaz');
    $this->unsent = WhatsAppFixtures::approved($this->event, 2, name: 'Mehmet Demir');
    $this->actingAs($this->editor);
});

test('etkinlik düzenleme sayfasında "WhatsApp Gönderimi" ve mesaj denemeleri sekmesi', function (): void {
    expect(EventResource::getRelations())->toBe([RegistrationsRelationManager::class, MessageDeliveriesRelationManager::class]);

    $this->get(EventResource::getUrl('edit', ['record' => $this->event]))
        ->assertOk()
        ->assertSee('WhatsApp Gönderimi')
        ->assertSee('data-test="whatsapp-gonderim-ac"', escape: false)
        ->assertSee('WhatsApp mesajları');

    Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()])
        ->assertActionVisible('whatsappMessages');
})->group('TG-APP-17', 'TG-APP-18');

test('başvuru sekmesi kişi başına son Zoom bağlantısı mesajının durumunu gösterir, süzer ve satırdan/topluca gönderir', function (): void {
    app(MessageDispatcher::class)->sendNow($this->event, $this->template, SendAudience::Selected, [$this->sent->id]);

    $sentStatus = MessageDelivery::query()->where('event_registration_id', $this->sent->id)->sole()->status;
    expect($sentStatus)->toBeInstanceOf(DeliveryStatus::class);

    $table = Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
        ->assertTableColumnExists('whatsapp_status')
        ->assertTableColumnExists('whatsapp_error')
        ->assertTableColumnStateSet('whatsapp_status', $sentStatus, $this->sent)
        ->assertSee(WhatsAppColumns::NOT_SENT_LABEL)
        ->assertActionVisible(TestAction::make('whatsappPreview')->table($this->sent))
        ->assertActionVisible(TestAction::make('whatsappResend')->table($this->sent))
        ->assertActionVisible(TestAction::make('whatsappSendSelected')->table()->bulk())
        ->filterTable('whatsapp', WhatsAppColumns::NOT_SENT)
        ->assertCanSeeTableRecords([$this->unsent])
        ->assertCanNotSeeTableRecords([$this->sent]);

    $table->resetTableFilters()
        ->selectTableRecords([$this->unsent->id])
        ->callAction(TestAction::make('whatsappSendSelected')->table()->bulk(), data: ['template_id' => $this->template->id, 'resend' => false]);

    expect(MessageDelivery::query()->where('event_registration_id', $this->unsent->id)->count())->toBe(1);
    Http::assertSentCount(2);

    // Başvuru tablosu etkinliği yalnızca liste kolonlarıyla yükler; önizleme ve gönderim yine de Zoom bilgisini bulur.
    $listed = EventRegistration::query()
        ->with(['event' => static fn ($events) => $events->select(['id', 'title', 'starts_at', 'ends_at'])])
        ->findOrFail($this->sent->id);
    expect(WhatsAppActions::previewFor($listed, $this->template))->toContain('zoom.us');
})->group('TG-APP-17', 'TG-APP-18', 'TG-SEC-14');

test('genel Başvurular listesi de WhatsApp durumunu gösterir; kayıt tek kez yapılır', function (): void {
    $this->get(EventRegistrationResource::getUrl('index'))->assertOk()->assertSee('data-test="whatsapp-durumu"', escape: false);

    Livewire::test(ListEventRegistrations::class)
        ->assertTableColumnExists('whatsapp_status')
        ->assertCanSeeTableRecords([$this->sent, $this->unsent]);

    $extensions = app(EventPanelExtensions::class);
    WhatsAppEventPanel::register($extensions);

    expect($extensions->registrationColumnsFor())->toHaveCount(2)
        ->and($extensions->registrationBulkActionsFor())->toHaveCount(1)
        ->and($extensions->relationManagers())->toBe([MessageDeliveriesRelationManager::class]);
})->group('TG-APP-17');
