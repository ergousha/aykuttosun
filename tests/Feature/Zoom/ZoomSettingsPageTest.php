<?php

declare(strict_types=1);

use App\Domain\Settings\Settings;
use App\Domain\Zoom\ZoomSettings;
use App\Filament\NavigationGroup;
use App\Filament\Pages\ZoomSettingsPage;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Zoom\ZoomConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
| Site › Zoom Ayarları (#66, TG-APP-01, TG-SEC-06, TG-CFG-09, TG-TST-06).
*/

test('Admin Zoom ayarlarını şifreli kaydedebilir, mevcut gizli değerler korunur ve denetim kaydına yalnızca anahtarlar yazılır', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    expect(ZoomSettingsPage::getNavigationGroup())->toBe(NavigationGroup::Site);
    $this->get('/panel/zoom-ayarlari')->assertOk()->assertSee('Zoom Ayarları');

    Livewire::test(ZoomSettingsPage::class)
        ->fillForm([
            'enabled' => true,
            'join_window_minutes' => 20,
            'host_user_id' => 'ders@aykuttosun.org',
            'account_id' => 'acc-gizli-001',
            'client_id' => 'cli-gizli-002',
            'client_secret' => 'sec-gizli-003',
            'sdk_client_id' => 'sdk-id-004',
            'sdk_client_secret' => 'sdk-sec-005',
            'webhook_secret_token' => 'webhook-gizli-006',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Zoom ayarları kaydedildi');

    $config = app(ZoomConfig::class);
    expect($config->isEnabled())->toBeTrue()
        ->and($config->joinWindowMinutes())->toBe(20)
        ->and($config->hostUserId())->toBe('ders@aykuttosun.org')
        ->and($config->accountId())->toBe('acc-gizli-001')
        ->and($config->clientId())->toBe('cli-gizli-002')
        ->and($config->clientSecret())->toBe('sec-gizli-003')
        ->and($config->sdkClientId())->toBe('sdk-id-004')
        ->and($config->sdkClientSecret())->toBe('sdk-sec-005')
        ->and($config->webhookSecretToken())->toBe('webhook-gizli-006')
        ->and($config->hasWebhookSecret())->toBeTrue()
        ->and($config->webhookUrl())->toBe(route('zoom.webhook'))
        ->and($config->isFullyConfigured())->toBeTrue();

    // Gizli anahtarlar veritabanında şifreli saklanır (TG-CFG-09).
    foreach (ZoomSettings::ENCRYPTED_KEYS as $key) {
        $row = DB::table('settings')->where('key', $key)->first();
        expect($row)->not->toBeNull()
            ->and((bool) $row->is_encrypted)->toBeTrue()
            ->and((string) $row->value)->not->toContain('gizli')
            ->and((string) $row->value)->not->toContain('sdk-');
    }

    // Denetim kaydında yalnızca anahtar adları vardır; gizli değerler hiç yazılmaz (TG-SEC-06, TG-SEC-13).
    $audit = AuditLog::query()->whereNotNull('summary')->latest('id')->first();
    $auditJson = json_encode($audit?->summary);
    expect($audit?->summary['settings'] ?? [])->toContain(ZoomSettings::ENABLED, ZoomSettings::CLIENT_SECRET, ZoomSettings::SDK_CLIENT_SECRET, ZoomSettings::WEBHOOK_SECRET_TOKEN)
        ->and($auditJson)->not->toContain('sec-gizli-003')
        ->and($auditJson)->not->toContain('sdk-sec-005')
        ->and($auditJson)->not->toContain('webhook-gizli-006');

    // Gizli alanlar boş bırakılarak tekrar kaydedildiğinde eski şifreli değerler silinmez.
    Livewire::test(ZoomSettingsPage::class)
        ->fillForm(['join_window_minutes' => 15])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($config->joinWindowMinutes())->toBe(15)
        ->and($config->clientSecret())->toBe('sec-gizli-003')
        ->and($config->sdkClientSecret())->toBe('sdk-sec-005')
        ->and($config->webhookSecretToken())->toBe('webhook-gizli-006');
})->group('TG-APP-01', 'TG-CFG-09', 'TG-SEC-06');

test('Bağlantıyı Test Et aksiyonu Http::fake() ile OAuth ve host hesabını doğrular', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $settings = app(Settings::class);
    $settings->set(ZoomSettings::ENABLED, true);
    $settings->set(ZoomSettings::ACCOUNT_ID, 'acc-1', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_ID, 'cli-1', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_SECRET, 'sec-1', encrypted: true);
    $settings->set(ZoomSettings::HOST_USER_ID, 'me');

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'fake-token-1', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/users/me' => Http::response([
            'id' => 'host-user-1',
            'email' => 'host@aykuttosun.org',
            'first_name' => 'Aykut',
            'last_name' => 'Tosun',
        ], 200),
    ]);

    Livewire::test(ZoomSettingsPage::class)
        ->callAction('testConnection')
        ->assertNotified('Zoom bağlantısı başarılı');
})->group('TG-APP-01', 'TG-TST-06');

test('Bağlantıyı Test Et aksiyonu OAuth hatasında tehlike bildirimi gösterir', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $settings = app(Settings::class);
    $settings->set(ZoomSettings::ENABLED, true);
    $settings->set(ZoomSettings::ACCOUNT_ID, 'acc-1', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_ID, 'cli-1', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_SECRET, 'sec-1', encrypted: true);
    $settings->set(ZoomSettings::HOST_USER_ID, 'me');

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['reason' => 'Invalid client'], 401),
    ]);

    Livewire::test(ZoomSettingsPage::class)
        ->callAction('testConnection')
        ->assertNotified('Zoom bağlantısı başarısız');
})->group('TG-APP-01', 'TG-TST-06');

test('ZoomConfig veritabanında kayıt yoksa config/services.php (.env) yedeğini okur', function (): void {
    config([
        'services.zoom.enabled' => true,
        'services.zoom.account_id' => 'env-acc',
        'services.zoom.client_id' => 'env-cli',
        'services.zoom.client_secret' => 'env-sec',
        'services.zoom.host_user_id' => 'env@aykuttosun.org',
        'services.zoom.sdk_client_id' => 'env-sdk-id',
        'services.zoom.sdk_client_secret' => 'env-sdk-sec',
        'services.zoom.join_window_minutes' => 12,
    ]);

    $config = app(ZoomConfig::class);

    expect($config->isEnabled())->toBeTrue()
        ->and($config->accountId())->toBe('env-acc')
        ->and($config->hostUserId())->toBe('env@aykuttosun.org')
        ->and($config->joinWindowMinutes())->toBe(12)
        ->and($config->isFullyConfigured())->toBeTrue()
        ->and($config->secretSource(ZoomSettings::ACCOUNT_ID, 'services.zoom.account_id'))->toBe('env');
})->group('TG-CFG-09');

test('Editör Site › Zoom Ayarları sayfasına erişemez', function (): void {
    $editor = User::factory()->editor()->create();
    $this->actingAs($editor);

    $this->get('/panel/zoom-ayarlari')->assertForbidden();
    Livewire::test(ZoomSettingsPage::class)->assertForbidden();
})->group('TG-APP-01', 'TG-SEC-06');

test('yalnızca değiştirilen alanlar veritabanına yazılır ve DB gizli kaydı temizlenince .env yedeğine dönülür', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    config([
        'services.zoom.enabled' => true,
        'services.zoom.account_id' => 'env-acc-fallback',
        'services.zoom.host_user_id' => 'env-host',
        'services.zoom.join_window_minutes' => 15,
    ]);

    // İlk kayıtta yalnızca account_id girilir; enabled / host_user_id / join_window_minutes DB'ye yazılmaz.
    Livewire::test(ZoomSettingsPage::class)
        ->fillForm(['account_id' => 'db-acc-override'])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);
    $config = app(ZoomConfig::class);
    expect($settings->has(ZoomSettings::ENABLED))->toBeFalse()
        ->and($settings->has(ZoomSettings::HOST_USER_ID))->toBeFalse()
        ->and($settings->has(ZoomSettings::JOIN_WINDOW_MINUTES))->toBeFalse()
        ->and($config->accountId())->toBe('db-acc-override');

    // .env kill-switch hâlâ çalışır.
    config(['services.zoom.enabled' => false]);
    expect($config->isEnabled())->toBeFalse();

    // DB gizli kaydı temizlenince .env yedeğine geri dönülür.
    Livewire::test(ZoomSettingsPage::class)
        ->callFormComponentAction('account_id', 'clear_account_id')
        ->assertNotified('Veritabanı kaydı temizlendi');

    expect($config->accountId())->toBe('env-acc-fallback')
        ->and($config->secretSource(ZoomSettings::ACCOUNT_ID, 'services.zoom.account_id'))->toBe('env');
})->group('TG-CFG-09', 'TG-SEC-06');

test('ZoomConfig APP_KEY boşsa güvenli biçimde hata fırlatır', function (): void {
    config(['app.key' => '']);

    expect(static fn (): string => app(ZoomConfig::class)->syntheticEmailKey())
        ->toThrow(RuntimeException::class);
})->group('TG-SEC-09');
