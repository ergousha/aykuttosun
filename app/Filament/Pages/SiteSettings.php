<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Operations\OperationSettings;
use App\Domain\Settings\Settings;
use App\Domain\Site\ThemePreference;
use App\Filament\NavigationGroup;
use App\Models\User;
use App\Support\PageCache\PageCache;
use App\Support\Site\BrandAssets;
use App\Support\Site\SiteShell;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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
 * Site › Ayarlar (TG-APP-20, İG 6): site adı, özdeyiş, sayfa altı metinleri, varsayılan tema, logolar ve paylaşım
 * görseli. Değerler settings tablosunda (önbellekli, App\Domain\Settings\Settings); her kayıt tam sayfa
 * önbelleğini geçersiz kılar (TG-APP-24). Yalnızca Admin.
 *
 * "Hız" bölümü ve "Önbelleği temizle" işlemi D3'ündür (TG-APP-24, docs/kararlar.md K-D3-05): tam sayfa önbelleğini
 * açıp kapatma (OperationSettings::PAGE_CACHE_ENABLED) ve bütün sayfaları hemen yeniden ürettirme.
 *
 * @property-read Schema $form
 */
class SiteSettings extends Page
{
    /** Formdaki alanlar ve ayar anahtarları (form alanı adı → ayar anahtarı). */
    public const array FIELDS = [
        'site_name' => SiteShell::SITE_NAME,
        'site_description' => SiteShell::DESCRIPTION,
        'default_theme' => SiteShell::DEFAULT_THEME,
        'motto' => SiteShell::MOTTO,
        'motto_signature' => SiteShell::MOTTO_SIGNATURE,
        'copyright' => SiteShell::COPYRIGHT,
        'footer_note' => SiteShell::FOOTER_NOTE,
        'logo_header' => SiteShell::LOGO_HEADER,
        'og_image' => SiteShell::OG_IMAGE,
        'app_icon' => SiteShell::APP_ICON,
        'partner_logo' => SiteShell::PARTNER_LOGO,
        'app_description' => SiteShell::APP_DESCRIPTION,
        'page_cache_enabled' => OperationSettings::PAGE_CACHE_ENABLED,
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Site;

    #[\Override]
    protected static ?int $navigationSort = 40;

    #[\Override]
    protected static ?string $navigationLabel = 'Ayarlar';

    #[\Override]
    protected static ?string $title = 'Site Ayarları';

    #[\Override]
    protected static ?string $slug = 'ayarlar';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isAdmin();
    }

    public function mount(): void
    {
        $settings = app(Settings::class);
        $state = [];

        foreach (self::FIELDS as $field => $key) {
            $state[$field] = $settings->get($key, SiteShell::DEFAULTS[$key] ?? OperationSettings::DEFAULTS[$key] ?? null);
        }

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $brand = BrandAssets::options();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Genel')
                    ->columns(2)
                    ->schema([
                        TextInput::make('site_name')
                            ->label('Site adı')
                            ->required()
                            ->maxLength(80)
                            ->extraInputAttributes(['data-test' => 'settings-site-name']),
                        Select::make('default_theme')
                            ->label('Varsayılan tema')
                            ->options(ThemePreference::class)
                            ->required()
                            ->native(false)
                            ->helperText('Ziyaretçi kendi seçimini yapana kadar kullanılır.')
                            ->extraAttributes(['data-test' => 'settings-default-theme']),
                        Textarea::make('site_description')
                            ->label('Site açıklaması')
                            ->rows(2)
                            ->maxLength(300)
                            ->columnSpanFull()
                            ->helperText('Kendi açıklaması olmayan sayfalarda arama motorları ve paylaşım kartları için kullanılır.')
                            ->extraInputAttributes(['data-test' => 'settings-site-description']),
                    ]),
                Section::make('Özdeyiş ve sayfa altı')
                    ->columns(2)
                    ->schema([
                        Textarea::make('motto')
                            ->label('Özdeyiş (motto)')
                            ->required()
                            ->rows(2)
                            ->maxLength(300)
                            ->helperText('Ana sayfanın karşılama alanında ve sayfa altında gösterilir.')
                            ->extraInputAttributes(['data-test' => 'settings-motto']),
                        TextInput::make('motto_signature')
                            ->label('Özdeyiş imzası')
                            ->maxLength(80)
                            ->extraInputAttributes(['data-test' => 'settings-motto-signature']),
                        Textarea::make('copyright')
                            ->label('Telif hakkı metni')
                            ->required()
                            ->rows(3)
                            ->maxLength(600)
                            ->columnSpanFull()
                            ->helperText('"© yıl Site adı." ifadesinden sonra gösterilir (5846 sayılı FSEK).')
                            ->extraInputAttributes(['data-test' => 'settings-copyright']),
                        Textarea::make('footer_note')
                            ->label('Sayfa altı notu')
                            ->rows(2)
                            ->maxLength(300)
                            ->columnSpanFull()
                            ->helperText('İsteğe bağlı; boşsa gösterilmez.')
                            ->extraInputAttributes(['data-test' => 'settings-footer-note']),
                    ]),
                Section::make('Logolar ve görseller')
                    ->description('Depodaki marka dosyalarından seçilir.')
                    ->columns(2)
                    ->schema([
                        // Depodaki marka dosyaları; medya kütüphanesi (MediaPicker) bilerek kullanılmaz: docs/kararlar.md K-BE-08.
                        Select::make('logo_header')
                            ->label('Üst bar logosu')
                            ->options($brand)
                            ->required()
                            ->searchable()
                            ->extraAttributes(['data-test' => 'settings-logo-header']),
                        Select::make('og_image')
                            ->label('Varsayılan paylaşım görseli')
                            ->options($brand)
                            ->required()
                            ->searchable()
                            ->extraAttributes(['data-test' => 'settings-og-image']),
                        Select::make('app_icon')
                            ->label('Uygulama daveti simgesi')
                            ->options($brand)
                            ->required()
                            ->searchable()
                            ->extraAttributes(['data-test' => 'settings-app-icon']),
                        Select::make('partner_logo')
                            ->label('Tefekkür Denizi logosu')
                            ->options($brand)
                            ->required()
                            ->searchable()
                            ->extraAttributes(['data-test' => 'settings-partner-logo']),
                    ]),
                Section::make('Hız')
                    ->description('Ziyaretçi sayfaları üretildikten sonra saklanır ve sonraki ziyaretçilere hazır sunulur. İçerik, menü, ayar veya medya kaydedilince bütün sayfalar kendiliğinden yenilenir.')
                    ->schema([
                        Toggle::make('page_cache_enabled')
                            ->label('Tam sayfa önbelleği açık')
                            ->helperText('Kapatılırsa her sayfa her ziyarette yeniden üretilir; site yavaşlar. Yalnızca bir sorunu ararken kapatın.')
                            ->extraAttributes(['data-test' => 'ayar-sayfa-onbellegi']),
                    ]),
                Section::make('Uygulama (PWA)')
                    ->schema([
                        Textarea::make('app_description')
                            ->label('Uygulama açıklaması')
                            ->rows(2)
                            ->maxLength(300)
                            ->helperText('Telefona eklenen uygulamanın açıklaması (manifest).')
                            ->extraInputAttributes(['data-test' => 'settings-app-description']),
                    ]),
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('clearPageCache')
                ->label('Önbelleği temizle')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Sayfa önbelleği temizlensin mi?')
                ->modalDescription('Bütün ziyaretçi sayfaları bir sonraki ziyarette yeniden üretilir. İçerik kaydedildiğinde bu zaten kendiliğinden olur; yalnızca bir değişiklik sitede görünmüyorsa kullanın.')
                ->modalSubmitActionLabel('Temizle')
                ->extraAttributes(['data-test' => 'onbellegi-temizle'])
                ->authorize(static fn (): bool => static::canAccess())
                ->action(function (): void {
                    PageCache::bump();
                    app(Settings::class)->flush();
                    app(AuditLogger::class)->log(AuditAction::Update, summary: ['page_cache' => 'cleared']);

                    Notification::make()->success()->title('Sayfa önbelleği temizlendi')->send();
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
                            ->extraAttributes(['data-test' => 'settings-save']),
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
            $value = $state[$field] ?? null;
            $value = is_string($value) ? trim($value) : ($value instanceof BackedEnum ? $value->value : $value);

            if ($settings->get($key) !== $value || ! $settings->has($key)) {
                $settings->set($key, $value ?? '');
                $changed[] = $key;
            }
        }

        if ($changed !== []) {
            // Setting modeli her kayıtta da sürümü artırır; burada açıkça bir kez daha (birden çok anahtar).
            PageCache::bump();
            app(AuditLogger::class)->log(AuditAction::Update, summary: ['settings' => $changed]);
        }

        Notification::make()->success()->title('Ayarlar kaydedildi')->send();
    }
}
