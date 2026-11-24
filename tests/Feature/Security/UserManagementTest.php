<?php

declare(strict_types=1);

use App\Domain\Access\RoleName;
use App\Domain\Audit\AuditAction;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\EditProfile;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
});

test('kullanıcı ve denetim ekranlarını yalnızca Yönetici açar', function (): void {
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();

    foreach (['/panel/users', '/panel/users/create', '/panel/audit-logs'] as $url) {
        $this->actingAs($editor)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk();
    }

    $this->actingAs($editor)->get("/panel/users/{$admin->id}/edit")->assertForbidden();
})->group('TG-APP-01');

// Filament menüyü istek başına bir kez kurar ve panel nesnesinde tutar; her rol ayrı testte denetlenir.
test('editörün menüsünde Kullanıcılar ve Denetim Kaydı yoktur', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get('/panel')
        ->assertOk()->assertSee('Özet')->assertDontSee('Kullanıcılar')->assertDontSee('Denetim Kaydı');
})->group('TG-APP-01');

test('Yöneticinin menüsünde Yönetim grubu altında Kullanıcılar ve Denetim Kaydı vardır', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get('/panel')
        ->assertOk()->assertSeeInOrder(['Özet', 'Yönetim', 'Kullanıcılar', 'Denetim Kaydı']);
})->group('TG-APP-01');

test('paneldeki her kaynağın modeli için policy vardır', function (): void {
    $resources = Filament::getPanel('panel')->getResources();

    expect($resources)->toContain(UserResource::class, AuditLogResource::class)
        ->and(Filament::getPanel('panel')->isAuthorizationStrict())->toBeTrue();

    foreach ($resources as $resource) {
        expect(Gate::getPolicyFor($resource::getModel()))->not->toBeNull("{$resource} modelinin policy'si yok");
    }
})->group('TG-APP-01');

test('Yönetici kullanıcı ekler; parola kuralları uygulanır ve ekleme denetime yazılır', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Yeni Editör', 'email' => 'yeni@ornek.test', 'role_id' => Role::idFor(RoleName::Editor), 'password' => 'kisa', 'passwordConfirmation' => 'kisa'])
        ->call('create')
        ->assertHasFormErrors(['password']);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Yeni Editör',
            'email' => 'yeni@ornek.test',
            'role_id' => Role::idFor(RoleName::Editor),
            'is_active' => true,
            'password' => 'yeni-editor-parolasi',
            'passwordConfirmation' => 'yeni-editor-parolasi',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'yeni@ornek.test')->firstOrFail();

    expect($user->isEditor())->toBeTrue()
        ->and(Hash::info($user->password)['algoName'])->toBe('argon2id')
        ->and(AuditLog::query()->where('action', AuditAction::Create)->where('auditable_id', $user->id)->value('user_id'))->toBe($admin->id);
})->group('TG-APP-01', 'TG-SEC-06');

test('rol değişikliği denetim kaydına eski ve yeni rolle yazılır', function (): void {
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $editor->getRouteKey()])
        ->fillForm(['role_id' => Role::idFor(RoleName::Admin)])
        ->call('save')
        ->assertHasNoFormErrors();

    $log = AuditLog::query()->where('action', AuditAction::UserRoleChange)->sole();

    expect($editor->refresh()->isAdmin())->toBeTrue()
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->auditable_id)->toBe($editor->id)
        ->and($log->summary)->toBe(['fields' => ['role_id'], 'role' => ['from' => 'editor', 'to' => 'admin']]);
})->group('TG-APP-01', 'TG-SEC-06');

test('Yönetici kendi rolünü değiştiremez ve kendini devre dışı bırakamaz', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->assertFormFieldDisabled('role_id')
        ->assertFormFieldDisabled('is_active')
        ->fillForm(['name' => 'Yeni Ad', 'role_id' => Role::idFor(RoleName::Editor), 'is_active' => false])
        ->call('save');

    $admin->refresh();

    expect($admin->name)->toBe('Yeni Ad')
        ->and($admin->isAdmin())->toBeTrue()
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->can('deactivate', $admin))->toBeFalse()
        ->and($admin->can('changeRole', $admin))->toBeFalse();

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('deactivate')->table($admin));
})->group('TG-APP-01');

test('Yönetici kullanıcıyı devre dışı bırakır ve yeniden etkinleştirir; kullanıcılar silinmez', function (): void {
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();
    $this->actingAs($admin);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$admin, $editor])
        ->callAction(TestAction::make('deactivate')->table($editor));

    expect($editor->refresh()->is_active)->toBeFalse()
        ->and($editor->canAccessPanel(Filament::getPanel('panel')))->toBeFalse()
        ->and(AuditLog::query()->where('auditable_id', $editor->id)->where('action', AuditAction::Update)->latest('id')->value('summary'))
        ->toBe(['fields' => ['is_active']]);

    Livewire::test(ListUsers::class)->callAction(TestAction::make('activate')->table($editor));
    expect($editor->refresh()->is_active)->toBeTrue()
        ->and($admin->can('delete', $editor))->toBeFalse()
        ->and($admin->can('deleteAny', User::class))->toBeFalse();
})->group('TG-APP-01', 'TG-SEC-06');

test('Yönetici kullanıcıya parola sıfırlama bağlantısı gönderir', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();
    $this->actingAs($admin);

    Livewire::test(ListUsers::class)->callAction(TestAction::make('sendPasswordResetLink')->table($editor));

    Notification::assertSentTo($editor, ResetPasswordNotification::class);
})->group('TG-APP-01', 'TG-SEC-03');

test('editörün profil sayfası vardır; ad ve parola değiştirebilir', function (): void {
    $editor = User::factory()->editor()->create(['password' => 'eski-guvenli-parola']);

    $this->actingAs($editor)->get('/panel/profile')->assertOk()->assertSee('Doğrulama uygulaması');

    Livewire::test(EditProfile::class)
        ->fillForm(['name' => 'Editör Yeni Ad', 'password' => 'yeni-guvenli-parola', 'passwordConfirmation' => 'yeni-guvenli-parola', 'currentPassword' => 'eski-guvenli-parola'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($editor->refresh()->name)->toBe('Editör Yeni Ad')
        ->and(Hash::check('yeni-guvenli-parola', $editor->password))->toBeTrue();
})->group('TG-APP-01', 'TG-SEC-01');
