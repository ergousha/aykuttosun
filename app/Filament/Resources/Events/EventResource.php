<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events;

use App\Filament\Content\ContentResource;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Events\RelationManagers\EmailDeliveriesRelationManager;
use App\Filament\Resources\Events\RelationManagers\RegistrationsRelationManager;
use App\Filament\Resources\Events\Schemas\EventForm;
use App\Filament\Resources\Events\Tables\EventsTable;
use App\Models\Event;
use BackedEnum;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Etkinlikler › Etkinlikler (İG §4.7.1, TG-APP-14/16; docs/kararlar.md K-D1-05). Panel içerik kiti (K-C0-04): yayın
 * durumu, zamanlama, sürüm geçmişi, önizleme, çöp kutusu. Düzenleme sayfasının altında etkinliğin başvuruları
 * (RegistrationsRelationManager) ve ek modüllerin kaydettiği ilişki yöneticileri (EventPanelExtensions) vardır.
 * Yetki: EventPolicy (ContentPolicy: Editör ve Admin; kalıcı silme yalnızca Admin).
 */
class EventResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = Event::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Events;

    #[\Override]
    protected static ?string $navigationLabel = 'Etkinlikler';

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $modelLabel = 'Etkinlik';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Etkinlikler';

    #[\Override]
    protected static ?string $slug = 'etkinlikler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return EventForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EventsTable::configure($table);
    }

    /**
     * @return array<class-string<RelationManager>>
     */
    public static function getRelations(): array
    {
        /** @var array<class-string<RelationManager>> */
        return array_values(array_unique([
            RegistrationsRelationManager::class,
            EmailDeliveriesRelationManager::class,
            ...app(EventPanelExtensions::class)->relationManagers(),
        ]));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvents::route('/'),
            'create' => CreateEvent::route('/create'),
            'edit' => EditEvent::route('/{record}/edit'),
        ];
    }
}
