<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations;

use App\Domain\Events\RegistrationStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\EventRegistrations\Pages\CreateEventRegistration;
use App\Filament\Resources\EventRegistrations\Pages\EditEventRegistration;
use App\Filament\Resources\EventRegistrations\Pages\ListEventRegistrations;
use App\Models\EventRegistration;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Etkinlikler › Başvurular (İG §4.7.3, TG-APP-16; docs/kararlar.md K-D1-06): bütün etkinliklerin başvuruları tek
 * listede (etkinlik süzgeciyle). Aynı tablo etkinliğin düzenleme sayfasındaki "Başvurular" bölümündedir.
 * Kişisel veri (ad, telefon, e-posta) yalnızca panelde ve yetkili kullanıcıya (TG-SEC-13); genel aramaya kapalıdır.
 * Yetki: EventRegistrationPolicy (Editör ve Admin; silme yalnızca Admin).
 */
class EventRegistrationResource extends Resource
{
    #[\Override]
    protected static ?string $model = EventRegistration::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?string $navigationLabel = 'Başvurular';

    #[\Override]
    protected static ?int $navigationSort = 20;

    #[\Override]
    protected static ?string $modelLabel = 'Başvuru';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Başvurular';

    #[\Override]
    protected static ?string $slug = 'basvurular';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'full_name';

    /** Kişisel veri: panelin genel aramasına kapalı (K-CD2-01, TG-SEC-13). */
    #[\Override]
    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kişi')->schema(RegistrationForm::contactFields())->columns(2)->columnSpanFull(),
            Section::make('Karar')->schema([
                Textarea::make('decision_note')->label('Karar notu (yalnızca panelde)')->rows(2)->maxLength(500),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return RegistrationTable::configure($table);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = EventRegistration::query()->withStatus(RegistrationStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Onay bekleyen başvurular';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEventRegistrations::route('/'),
            'create' => CreateEventRegistration::route('/create'),
            'edit' => EditEventRegistration::route('/{record}/edit'),
        ];
    }
}
