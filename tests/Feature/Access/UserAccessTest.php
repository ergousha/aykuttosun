<?php

declare(strict_types=1);

use App\Domain\Access\RoleName;
use App\Filament\NavigationGroup;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentUserSeeder;
use Database\Seeders\Modules\SiteShellSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\Models\TestArticle;
use Tests\Support\Policies\TestArticlePolicy;

test('roller migration ile gelir', function (): void {
    expect(Role::query()->orderBy('id')->pluck('label', 'name')->all())->toBe(['editor' => 'Editör', 'admin' => 'Yönetici'])
        ->and(Role::query()->named(RoleName::Admin)->value('id'))->toBe(Role::idFor(RoleName::Admin));
});

test('rol yardımcıları', function (): void {
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();
    $none = User::factory()->create();

    expect($admin->isAdmin())->toBeTrue()
        ->and($admin->isEditor())->toBeFalse()
        ->and($admin->roleName())->toBe(RoleName::Admin)
        ->and($editor->isEditor())->toBeTrue()
        ->and($editor->hasRole(RoleName::Admin))->toBeFalse()
        ->and($none->roleName())->toBeNull()
        ->and($none->canManageContent())->toBeFalse()
        ->and(Role::query()->named(RoleName::Editor)->firstOrFail()->users->pluck('id')->all())->toBe([$editor->id]);
});

test('panele yalnızca etkin ve rolü olan kullanıcı girer', function (User $user, int $status): void {
    $this->actingAs($user)->get('/panel')->assertStatus($status);
})->with([
    'etkin yönetici' => fn (): User => User::factory()->admin()->create(),
    'etkin editör' => fn (): User => User::factory()->editor()->create(),
])->with([200])->group('TG-SEC-01');

test('rolsüz veya pasif kullanıcı panele giremez', function (User $user): void {
    $this->actingAs($user)->get('/panel')->assertForbidden();
})->with([
    'rolsüz' => fn (): User => User::factory()->create(),
    'pasif' => fn (): User => User::factory()->admin()->inactive()->create(),
])->group('TG-SEC-01');

test('içerik policy tabanı: editör ve admin yönetir, kalıcı silme yalnızca admin', function (): void {
    Gate::policy(TestArticle::class, TestArticlePolicy::class);

    $article = TestArticle::query()->create(['title' => 'Başlık']);
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->editor()->inactive()->create();

    foreach (['view', 'update', 'delete', 'restore'] as $ability) {
        expect($editor->can($ability, $article))->toBeTrue()
            ->and($inactive->can($ability, $article))->toBeFalse();
    }

    foreach (['viewAny', 'create', 'reorder', 'deleteAny', 'restoreAny'] as $ability) {
        expect($editor->can($ability, TestArticle::class))->toBeTrue();
    }

    expect($editor->can('forceDelete', $article))->toBeFalse()
        ->and($editor->can('forceDeleteAny', TestArticle::class))->toBeFalse()
        ->and($admin->can('forceDelete', $article))->toBeTrue()
        ->and($admin->can('forceDeleteAny', TestArticle::class))->toBeTrue();
});

test('veritabanı tohumu rolleri, ayarları ve sahte yerel kullanıcıları kurar; tekrar çalıştırılabilir', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->where('email', DevelopmentUserSeeder::USERS['admin']['email'])->firstOrFail();
    $editor = User::query()->where('email', DevelopmentUserSeeder::USERS['editor']['email'])->firstOrFail();

    expect($admin->isAdmin())->toBeTrue()
        ->and($editor->isEditor())->toBeTrue()
        ->and(Hash::check(DevelopmentUserSeeder::USERS['admin']['password'], $admin->password))->toBeTrue()
        ->and(User::query()->count())->toBe(2)
        ->and(settings('site.name'))->toBe('Aykut Tosun')
        ->and(DatabaseSeeder::moduleSeeders())->toContain(SiteShellSeeder::class);
});

test('panel menü grupları sırasıyla kayıtlıdır ve tarih gösterimi İstanbul saatidir', function (): void {
    $groups = Filament::getPanel('panel')->getNavigationGroups();

    expect(array_keys($groups))->toBe(array_map(fn (NavigationGroup $group): string => $group->name, NavigationGroup::cases()))
        ->and(FilamentTimezone::get())->toBe('Europe/Istanbul')
        ->and(config('app.timezone'))->toBe('UTC');
});

test('README\'deki sahte yerel yönetici bilgileriyle panele giriş yapılır', function (): void {
    $this->seed(DatabaseSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('panel'));

    Livewire::test(Login::class)
        ->fillForm([
            'email' => DevelopmentUserSeeder::USERS['admin']['email'],
            'password' => DevelopmentUserSeeder::USERS['admin']['password'],
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs(User::query()->where('email', DevelopmentUserSeeder::USERS['admin']['email'])->firstOrFail());
});
