<?php

declare(strict_types=1);

use App\Domain\Events\EventSettings;
use App\Domain\Settings\Settings;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Site\MenuLocation;
use App\Filament\Pages\Backups;
use App\Filament\Pages\EventSettingsPage;
use App\Filament\Pages\SiteSettings;
use App\Filament\Pages\Trash;
use App\Filament\Pages\WhatsAppSettingsPage;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\ConsentTexts\Pages\CreateConsentText;
use App\Filament\Resources\ContactChannels\Pages\CreateContactChannel;
use App\Filament\Resources\ContactChannels\Pages\EditContactChannel;
use App\Filament\Resources\ContactChannels\Pages\ListContactChannels;
use App\Filament\Resources\EventRegistrations\Pages\ListEventRegistrations;
use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Filament\Resources\Menus\Pages\ListMenus;
use App\Filament\Resources\MessageTemplates\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\EditMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\ListMessageTemplates;
use App\Filament\Resources\Participants\Pages\ListParticipants;
use App\Filament\Resources\Participants\Pages\ViewParticipant;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\ContactChannel;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Menu;
use App\Models\MessageTemplate;
use App\Models\Participant;
use App\Models\User;
use App\Support\Backups\BackupDownloads;
use App\Support\Trash\TrashBin;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

test('editör yalnızca Admin erişimli tüm URL adreslerinden 403 alır', function (): void {
    $editor = User::factory()->editor()->create();
    $targetUser = User::factory()->editor()->create();
    $menu = Menu::query()->create(['location' => MenuLocation::Header, 'name' => 'Yetki Testi']);
    $channel = ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Phone, 'label' => 'Tel']);
    $template = MessageTemplate::factory()->create();
    $backupUrl = URL::temporarySignedRoute(
        BackupDownloads::ROUTE,
        now()->addMinutes(10),
        ['yedek' => 'aykuttosun-yedek-2026-11-26-100000'],
        absolute: false,
    );

    $urls = [
        '/panel/users',
        '/panel/users/create',
        "/panel/users/{$targetUser->id}/edit",
        '/panel/audit-logs',
        '/panel/menuler',
        '/panel/menuler/create',
        "/panel/menuler/{$menu->id}/edit",
        '/panel/iletisim-kanallari',
        '/panel/iletisim-kanallari/create',
        "/panel/iletisim-kanallari/{$channel->id}/edit",
        '/panel/ayarlar',
        '/panel/whatsapp-ayarlari',
        '/panel/yedekler',
        $backupUrl,
        '/panel/onay-metinleri/create',
        '/panel/mesaj-sablonlari/create',
        "/panel/mesaj-sablonlari/{$template->id}/edit",
    ];

    foreach ($urls as $url) {
        $this->actingAs($editor)->get($url)->assertForbidden();
    }
})->group('TG-TST-10', 'TG-APP-01');

test('editör yalnızca Admin erişimli Livewire sayfalarını ve kaynaklarını doğrudan çağırdığında 403 alır', function (): void {
    $editor = User::factory()->editor()->create();
    $targetUser = User::factory()->editor()->create();
    $menu = Menu::query()->create(['location' => MenuLocation::Header, 'name' => 'Yetki Testi']);
    $channel = ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Phone, 'label' => 'Tel']);
    $template = MessageTemplate::factory()->create();

    $this->actingAs($editor);

    Livewire::test(ListUsers::class)->assertForbidden();
    Livewire::test(CreateUser::class)->assertForbidden();
    Livewire::test(EditUser::class, ['record' => $targetUser->getRouteKey()])->assertForbidden();
    Livewire::test(ListAuditLogs::class)->assertForbidden();
    Livewire::test(ListMenus::class)->assertForbidden();
    Livewire::test(CreateMenu::class)->assertForbidden();
    Livewire::test(EditMenu::class, ['record' => $menu->getRouteKey()])->assertForbidden();
    Livewire::test(ListContactChannels::class)->assertForbidden();
    Livewire::test(CreateContactChannel::class)->assertForbidden();
    Livewire::test(EditContactChannel::class, ['record' => $channel->getRouteKey()])->assertForbidden();
    Livewire::test(SiteSettings::class)->assertForbidden();
    Livewire::test(WhatsAppSettingsPage::class)->assertForbidden();
    Livewire::test(Backups::class)->assertForbidden();
    Livewire::test(CreateConsentText::class)->assertForbidden();
    Livewire::test(CreateMessageTemplate::class)->assertForbidden();
    Livewire::test(EditMessageTemplate::class, ['record' => $template->getRouteKey()])->assertForbidden();

    Livewire::test(ListMessageTemplates::class)
        ->assertOk()
        ->assertTableActionHidden('delete', $template);
})->group('TG-TST-10', 'TG-APP-01');

test('editör katılımcı dışa aktarma, silme ve başvuru silme işlemlerini Livewire üzerinden tetikleyemez', function (): void {
    $editor = User::factory()->editor()->create();
    $registration = EventRegistration::factory()->create();
    $participant = $registration->participant;
    assert($participant instanceof Participant);

    $this->actingAs($editor);

    Livewire::test(ViewParticipant::class, ['record' => $participant->getRouteKey()])
        ->assertOk()
        ->assertActionHidden('verisini-disari-aktar')
        ->assertActionHidden('verisini-sil');

    Livewire::test(ListParticipants::class)
        ->assertOk()
        ->assertTableActionHidden('verisini-disari-aktar', $participant)
        ->assertTableActionHidden('verisini-sil', $participant);

    Livewire::test(ListEventRegistrations::class)
        ->assertOk()
        ->assertTableActionHidden('delete', $registration)
        ->assertTableBulkActionHidden('delete');

    expect($participant->fresh()->isAnonymized())->toBeFalse()
        ->and(EventRegistration::query()->find($registration->id))->not->toBeNull();
})->group('TG-TST-10', 'TG-APP-01', 'TG-SEC-14', 'TG-SEC-15');

test('editör çöp kutusunda saklama süresi ve kalıcı silme eylemlerini doğrudan çağırınca reddedilir', function (): void {
    $editor = User::factory()->editor()->create();
    $event = Event::factory()->create();
    $event->delete();
    $key = 'etkinlik:'.$event->id;
    $originalDays = app(TrashBin::class)->retentionDays();

    $this->actingAs($editor);

    Livewire::test(Trash::class)
        ->assertOk()
        ->assertActionHidden('retention')
        ->assertTableActionHidden('forceDelete', $key)
        ->assertTableBulkActionHidden('forceDeleteSelected')
        ->call('mountAction', 'retention', ['days' => 5])
        ->assertNoRedirect()
        ->call('callMountedAction')
        ->assertNoRedirect()
        ->call('mountAction', 'forceDelete', ['recordKey' => $key])
        ->assertNoRedirect();

    expect(Event::withTrashed()->find($event->id))->not->toBeNull()
        ->and(app(TrashBin::class)->retentionDays())->toBe($originalDays);
})->group('TG-TST-10', 'TG-APP-01', 'TG-DB-10');

test('editör etkinlik ayarlarındaki yalnızca Admin alanlarını değiştiremez', function (): void {
    $editor = User::factory()->editor()->create();
    $settings = app(Settings::class);
    $settings->set(EventSettings::PRIVACY_PAGE_SLUG, 'aydinlatma-metni');
    $settings->set(EventSettings::ANONYMIZE_AFTER_MONTHS, 12);

    $this->actingAs($editor);

    Livewire::test(EventSettingsPage::class)
        ->set('data.privacy_page_slug', 'hakkimizda')
        ->set('data.anonymize_after_months', 99)
        ->call('save');

    expect($settings->get(EventSettings::PRIVACY_PAGE_SLUG))->toBe('aydinlatma-metni')
        ->and($settings->get(EventSettings::ANONYMIZE_AFTER_MONTHS))->toBe(12);
})->group('TG-TST-10', 'TG-APP-01', 'TG-SEC-15');
