<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Filament\Auth\Login;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
});

test('giriş ve çıkış kullanıcı, zaman ve son giriş bilgisiyle kaydedilir', function (): void {
    $this->freezeSecond();
    $editor = User::factory()->editor()->create(['email' => 'editor@ornek.test', 'password' => 'dogru-parola-12345']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'editor@ornek.test', 'password' => 'dogru-parola-12345'])
        ->call('authenticate');

    $this->post('/panel/logout')->assertRedirect();

    $logs = AuditLog::query()->whereIn('action', [AuditAction::Login, AuditAction::Logout])->orderBy('id')->get();

    expect($logs->map(fn (AuditLog $log): array => [$log->action, $log->user_id, $log->user_name])->all())
        ->toBe([[AuditAction::Login, $editor->id, $editor->name], [AuditAction::Logout, $editor->id, $editor->name]])
        ->and($logs->first()?->created_at?->equalTo(Carbon::now()))->toBeTrue()
        ->and($editor->refresh()->last_login_at?->equalTo(Carbon::now()))->toBeTrue()
        // last_login_at ve remember_token değişikliği "düzenleme" kaydı üretmez.
        ->and(AuditLog::query()->where('action', AuditAction::Update)->count())->toBe(0);
})->group('TG-SEC-06');

test('Denetim Kaydı salt okunurdur ve kullanıcıya, işleme, tarihe göre süzülür', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Yönetici']);
    $editor = User::factory()->editor()->create(['name' => 'Editör']);
    $logger = app(AuditLogger::class);

    $this->travelTo(Carbon::parse('2026-11-20 10:00', 'Europe/Istanbul'));
    $old = $logger->log(AuditAction::Login, user: $editor);
    $this->travelTo(Carbon::parse('2026-11-23 23:30', 'Europe/Istanbul'));
    $editorLogin = $logger->log(AuditAction::Login, user: $editor);
    $failed = $logger->log(AuditAction::LoginFailed, summary: ['reason' => 'unknown_account']);
    $adminLogin = $logger->log(AuditAction::Login, user: $admin);
    $this->travelBack();

    $this->actingAs($admin);

    Livewire::test(ListAuditLogs::class)
        ->assertCanSeeTableRecords([$old, $editorLogin, $failed, $adminLogin])
        ->filterTable('user_id', $editor->id)
        ->assertCanSeeTableRecords([$old, $editorLogin])
        ->assertCanNotSeeTableRecords([$failed, $adminLogin]);

    Livewire::test(ListAuditLogs::class)
        ->filterTable('action', [AuditAction::LoginFailed->value])
        ->assertCanSeeTableRecords([$failed])
        ->assertCanNotSeeTableRecords([$old, $editorLogin, $adminLogin])
        ->assertSee('kayıtlı olmayan e-posta');

    // 23:30 İstanbul = 20:30 UTC: gösterim gününe göre süzülür.
    Livewire::test(ListAuditLogs::class)
        ->filterTable('created_at', ['from' => '2026-11-23', 'until' => '2026-11-23'])
        ->assertCanSeeTableRecords([$editorLogin, $failed, $adminLogin])
        ->assertCanNotSeeTableRecords([$old]);

    Livewire::test(ListAuditLogs::class)
        ->assertActionExists(TestAction::make('view')->table($old))
        ->assertActionDoesNotExist(TestAction::make('edit')->table($old))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($old));

    expect(AuditLogResource::canCreate())->toBeFalse()
        ->and($admin->can('update', $old))->toBeFalse()
        ->and($admin->can('delete', $old))->toBeFalse();
})->group('TG-SEC-06');
