<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Settings\Settings;
use App\Domain\Zoom\ZoomJoinWindow;
use App\Domain\Zoom\ZoomSettings;
use App\Exceptions\ZoomException;
use App\Filament\NavigationGroup;
use App\Models\User;
use App\Support\Zoom\ZoomClient;
use App\Support\Zoom\ZoomConfig;
use App\Support\Zoom\ZoomOAuthTokenProvider;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Site › Zoom Ayarları (#66, TG-APP-01, TG-SEC-06, TG-CFG-09).
 *
 * Yalnızca etkin Admin erişebilir. Server-to-Server OAuth ve Meeting SDK gizli bilgileri
 * `settings` tablosunda şifreli (is_encrypted = true) saklanır; kayıtlı gizli değerler HTML/Livewire
 * çıktısına geri gönderilmez ve denetim kaydına yalnızca anahtar adları yazılır (TG-SEC-13).
 *
 * @property-read Schema $form
 */
class ZoomSettingsPage extends Page
{
    /** Gizli olmayan form alanı → ayar anahtarı. */
    public const array PLAIN_FIELDS = [
        'enabled' => ZoomSettings::ENABLED,
        'host_user_id' => ZoomSettings::HOST_USER_ID,
        'join_window_minutes' => ZoomSettings::JOIN_WINDOW_MINUTES,
    ];

    /** Şifreli saklanan gizli form alanı → [ayar anahtarı, config yedeği]. */
    public const array SECRET_FIELDS = [
        'account_id' => [ZoomSettings::ACCOUNT_ID, 'services.zoom.account_id'],
        'client_id' => [ZoomSettings::CLIENT_ID, 'services.zoom.client_id'],
        'client_secret' => [ZoomSettings::CLIENT_SECRET, 'services.zoom.client_secret'],
        'sdk_client_id' => [ZoomSettings::SDK_CLIENT_ID, 'services.zoom.sdk_client_id'],
        'sdk_client_secret' => [ZoomSettings::SDK_CLIENT_SECRET, 'services.zoom.sdk_client_secret'],
        'webhook_secret_token' => [ZoomSettings::WEBHOOK_SECRET_TOKEN, 'services.zoom.webhook_secret_token'],
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Site;

    #[\Override]
    protected static ?int $navigationSort = 45;

    #[\Override]
    protected static ?string $navigationLabel = 'Zoom Ayarları';

    #[\Override]
    protected static ?string $title = 'Zoom Ayarları';

    #[\Override]
    protected static ?string $slug = 'zoom-ayarlari';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isAdmin();
    }

    public function mount(): void
    {
        $config = app(ZoomConfig::class);

        $this->form->fill([
            'enabled' => $config->isEnabled(),
            'host_user_id' => $config->hostUserId(),
            'join_window_minutes' => $config->joinWindowMinutes(),
            'account_id' => '',
            'client_id' => '',
            'client_secret' => '',
            'sdk_client_id' => '',
            'sdk_client_secret' => '',
            'webhook_url' => $config->webhookUrl(),
            'webhook_secret_token' => '',
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Genel')
                    ->description('Zoom API entegrasyonu etkinleştirildiğinde yeni Zoom etkinlikleri site içi gömülü oda kipiyle oluşturulabilir.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Zoom API ve site içi gömülü oda etkin')
                            ->helperText('Kapalıyken yeni etkinlikler varsayılan olarak elle paylaşılan bağlantı kipinde açılır.')
                            ->extraAttributes(['data-test' => 'zoom-ayar-etkin']),
                        TextInput::make('join_window_minutes')
                            ->label('Katıl butonu açılış penceresi (dakika)')
                            ->numeric()
                            ->minValue(ZoomJoinWindow::MIN_MINUTES)
                            ->maxValue(ZoomJoinWindow::MAX_MINUTES)
                            ->required()
                            ->helperText('Onaylı üyeler etkinlik başlangıcından kaç dakika önce "Katıl" butonunu görebilsin (varsayılan: 15).')
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-pencere']),
                    ]),
                Section::make('Server-to-Server OAuth')
                    ->description('Toplantı oluşturma ve JIT katılımcı kaydı için Zoom Marketplace Server-to-Server OAuth bilgileri. Veritabanında şifreli saklanır.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('account_id')
                            ->label('Account ID')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->placeholder($this->secretPlaceholder('account_id'))
                            ->helperText($this->secretHelperText('account_id'))
                            ->hintAction($this->clearSecretAction('account_id'))
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-account-id']),
                        TextInput::make('host_user_id')
                            ->label('Toplantı sahibi (Host User ID / e-posta)')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('me')
                            ->helperText('Toplantıların açılacağı Zoom Pro kullanıcısı; varsayılan "me".')
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-host-user-id']),
                        TextInput::make('client_id')
                            ->label('OAuth Client ID')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->placeholder($this->secretPlaceholder('client_id'))
                            ->helperText($this->secretHelperText('client_id'))
                            ->hintAction($this->clearSecretAction('client_id'))
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-client-id']),
                        TextInput::make('client_secret')
                            ->label('OAuth Client Secret')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->placeholder($this->secretPlaceholder('client_secret'))
                            ->helperText($this->secretHelperText('client_secret'))
                            ->hintAction($this->clearSecretAction('client_secret'))
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-client-secret']),
                    ]),
                Section::make('Meeting SDK (Site İçi Gömülü Oda)')
                    ->description('Tarayıcı içinde Zoom Meeting SDK oturumu imzalamak için General App / Meeting SDK anahtarları. Veritabanında şifreli saklanır.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('sdk_client_id')
                            ->label('SDK Client ID')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->placeholder($this->secretPlaceholder('sdk_client_id'))
                            ->helperText($this->secretHelperText('sdk_client_id'))
                            ->hintAction($this->clearSecretAction('sdk_client_id'))
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-sdk-client-id']),
                        TextInput::make('sdk_client_secret')
                            ->label('SDK Client Secret')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->placeholder($this->secretPlaceholder('sdk_client_secret'))
                            ->helperText($this->secretHelperText('sdk_client_secret'))
                            ->hintAction($this->clearSecretAction('sdk_client_secret'))
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-sdk-client-secret']),
                    ]),
                Section::make('Webhook (Canlı Katılım Takibi)')
                    ->description('Zoom Marketplace Event Subscriptions ekranına aşağıdaki adresi girin ve Secret Token bilgisini kaydedin. Katılımcı odaya girip çıktığında paneldeki canlı katılım durumu otomatik güncellenir.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('webhook_url')
                            ->label('Webhook adresi (salt okunur)')
                            ->readOnly()
                            ->dehydrated(false)
                            ->copyable(copyMessage: 'Webhook adresi kopyalandı')
                            ->helperText('Zoom Event Notification Endpoint URL alanına yapıştırın (olaylar: participant_joined, participant_left, meeting.ended).')
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-webhook-url']),
                        TextInput::make('webhook_secret_token')
                            ->label('Webhook Secret Token')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->placeholder($this->secretPlaceholder('webhook_secret_token'))
                            ->helperText($this->secretHelperText('webhook_secret_token'))
                            ->hintAction($this->clearSecretAction('webhook_secret_token'))
                            ->extraInputAttributes(['data-test' => 'zoom-ayar-webhook-secret']),
                    ]),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('testConnection')
                ->label('Bağlantıyı Test Et')
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->extraAttributes(['data-test' => 'zoom-baglanti-test'])
                ->authorize(static fn (): bool => static::canAccess())
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $account = app(ZoomClient::class)->testConnection();
                        $identity = $account['email'] ?? $account['display_name'] ?? $account['id'] ?? 'Zoom hesabı';

                        Notification::make()
                            ->success()
                            ->title('Zoom bağlantısı başarılı')
                            ->body("Doğrulanan toplantı sahibi: {$identity}")
                            ->send();
                    } catch (ZoomException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Zoom bağlantısı başarısız')
                            ->body($exception->getMessage())
                            ->send();
                    }
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Kaydet')
                            ->submit('save')
                            ->keyBindings(['mod+s'])
                            ->extraAttributes(['data-test' => 'zoom-ayar-kaydet']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();
        $settings = app(Settings::class);
        $config = app(ZoomConfig::class);
        $currentPlain = [
            'enabled' => $config->isEnabled(),
            'host_user_id' => $config->hostUserId(),
            'join_window_minutes' => $config->joinWindowMinutes(),
        ];
        $changed = [];
        $oauthChanged = false;

        foreach (self::PLAIN_FIELDS as $field => $key) {
            $value = $state[$field] ?? null;
            $value = match ($field) {
                'enabled' => (bool) $value,
                'join_window_minutes' => ZoomJoinWindow::clampMinutes(is_numeric($value) ? (int) $value : ZoomJoinWindow::DEFAULT_MINUTES),
                'host_user_id' => is_string($value) && trim($value) !== '' ? trim($value) : 'me',
            };

            if ($currentPlain[$field] !== $value) {
                $settings->set($key, $value, encrypted: false);
                $changed[] = $key;
            }
        }

        foreach (self::SECRET_FIELDS as $field => [$key]) {
            $raw = $state[$field] ?? null;
            $value = is_string($raw) ? trim($raw) : '';

            if ($value === '') {
                continue;
            }

            $settings->set($key, $value, encrypted: true);
            $changed[] = $key;

            if (in_array($field, ['account_id', 'client_id', 'client_secret'], true)) {
                $oauthChanged = true;
            }
        }

        if ($oauthChanged) {
            app(ZoomOAuthTokenProvider::class)->forget();
        }

        if ($changed !== []) {
            app(AuditLogger::class)->log(AuditAction::Update, summary: ['settings' => $changed]);
        }

        // Gizli alanları formda tekrar boşalt (HTML/Livewire anlık görüntüsünde gizli değer kalmasın).
        $this->mount();

        Notification::make()->success()->title('Zoom ayarları kaydedildi')->send();
    }

    private function clearSecretAction(string $field): Action
    {
        [$settingKey, $configKey] = self::SECRET_FIELDS[$field];

        return Action::make('clear_'.$field)
            ->label('Temizle')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Veritabanındaki gizli kayıt silinsin mi?')
            ->modalDescription('Bu alan veritabanından silinir; varsa .env yedeği kullanılmaya başlar.')
            ->visible(static fn (): bool => app(ZoomConfig::class)->secretSource($settingKey, $configKey) === 'db')
            ->action(function () use ($field, $settingKey): void {
                abort_unless(static::canAccess(), 403);

                app(Settings::class)->forget($settingKey);

                if (in_array($field, ['account_id', 'client_id', 'client_secret'], true)) {
                    app(ZoomOAuthTokenProvider::class)->forget();
                }

                app(AuditLogger::class)->log(AuditAction::Update, summary: ['cleared_settings' => [$settingKey]]);
                $this->mount();

                Notification::make()->success()->title('Veritabanı kaydı temizlendi')->send();
            });
    }

    private function secretPlaceholder(string $field): string
    {
        [$settingKey, $configKey] = self::SECRET_FIELDS[$field];

        return match (app(ZoomConfig::class)->secretSource($settingKey, $configKey)) {
            'db' => 'Şifreli kayıtlı (değiştirmek için yeni değer girin)',
            'env' => '.env yedeği etkin (panelden ezmek için değer girin)',
            default => '',
        };
    }

    private function secretHelperText(string $field): string
    {
        [$settingKey, $configKey] = self::SECRET_FIELDS[$field];

        return match (app(ZoomConfig::class)->secretSource($settingKey, $configKey)) {
            'db' => 'Durum: Veritabanında şifreli kayıtlı. Mevcut değeri korumak için boş bırakın.',
            'env' => 'Durum: .env üzerinden yapılandırılmış (yedek).',
            default => 'Durum: Tanımlı değil.',
        };
    }
}
