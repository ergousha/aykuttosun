<?php

declare(strict_types=1);

namespace App\Filament\Resources\Sayings;

use App\Domain\Content\ContentOrder;
use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Media\MediaRole;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\DailyWisdom\AssignToCalendarAction;
use App\Filament\Forms\Components\MediaPicker;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Sayings\Pages\CreateSaying;
use App\Filament\Resources\Sayings\Pages\EditSaying;
use App\Filament\Resources\Sayings\Pages\ListSayings;
use App\Models\Saying;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Yazılar › Sözler (C4, İG §4.4): hızlı ekleme, arama (Türkçe normalleştirilmiş, TG-DB-06), elle sıralama
 * (AuditedReordering, K-BD-04), "Günün Sözü Olarak Ata", toplu içe aktarma ve mükerrer söz uyarısı (TG-APP-11).
 */
class SayingResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = Saying::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Writings;

    #[\Override]
    protected static ?int $navigationSort = 40;

    #[\Override]
    protected static ?string $modelLabel = 'Söz';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Sözler';

    #[\Override]
    protected static ?string $slug = 'sozler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'excerpt';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Söz')->schema([
                ...SayingFields::components(),
                MediaPicker::make('audio')
                    ->label('Ses kaydı')
                    ->role(MediaRole::Audio)
                    ->helperText('İsteğe bağlı. Eklenirse söz kartında "Sesli Dinle" görünür.'),
            ]),
            PublicationFields::section(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: Saying::class)
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('media'))
            ->columns([
                TextColumn::make('text')
                    ->label('Söz')
                    ->wrap()
                    ->limit(200)
                    ->searchable(query: static fn (Builder $query, string $search): Builder => $query->scopes(['search' => [$search]])),
                IconColumn::make('audio')
                    ->label('Ses')
                    ->state(static fn (Saying $record): bool => $record->getMedia(MediaRole::Audio)->isNotEmpty())
                    ->icon(static fn (bool $state): ?Heroicon => $state ? Heroicon::OutlinedSpeakerWave : null)
                    ->color('primary')
                    ->tooltip(static fn (bool $state): ?string => $state ? 'Ses kaydı var: sitede "Sesli Dinle" görünür' : null)
                    ->alignCenter(),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn()->toggleable(),
                TextColumn::make('created_at')
                    ->label('Eklenme tarihi')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort(static fn (Builder $query): Builder => $query->scopes(['siteOrdered']))
            ->reorderRecordsTriggerAction(static fn (Action $action): Action => $action->tooltip(
                static fn (): ?string => Saying::listOrder() === ContentOrder::Date
                    ? 'Sürükle-bırak sırası "Sitede sıralama: elle" seçiliyken sitede geçerli olur.'
                    : null,
            ))
            ->recordActions([AssignToCalendarAction::make(WisdomKind::Saying), ...ContentTable::recordActions()])
            ->searchPlaceholder('Sözlerde ara (irfan, İRFÂN …)')
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSayings::route('/'),
            'create' => CreateSaying::route('/create'),
            'edit' => EditSaying::route('/{record}/edit'),
        ];
    }
}
