<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Settings\Settings;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Filament\NavigationGroup;
use App\Models\User;
use App\Support\WhatsApp\WhatsAppClient;
use App\Support\WhatsApp\WhatsAppConfig;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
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
 * Site › WhatsApp Ayarları (İG §6 "WhatsApp Business ve Bildirim Ayarları"; TG-CFG-09; docs/kararlar.md K-D2-02).
 * Yalnızca etkin Admin. Gizli değerler (erişim anahtarı, uygulama sırrı, webhook doğrulama anahtarı) şifreli saklanır
 * ve hiçbir zaman geri gösterilmez: alan boş bırakılırsa kayıtlı değer korunur, yalnızca son 4 karakteri görünür.
 * "Bağlantıyı sına" Graph API'den numara bilgisini okur (mesaj göndermez); yerelde taklide gider.
 *
 * @property-read Schema $form
 */
class WhatsAppSettingsPage extends Page
{
    /** Düz alanlar: form alanı → ayar anahtarı. */
    public const array PLAIN_FIELDS = [
        'enabled' => WhatsAppSettings::ENABLED,
        'phone_number_id' => WhatsAppSettings::PHONE_NUMBER_ID,
        'business_account_id' => WhatsAppSettings::BUSINESS_ACCOUNT_ID,
        'api_version' => WhatsAppSettings::API_VERSION,
        'graph_base_url' => WhatsAppSettings::GRAPH_BASE_URL,
        'template_language' => WhatsAppSettings::TEMPLATE_LANGUAGE,
        'rate_per_minute' => WhatsAppSettings::RATE_PER_MINUTE,
        'max_attempts' => WhatsAppSettings::MAX_ATTEMPTS,
        'default_send_offset_minutes' => WhatsAppSettings::DEFAULT_SEND_OFFSET_MINUTES,
    ];

    /** Gizli alanlar: form alanı → [ayar anahtarı, config anahtarı]. */
    public const array SECRET_FIELDS = [
        'access_token' => [WhatsAppSettings::ACCESS_TOKEN, 'access_token'],
        'app_secret' => [WhatsAppSettings::APP_SECRET, 'app_secret'],
        'webhook_verify_token' => [WhatsAppSettings::WEBHOOK_VERIFY_TOKEN, 'webhook_verify_token'],
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleOvalLeftEllipsis;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Site;

    #[\Override]
    protected static ?int $navigationSort = 45;

    #[\Override]
    protected static ?string $navigationLabel = 'WhatsApp Ayarları';

    #[\Override]
    protected static ?string $title = 'WhatsApp Ayarları';

    #[\Override]
    protected static ?string $slug = 'whatsapp-ayarlari';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isAdmin();
    }

    public function mount(): void
    {
        $settings = app(Settings::class);
        $state = [];

        foreach (self::PLAIN_FIELDS as $field => $key) {
            $state[$field] = $settings->get($key, WhatsAppSettings::DEFAULTS[$key] ?? '');
        }

        $state['backoff_seconds'] = implode(', ', array_map(strval(...), $settings->array(WhatsAppSettings::BACKOFF_SECONDS, [60, 300, 900, 3600])));

        foreach (array_keys(self::SECRET_FIELDS) as $field) {
            $state[$field] = '';
        }

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $config = app(WhatsAppConfig::class);

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Gönderim')
                    ->schema([
                        Toggle::make('enabled')
                            ->label('WhatsApp gönderimi açık')
                            ->helperText('Meta şablon mesajlarını ücretlendirir. Açmadan önce güncel ücret tarifesini kontrol edin (TG §12). Kapalıyken hiçbir mesaj gönderilmez; zamanlanmış gönderimler bekler.')
                            ->extraAttributes(['data-test' => 'whatsapp-gonderim-acik']),
                    ]),
                Section::make('WhatsApp Business hesabı')
                    ->description('Meta for Developers › WhatsApp › API Setup ekranındaki değerler.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('phone_number_id')
                            ->label('Telefon numarası kimliği (Phone number ID)')
                            ->maxLength(64)
                            ->regex('/^\d*$/')
                            ->validationMessages(['regex' => 'Yalnızca rakam.']),
                        TextInput::make('business_account_id')
                            ->label('WhatsApp Business hesap kimliği')
                            ->maxLength(64)
                            ->regex('/^\d*$/')
                            ->validationMessages(['regex' => 'Yalnızca rakam.']),
                        ...$this->secretInputs($config),
                        TextEntry::make('webhook_url')
                            ->label('Webhook adresi (Meta\'ya girilecek)')
                            ->state(route('whatsapp.webhook'))
                            ->copyable()
                            ->columnSpanFull(),
                    ]),
                Section::make('Gelişmiş')
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        TextInput::make('api_version')
                            ->label('Graph API sürümü')
                            ->required()
                            ->regex('/^v\d{1,3}\.\d{1,3}$/')
                            ->validationMessages(['regex' => 'Biçim: v23.0']),
                        TextInput::make('graph_base_url')
                            ->label('Graph API adresi')
                            ->url()
                            ->maxLength(191)
                            ->helperText('Üretimde https://graph.facebook.com. Boşsa ortama göre varsayılan; izin listesindeki adreslere istek gider.'),
                        TextInput::make('template_language')
                            ->label('Varsayılan şablon dili')
                            ->required()
                            ->maxLength(15),
                        TextInput::make('rate_per_minute')
                            ->label('Dakikada en çok mesaj')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000)
                            ->required(),
                        TextInput::make('max_attempts')
                            ->label('En çok deneme')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(10)
                            ->required(),
                        TextInput::make('backoff_seconds')
                            ->label('Yeniden deneme beklemeleri (saniye, virgülle)')
                            ->required()
                            ->regex('/^\s*\d+(\s*,\s*\d+)*\s*$/')
                            ->validationMessages(['regex' => 'Ör. 60, 300, 900, 3600']),
                        TextInput::make('default_send_offset_minutes')
                            ->label('Zamanlanmış gönderim: etkinlikten kaç dakika önce (öneri)')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(10080)
                            ->required(),
                    ]),
            ]);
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
                            ->extraAttributes(['data-test' => 'whatsapp-ayar-kaydet']),
                        Action::make('testConnection')
                            ->label('Bağlantıyı sına')
                            ->color('gray')
                            ->icon(Heroicon::OutlinedSignal)
                            ->action(fn () => $this->testConnection())
                            ->extraAttributes(['data-test' => 'whatsapp-baglanti-sina']),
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
        $changed = [];

        foreach (self::PLAIN_FIELDS as $field => $key) {
            $value = $state[$field] ?? null;
            $value = match ($field) {
                'enabled' => (bool) $value,
                'rate_per_minute', 'max_attempts', 'default_send_offset_minutes' => (int) $value,
                default => is_string($value) ? trim($value) : '',
            };

            if (! $settings->has($key) || $settings->get($key) !== $value) {
                $settings->set($key, $value);
                $changed[] = $key;
            }
        }

        $backoff = array_values(array_filter(array_map(intval(...), explode(',', (string) ($state['backoff_seconds'] ?? ''))), static fn (int $seconds): bool => $seconds > 0));

        if ($backoff !== [] && $settings->get(WhatsAppSettings::BACKOFF_SECONDS) !== $backoff) {
            $settings->set(WhatsAppSettings::BACKOFF_SECONDS, $backoff);
            $changed[] = WhatsAppSettings::BACKOFF_SECONDS;
        }

        foreach (self::SECRET_FIELDS as $field => [$key]) {
            $value = trim((string) ($state[$field] ?? ''));

            if ($value !== '') {
                $settings->set($key, $value, encrypted: true);
                $changed[] = $key;
            }
        }

        if ($changed !== []) {
            // Değerler değil yalnızca anahtar adları yazılır (gizli bilgi denetim kaydına girmez).
            app(AuditLogger::class)->log(AuditAction::Update, summary: ['settings' => $changed]);
        }

        $this->mount();

        Notification::make()->success()->title('WhatsApp ayarları kaydedildi')->send();
    }

    public function testConnection(): void
    {
        abort_unless(static::canAccess(), 403);

        $result = app(WhatsAppClient::class)->checkConnection();

        $notification = Notification::make()
            ->title($result->ok ? 'Bağlantı başarılı' : 'Bağlantı kurulamadı')
            ->body($result->message);

        ($result->ok ? $notification->success() : $notification->danger())->send();
    }

    /**
     * @return list<TextInput>
     */
    private function secretInputs(WhatsAppConfig $config): array
    {
        $labels = [
            'access_token' => 'Erişim anahtarı (kalıcı)',
            'app_secret' => 'Uygulama sırrı (webhook imzası)',
            'webhook_verify_token' => 'Webhook doğrulama anahtarı',
        ];
        $inputs = [];

        foreach (self::SECRET_FIELDS as $field => [$key, $configKey]) {
            $current = match ($field) {
                'access_token' => $config->accessToken(),
                'app_secret' => $config->appSecret(),
                default => $config->webhookVerifyToken(),
            };
            $source = $config->source($key, $configKey);
            $masked = WhatsAppConfig::masked($current);

            $inputs[] = TextInput::make($field)
                ->label($labels[$field])
                ->password()
                ->autocomplete('new-password')
                ->maxLength(1000)
                ->placeholder($masked ?? '')
                ->helperText(match ($source) {
                    'panel' => 'Kayıtlı (şifreli): '.$masked.'. Değiştirmek için yeni değeri yazın; boş bırakılırsa korunur.',
                    'env' => 'Sunucu ortam değişkeninden: '.$masked.'. Buraya yazılan değer önceliklidir.',
                    default => 'Tanımlı değil.',
                });
        }

        return $inputs;
    }
}
