<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Schemas;

use App\Domain\Blocks\ContentBlocks;
use App\Domain\Events\ApprovalMode;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSettings;
use App\Domain\Events\RegistrationRule;
use App\Domain\Media\MediaRole;
use App\Domain\Settings\Settings;
use App\Domain\Zoom\ZoomMode;
use App\Filament\Content\PublicationFields;
use App\Filament\Forms\Components\MediaPicker;
use App\Models\Event;
use App\Models\User;
use App\Support\Members\MemberRegistrar;
use App\Support\Zoom\ZoomConfig;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

/**
 * Etkinlik formu (İG §4.7.1; docs/kararlar.md K-D1-05). Mecraya göre alanlar açılır: YouTube'da kayıt yok, izleme
 * bağlantısı var; Zoom'da kayıt zorunlu ve gizli Zoom bilgileri; yüz yüzede yer zorunlu. Asıl kurallar modeldedir
 * (Event::applyMediumRules/ensureValid, D0); ihlal iletisi ilgili alanın altında görünür.
 *
 * Zoom bağlantısı, toplantı kimliği, şifresi ve katılım notu (TG-APP-14): yalnızca etkinliği düzenleyebilen
 * kullanıcının formunda; listede, dışa aktarmada, denetim kaydında ve sürüm geçmişi ekranında değer olarak hiç yok.
 * Veritabanında şifreli (TG-CFG-09). Tarihler İstanbul saatiyle gösterilir, UTC yazılır.
 */
final class EventForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Text::make(self::privacyWarning(...))
                ->visible(static fn (): bool => self::privacyWarning() !== '')
                ->color('warning')
                ->columnSpanFull(),
            Section::make('Etkinlik')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('title')
                        ->label('Etkinlik adı')
                        ->required()
                        ->maxLength(255)
                        ->placeholder('Kelâm-ı Kadîm Dersi')
                        ->extraInputAttributes(['data-test' => 'etkinlik-alan-baslik']),
                    Select::make('talk_series_id')
                        ->label('Sohbet serisi')
                        ->relationship('talkSeries', 'title')
                        ->searchable()
                        ->preload()
                        ->helperText('İsteğe bağlı. Seri sayfasına bağlantı verilir; "Önceki haftadan aktar" aynı serinin önceki etkinliğini önerir.'),
                    TextInput::make('slug')
                        ->label('Sayfa adresi')
                        ->prefix('/etkinlik/')
                        ->maxLength(180)
                        ->unique(ignoreRecord: true)
                        ->helperText('Boş bırakılırsa ad ve tarihten üretilir (ör. kelam-i-kadim-dersi-2026-12-02).'),
                    Textarea::make('summary')
                        ->label('Kısa açıklama')
                        ->rows(2)
                        ->maxLength(300)
                        ->helperText('Sayfa başlığının altında ve paylaşım kartında görünür.'),
                    MediaPicker::make('cover')->role(MediaRole::Cover)->label('Kapak görseli'),
                ]),
            Section::make('Tarih ve saat')
                ->description('İstanbul saati.')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    DateTimePicker::make('starts_at')
                        ->label('Başlangıç')
                        ->seconds(false)
                        ->required()
                        ->extraInputAttributes(['data-test' => 'etkinlik-alan-baslangic']),
                    DateTimePicker::make('ends_at')
                        ->label('Bitiş')
                        ->seconds(false)
                        ->after('starts_at')
                        ->helperText('Boşsa etkinlik 2 saat sürmüş sayılır; bitince "Yaklaşan etkinlikler" listesinden kendiliğinden kalkar.'),
                ]),
            Section::make('Mecra')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('medium')
                        ->label('Mecra')
                        ->options(EventMedium::options())
                        ->default(EventMedium::Zoom->value)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->extraInputAttributes(['data-test' => 'etkinlik-alan-mecra']),
                    TextInput::make('location')
                        ->label(static fn (Get $get): string => self::medium($get) === EventMedium::InPerson ? 'Yer (salon / adres)' : 'Mecra adı')
                        ->maxLength(255)
                        ->required(static fn (Get $get): bool => self::medium($get) === EventMedium::InPerson)
                        ->visible(static fn (Get $get): bool => in_array(self::medium($get), [EventMedium::InPerson, EventMedium::Other], true))
                        ->placeholder(static fn (Get $get): string => self::medium($get) === EventMedium::InPerson ? 'Konya, Mevlânâ Kültür Merkezi' : 'Instagram Canlı'),
                    TextInput::make('public_url')
                        ->label('İzleme bağlantısı (herkese açık)')
                        ->url()
                        ->maxLength(500)
                        ->visible(static fn (Get $get): bool => self::medium($get)?->allowsPublicUrl() ?? false)
                        ->helperText('Ziyaretçiye doğrudan gösterilir (YouTube canlı yayın adresi gibi).'),
                ]),
            Section::make('Başvuru')
                ->columnSpanFull()
                ->columns(2)
                ->visible(static fn (Get $get): bool => self::medium($get)?->registrationRule() !== RegistrationRule::Never)
                ->schema([
                    Toggle::make('registration_required')
                        ->label('Katılım talebi alınsın')
                        ->live()
                        ->visible(static fn (Get $get): bool => self::medium($get)?->registrationRule() === RegistrationRule::Optional)
                        ->columnSpanFull(),
                    Text::make('Zoom etkinliklerinde katılım talebi her zaman alınır.')
                        ->visible(static fn (Get $get): bool => self::medium($get)?->registrationRule() === RegistrationRule::Always)
                        ->columnSpanFull(),
                    DateTimePicker::make('registration_opens_at')
                        ->label('Başvuruların açılışı')
                        ->seconds(false)
                        ->helperText('Boşsa yayımlanınca hemen açılır.'),
                    DateTimePicker::make('registration_closes_at')
                        ->label('Son başvuru')
                        ->seconds(false)
                        ->helperText('Boşsa etkinlik başlayınca kapanır.'),
                    Select::make('approval_mode')
                        ->label('Onay')
                        ->options(collect(ApprovalMode::cases())->mapWithKeys(static fn (ApprovalMode $mode): array => [$mode->value => $mode->getLabel()])->all())
                        ->default(static fn (): string => app(Settings::class)->string(EventSettings::DEFAULT_APPROVAL_MODE, ApprovalMode::Manual->value))
                        ->selectablePlaceholder(false)
                        ->required(),
                    Toggle::make('note_required')
                        ->label('Katılım notu zorunlu'),
                    Toggle::make('offers_continuation')
                        ->label('Formda "sonraki oturumlara da katılmak istiyorum" tercihi sunulsun')
                        ->helperText('Haftalık derslerde; "Önceki haftadan aktar" bu kişileri de aktarabilir.'),
                ]),
            Section::make('Katılımcılara özel bilgiler (sitede görünmez)')
                ->description('Bu bilgiler hiçbir ziyaretçi sayfasında, listede veya dışa aktarmada yer almaz; yalnızca onaylı katılımcılar için saklanır. Veritabanında şifreli tutulur.')
                ->icon('heroicon-o-lock-closed')
                ->columnSpanFull()
                ->columns(2)
                ->visible(static fn (Get $get, ?Event $record): bool => self::canSeeJoinDetails($record) && self::medium($get)?->registrationRule() !== RegistrationRule::Never)
                ->schema([
                    Select::make('zoom_mode')
                        ->label('Zoom katılım biçimi')
                        ->options(ZoomMode::options())
                        ->default(static fn (): string => ZoomMode::defaultFor(app(ZoomConfig::class)->isFullyConfigured())->value)
                        ->selectablePlaceholder(false)
                        ->required(static fn (Get $get): bool => self::medium($get) === EventMedium::Zoom)
                        ->live()
                        ->visible(static fn (Get $get): bool => self::medium($get) === EventMedium::Zoom)
                        ->helperText('Site içi gömülü oda kipi Zoom API üzerinden güvenli toplantı açar; elle paylaşılan bağlantı acil durum yedeğidir.')
                        ->columnSpanFull()
                        ->extraAttributes(['data-test' => 'etkinlik-alan-zoom-modu']),
                    Text::make(static fn (?Event $record): string => self::zoomSyncSummary($record))
                        ->visible(static fn (Get $get): bool => self::medium($get) === EventMedium::Zoom && self::zoomMode($get) === ZoomMode::ApiEmbedded)
                        ->color(static fn (?Event $record): string => match (true) {
                            $record?->zoom_external_id !== null => 'success',
                            $record instanceof Event && $record->exists => 'warning',
                            ! app(ZoomConfig::class)->isFullyConfigured() => 'warning',
                            default => 'info',
                        })
                        ->columnSpanFull(),
                    TextInput::make('zoom_url')
                        ->label('Zoom katılım bağlantısı')
                        ->url()
                        ->maxLength(500)
                        ->placeholder('https://us02web.zoom.us/j/…')
                        ->visible(static fn (Get $get): bool => self::medium($get) === EventMedium::Zoom && self::zoomMode($get) === ZoomMode::ManualShared)
                        ->extraInputAttributes(['data-test' => 'etkinlik-alan-zoom-baglantisi']),
                    TextInput::make('zoom_meeting_id')
                        ->label('Toplantı kimliği')
                        ->maxLength(50)
                        ->visible(static fn (Get $get): bool => self::medium($get) === EventMedium::Zoom && self::zoomMode($get) === ZoomMode::ManualShared),
                    TextInput::make('zoom_passcode')
                        ->label('Toplantı şifresi')
                        ->password()
                        ->revealable()
                        ->maxLength(50)
                        ->visible(static fn (Get $get): bool => self::medium($get) === EventMedium::Zoom && self::zoomMode($get) === ZoomMode::ManualShared),
                    Textarea::make('joining_note')
                        ->label('Katılım notu (onay ve hatırlatma e-postalarında iletilir)')
                        ->rows(2)
                        ->maxLength(1000)
                        ->placeholder('Derse 5 dakika önce giriş yapınız.')
                        ->columnSpanFull(),
                ]),
            Section::make('İptal')
                ->columnSpanFull()
                ->collapsed(static fn (?Event $record): bool => $record?->cancelled_at === null)
                ->schema([
                    Toggle::make('cancelled_at')
                        ->label('Etkinlik iptal edildi')
                        ->helperText('Sitede "İptal Edildi" olarak görünür, başvuru formu kapanır.')
                        ->live()
                        ->formatStateUsing(static fn (mixed $state): bool => $state !== null && $state !== false)
                        ->dehydrateStateUsing(static fn (mixed $state, ?Event $record): ?CarbonImmutable => $state === true ? ($record->cancelled_at ?? CarbonImmutable::now()) : null),
                    Textarea::make('cancellation_note')
                        ->label('İptal açıklaması (sitede görünür)')
                        ->rows(2)
                        ->maxLength(500)
                        ->visible(static fn (Get $get): bool => $get('cancelled_at') === true),
                ]),
            Section::make('Açıklama')
                ->columnSpanFull()
                ->collapsible()
                ->schema([ContentBlocks::make('description')->label('Açıklama')]),
            PublicationFields::section()->columnSpanFull(),
        ]);
    }

    /**
     * Zoom bilgilerini görebilen/değiştirebilen: etkinliği düzenleyebilen etkin Editör ve Admin.
     */
    public static function canSeeJoinDetails(?Event $record): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($record instanceof Event ? Gate::forUser($user)->allows('update', $record) : Gate::forUser($user)->allows('create', Event::class));
    }

    /**
     * Aydınlatma metni yayında değilse (veya onay metni yoksa) başvuru formu açılmaz: editöre uyarı.
     */
    public static function privacyWarning(): string
    {
        return app(MemberRegistrar::class)->consentNotice() === null
            ? 'Aydınlatma metni sayfası yayında olmadığı (veya onay metni tanımlanmadığı) için yeni üye kaydı kapalıdır. Site › Sayfalar’dan aydınlatma metnini yayımlayın.'
            : '';
    }

    private static function medium(Get $get): ?EventMedium
    {
        $state = $get('medium');

        return $state instanceof EventMedium ? $state : EventMedium::tryFrom(is_string($state) ? $state : '');
    }

    private static function zoomMode(Get $get): ZoomMode
    {
        $state = $get('zoom_mode');

        if ($state instanceof ZoomMode) {
            return $state;
        }

        return ZoomMode::tryFrom(is_string($state) ? $state : '') ?? ZoomMode::ManualShared;
    }

    private static function zoomSyncSummary(?Event $record): string
    {
        if ($record instanceof Event && $record->zoom_external_id !== null) {
            $synced = $record->zoom_settings_synced_at?->setTimezone('Europe/Istanbul')->format('d.m.Y H:i') ?? 'henüz eşitlenmedi';

            return "Zoom API toplantısı bağlı (Kimlik: {$record->zoom_external_id}, son eşitleme: {$synced}). Tarih/saat veya iptal değişiklikleri Zoom'a otomatik yansıtılır.";
        }

        if (! app(ZoomConfig::class)->isEnabled() || ! app(ZoomConfig::class)->hasOAuthCredentials()) {
            return 'Zoom API henüz etkin veya yapılandırılmış değil (Site › Zoom Ayarları). Etkinleştirilmeden bu etkinlik için Zoom toplantısı açılmaz.';
        }

        if ($record instanceof Event && $record->exists) {
            return 'Bu etkinlik için henüz Zoom toplantısı oluşturulmamış. Kaydederek veya üstteki "Zoom Toplantısı Oluştur" düğmesiyle toplantıyı açabilirsiniz.';
        }

        return 'Kaydedildiğinde Zoom API üzerinden toplantı (manuel onay, host öncesi katılım, girişte sessiz mikrofon, Zoom onay e-postası kapalı) otomatik oluşturulacaktır.';
    }
}
