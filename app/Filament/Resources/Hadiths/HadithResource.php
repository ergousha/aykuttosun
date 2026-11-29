<?php

declare(strict_types=1);

namespace App\Filament\Resources\Hadiths;

use App\Domain\DailyWisdom\WisdomKind;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\DailyWisdom\AssignToCalendarAction;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Hadiths\Pages\CreateHadith;
use App\Filament\Resources\Hadiths\Pages\EditHadith;
use App\Filament\Resources\Hadiths\Pages\ListHadiths;
use App\Models\Hadith;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Günlük Hikmet › Hadisler (C1, İG §4.1): isteğe bağlı giriş/râvi cümlesi, hadis metni ve kaynak ayrı alanlar.
 */
class HadithResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = Hadith::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::DailyWisdom;

    #[\Override]
    protected static ?int $navigationSort = 20;

    #[\Override]
    protected static ?string $modelLabel = 'Hadis';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Hadisler';

    #[\Override]
    protected static ?string $slug = 'hadisler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'excerpt';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Hadîs-i şerîf')->schema([
                Textarea::make('intro')
                    ->label('Giriş / râvi cümlesi')
                    ->helperText('İsteğe bağlı; ör. "Ebû Hüreyre’den rivayet edildiğine göre, Resûlullah (sav) şöyle buyurmuştur:". Ana sayfada en çok 150 karakteri görünür.')
                    ->rows(2)
                    ->maxLength(2000),
                Textarea::make('text')
                    ->label('Hadis metni')
                    ->helperText('Satır sonları sitede korunur.')
                    ->required()
                    ->rows(5)
                    ->maxLength(10000)
                    ->extraInputAttributes(['data-test' => 'hadis-metin']),
                TextInput::make('source')
                    ->label('Kaynak')
                    ->placeholder('T2649 Tirmizî, İlim, 3; D3658 Ebû Dâvûd, İlim, 9')
                    ->required()
                    ->maxLength(500)
                    ->extraInputAttributes(['data-test' => 'hadis-kaynak']),
            ]),
            PublicationFields::section(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table)
            ->columns([
                TextColumn::make('text')
                    ->label('Hadis')
                    ->limit(90)
                    ->wrap()
                    ->lineClamp(2)
                    ->width('45%')
                    ->tooltip(static fn (Hadith $record): ?string => mb_strlen($record->text) > 90 ? $record->text : null)
                    ->searchable(),
                TextColumn::make('source')
                    ->label('Kaynak')
                    ->limit(40)
                    ->wrap()
                    ->lineClamp(2)
                    ->width('22%')
                    ->tooltip(static fn (Hadith $record): ?string => mb_strlen($record->source) > 40 ? $record->source : null)
                    ->searchable(),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ])
            ->recordActions([AssignToCalendarAction::make(WisdomKind::Hadith), ...ContentTable::recordActions()])
            ->defaultSort('published_at', 'desc');
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Hadith
            ? ['Kaynak' => $record->source, ...parent::getGlobalSearchResultDetails($record)]
            : parent::getGlobalSearchResultDetails($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHadiths::route('/'),
            'create' => CreateHadith::route('/create'),
            'edit' => EditHadith::route('/{record}/edit'),
        ];
    }
}
