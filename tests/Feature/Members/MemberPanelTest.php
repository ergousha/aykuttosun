<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Filament\Resources\AuditLogs\AuditLogPresenter;
use App\Filament\Resources\BlockedEmails\Pages\CreateBlockedEmail;
use App\Filament\Resources\BlockedEmails\Pages\ListBlockedEmails;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Widgets\SiteMembersTableWidget;
use App\Models\AuditLog;
use App\Models\BlockedEmail;
use App\Models\Member;
use App\Models\User;
use App\Support\Members\MemberDataExport;
use Database\Seeders\Modules\EtkinlikSeeder;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

test('Etkinlikler > Üyeler: Editör ve Admin görür/engeller; KVKK dışa aktarma ve anonimleştirme yalnızca Admin', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $member = Member::factory()->withMfa()->create([
        'full_name' => 'Zeynep Kaya',
        'email' => 'zeynep@ornek.test',
        'city' => 'Bursa',
    ]);

    // Editör görebilir ama dışa aktarma ve anonimleştirme butonlarını göremez
    $this->actingAs($editor);
    $this->get('/panel/uyeler')->assertOk()->assertSee('Zeynep Kaya');

    Livewire::test(ViewMember::class, ['record' => $member->getRouteKey()])
        ->assertOk()
        ->assertActionVisible('uye-engelle')
        ->assertActionHidden('verisini-disari-aktar')
        ->assertActionHidden('verisini-sil');

    // Editör üyeyi engelleyebilir (audit_logs ve blocked_emails yazılır)
    Livewire::test(ViewMember::class, ['record' => $member->getRouteKey()])
        ->callAction('uye-engelle', ['reason' => 'Kural ihlali', 'block_email' => true])
        ->assertHasNoActionErrors();

    expect($member->fresh()->isBlocked())->toBeTrue()
        ->and($member->fresh()->block_reason)->toBe('Kural ihlali')
        ->and(BlockedEmail::isBlocked('zeynep@ornek.test'))->toBeTrue();

    $blockLog = AuditLog::query()->where('auditable_type', Member::class)->where('auditable_id', $member->id)->latest('id')->firstOrFail();
    expect(AuditLogPresenter::target($blockLog))->toBe('Üye #'.$member->id);

    // Yeniden etkinleştirme
    Livewire::test(ViewMember::class, ['record' => $member->getRouteKey()])
        ->callAction('uye-engeli-kaldir')
        ->assertHasNoActionErrors();

    expect($member->fresh()->canSignIn())->toBeTrue()
        ->and(BlockedEmail::isBlocked('zeynep@ornek.test'))->toBeFalse();

    // Admin KVKK JSON dışa aktarma ve anonimleştirme yapabilir
    $this->actingAs($admin);

    $exportJson = app(MemberDataExport::class)->json($member->fresh());
    expect($exportJson)->toContain('Zeynep Kaya')
        ->toContain('zeynep@ornek.test')
        ->not->toContain('mfa_secret')
        ->not->toContain('password');

    Livewire::test(ViewMember::class, ['record' => $member->getRouteKey()])
        ->assertActionVisible('verisini-disari-aktar')
        ->assertActionVisible('verisini-sil')
        ->callAction('verisini-disari-aktar')
        ->assertFileDownloaded();

    expect(AuditLog::query()->where('action', AuditAction::Export)->where('auditable_type', Member::class)->where('auditable_id', $member->id)->exists())->toBeTrue();

    Livewire::test(ViewMember::class, ['record' => $member->getRouteKey()])
        ->callAction('verisini-sil');

    expect($member->fresh()->isAnonymized())->toBeTrue()
        ->and(AuditLog::query()->where('action', AuditAction::Anonymize)->where('auditable_type', Member::class)->where('auditable_id', $member->id)->exists())->toBeTrue();
})->group('TG-APP-01', 'TG-SEC-06', 'TG-SEC-15');

test('Etkinlikler > Engellenen E-postalar: küçük harfe normalleştirilir, mükerrer reddedilir ve denetim kaydı yazılır', function (): void {
    $editor = User::factory()->editor()->create();
    $this->actingAs($editor);

    $this->get('/panel/engellenen-epostalar')->assertOk();

    Livewire::test(CreateBlockedEmail::class)
        ->fillForm([
            'email' => '  Yasakli@Ornek.TEST  ',
            'reason' => 'Spam kayıt denemesi',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $record = BlockedEmail::query()->where('email', 'yasakli@ornek.test')->sole();
    expect($record->blocked_by)->toBe($editor->id)
        ->and($record->reason)->toBe('Spam kayıt denemesi');

    $log = AuditLog::query()->where('auditable_type', BlockedEmail::class)->where('auditable_id', $record->id)->firstOrFail();
    expect(AuditLogPresenter::target($log))->toBe('Engellenen e-posta #'.$record->id);

    // Mükerrer e-posta reddedilir
    Livewire::test(CreateBlockedEmail::class)
        ->fillForm(['email' => 'yasakli@ornek.test'])
        ->call('create')
        ->assertHasFormErrors(['email']);

    Livewire::test(ListBlockedEmails::class)
        ->assertCanSeeTableRecords([$record]);
})->group('TG-APP-01', 'TG-SEC-06');

test('Yönetim > Kullanıcılar ekranında normal site üyeleri de listelenir', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Panel Yöneticisi']);
    $editor = User::factory()->editor()->create(['name' => 'Panel Editörü']);
    $member = Member::factory()->create([
        'full_name' => 'Normal Site Üyesi',
        'email' => 'normal.uye@ornek.test',
    ]);

    // Admin /panel/users sayfasında hem panel kullanıcılarını hem site üyelerini görür
    $this->actingAs($admin);

    $this->get('/panel/users')
        ->assertOk()
        ->assertSee('Panel Yöneticisi')
        ->assertSee('Site Üyeleri')
        ->assertSee('Normal Site Üyesi')
        ->assertSee('normal.uye@ornek.test');

    Livewire::test(SiteMembersTableWidget::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$member])
        ->callAction(TestAction::make('uye-engelle')->table($member), ['reason' => 'Test', 'block_email' => false]);

    expect($member->fresh()->isBlocked())->toBeTrue();

    // Editör kullanıcılar sayfasını ve SiteMembersTableWidget'ı göremez
    $this->actingAs($editor);
    expect(SiteMembersTableWidget::canView())->toBeFalse();
    Livewire::test(ListUsers::class)->assertForbidden();

    // Üyeler listesi (Etkinlikler > Üyeler) Editör tarafından hâlâ görüntülenebilir
    Livewire::test(ListMembers::class)->assertOk()->assertCanSeeTableRecords([$member]);
})->group('TG-APP-01', 'TG-SEC-06');

test('KVKK aydınlatma ve onay metni üyelik, e-posta ve site içi Zoom için güncellenmiştir ve WhatsApp içermez', function (): void {
    $bodyText = json_encode(EtkinlikSeeder::defaultPrivacyBody(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

    expect(EtkinlikSeeder::CONSENT_TEXT)
        ->toContain('Site üyeliği')
        ->toContain('e-posta')
        ->toContain('Aydınlatma Metni')
        ->not->toContain('WhatsApp')
        ->and($bodyText)
        ->toContain('site üyeliği')
        ->toContain('e-posta')
        ->toContain('Zoom')
        ->not->toContain('WhatsApp');
})->group('TG-SEC-14', 'TG-SEC-15');
