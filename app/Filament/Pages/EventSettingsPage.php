<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\ApprovalMode;
use App\Domain\Events\EventSettings;
use App\Domain\Events\ParticipantRetention;
use App\Domain\Pages\PageTemplate;
use App\Domain\Settings\Settings;
use App\Filament\NavigationGroup;
use App\Models\Page as SitePage;
use App\Models\User;
use App\Support\PageCache\PageCache;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
 * Etkinlikler › Etkinlik Ayarları (İG §4.7.1 "Planlanmış güncel bir etkinlik olmadığında gösterilecek bilgilendirme
 * metni panelden düzenlenebilmelidir"; TG-SEC-15; docs/kararlar.md K-D1-09). Anahtarlar App\Domain\Events\EventSettings.
 * Editör ve Admin: boş liste metni, bilgilendirme kartı, varsayılan kontenjan ve onay biçimi. Yalnızca Admin:
 * aydınlatma metni sayfası ve kişisel verinin saklama süresi (anonimleştirme, ay). Kayıt denetim kaydına anahtar
 * adlarıyla yazılır ve tam sayfa önbelleğini yeniler.
 *
 * @property-read Schema $form
 */
class EventSettingsPage extends Page
{
    /** Form alanı → ayar anahtarı. */
    public const array FIELDS = [
        'empty_message' => EventSettings::EMPTY_MESSAGE,
        'info_text' => EventSettings::INFO_TEXT,
        'default_approval_mode' => EventSettings::DEFAULT_APPROVAL_MODE,
        'reminder_minutes' => EventSettings::REMINDER_MINUTES,
        'privacy_page_slug' => EventSettings::PRIVACY_PAGE_SLUG,
        'anonymize_after_months' => EventSettings::ANONYMIZE_AFTER_MONTHS,
    ];

    /** Yalnızca Admin'in değiştirebildiği alanlar. */
    public const array ADMIN_FIELDS = ['privacy_page_slug', 'anonymize_after_months'];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?int $navigationSort = 70;

    #[\Override]
    protected static ?string $navigationLabel = 'Etkinlik Ayarları';

    #[\Override]
    protected static ?string $title = 'Etkinlik Ayarları';

    #[\Override]
    protected static ?string $slug = 'etkinlik-ayarlari';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->canManageContent();
    }

    public function mount(): void
    {
        $settings = app(Settings::class);
        $state = [];

        foreach (self::FIELDS as $field => $key) {
            $state[$field] = $settings->get($key, EventSettings::DEFAULTS[$key]);
        }

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $admin = $this->isAdmin();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Etkinlikler sayfası')
                    ->schema([
                        Textarea::make('empty_message')
                            ->label('Yaklaşan etkinlik yokken gösterilen metin')
                            ->required()
                            ->rows(2)
                            ->maxLength(300)
                            ->extraInputAttributes(['data-test' => 'etkinlik-ayar-bos-metin']),
                        Textarea::make('info_text')
                            ->label('Bilgilendirme kartı')
                            ->rows(3)
                            ->maxLength(600)
                            ->helperText('Tevhidhâne sayfasının altındaki bilgilendirme kartı (Instagram ve WhatsApp düğmeleriyle).'),
                    ]),
                Section::make('Yeni etkinliklerin varsayılanları ve e-posta hatırlatma')
                    ->columns(2)
                    ->schema([
                        Select::make('default_approval_mode')
                            ->label('Varsayılan onay')
                            ->options(collect(ApprovalMode::cases())->mapWithKeys(static fn (ApprovalMode $mode): array => [$mode->value => $mode->getLabel()])->all())
                            ->selectablePlaceholder(false)
                            ->required(),
                        TextInput::make('reminder_minutes')
                            ->label('Hatırlatma e-postası süresi (dakika)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1440)
                            ->required()
                            ->helperText('Etkinlikten kaç dakika önce onaylı katılımcılara otomatik hatırlatma gönderilsin (0: kapalı).')
                            ->extraInputAttributes(['data-test' => 'etkinlik-ayar-hatirlatma']),
                    ]),
                Section::make('Kişisel veri (yalnızca Admin)')
                    ->columns(2)
                    ->schema([
                        Select::make('privacy_page_slug')
                            ->label('Aydınlatma metni sayfası')
                            ->options(static fn (): array => SitePage::query()->where('template', PageTemplate::General->value)->orderBy('title')->pluck('title', 'slug')->all())
                            ->required()
                            ->disabled(! $admin)
                            ->helperText('Başvuru formundaki onay kutusu bu sayfaya bağlanır; sayfa yayında değilse form kapalıdır.'),
                        TextInput::make('anonymize_after_months')
                            ->label('Saklama süresi (ay)')
                            ->numeric()
                            ->minValue(ParticipantRetention::MIN_MONTHS)
                            ->maxValue(120)
                            ->required()
                            ->disabled(! $admin)
                            ->helperText('Kişinin başvurduğu son etkinlikten bu kadar ay sonra adı, telefonu ve e-postası her gece kendiliğinden silinir (TG-SEC-15).'),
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
                            ->extraAttributes(['data-test' => 'etkinlik-ayar-kaydet']),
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

        foreach (self::FIELDS as $field => $key) {
            if (! array_key_exists($field, $state) || (in_array($field, self::ADMIN_FIELDS, true) && ! $this->isAdmin())) {
                continue;
            }

            $value = $state[$field];
            $value = match ($field) {
                'reminder_minutes' => min(1440, max(0, (int) $value)),
                'anonymize_after_months' => ParticipantRetention::months($value),
                default => is_string($value) ? trim($value) : $value,
            };

            if ($settings->get($key) !== $value || ! $settings->has($key)) {
                $settings->set($key, $value);
                $changed[] = $key;
            }
        }

        if ($changed !== []) {
            PageCache::bump();
            app(AuditLogger::class)->log(AuditAction::Update, summary: ['settings' => $changed]);
        }

        Notification::make()->success()->title('Ayarlar kaydedildi')->send();
    }

    private function isAdmin(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isAdmin();
    }
}
