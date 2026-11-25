<?php

declare(strict_types=1);

namespace App\Filament\Resources\DailyWisdomEntries;

use App\Domain\DailyWisdom\WisdomDate;
use App\Domain\Publishing\ContentStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\DailyWisdomEntries\Pages\CreateDailyWisdomEntry;
use App\Filament\Resources\DailyWisdomEntries\Pages\EditDailyWisdomEntry;
use App\Filament\Resources\DailyWisdomEntries\Pages\ListDailyWisdomEntries;
use App\Models\DailyWisdomEntry;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use App\Support\DailyWisdom\DailyWisdom;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Günlük Hikmet › Günün Sözü takvimi (C1, İG §4.1 "Günlük İçerik Takvimi", plan §6): gün başına âyet, hadis ve
 * söz. Liste bugünden başlar (tarih aralığı süzgeci), "Toplu planla" ile bir hafta/ay tek seferde doldurulur.
 * Boş bırakılan parça için ana sayfa yedek kurala döner (K-C1-02).
 */
class DailyWisdomEntryResource extends Resource
{
    #[\Override]
    protected static ?string $model = DailyWisdomEntry::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::DailyWisdom;

    #[\Override]
    protected static ?int $navigationSort = 30;

    #[\Override]
    protected static ?string $navigationLabel = 'Günün Sözü takvimi';

    /** Takvim günleri genel aramada yok (tarih kaydı; âyet/hadis/söz kendi gruplarında bulunur, K-CD2-01). */
    #[\Override]
    protected static bool $isGloballySearchable = false;

    #[\Override]
    protected static ?string $modelLabel = 'Takvim günü';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Günün Sözü takvimi';

    #[\Override]
    protected static ?string $slug = 'gunluk-takvim';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Gün')->schema([
                DatePicker::make('date')
                    ->label('Gün')
                    ->required()
                    ->native(false)
                    ->displayFormat('d.m.Y')
                    ->default(static fn (): string => app(DailyWisdom::class)->today())
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'Bu gün için takvimde zaten bir satır var; onu düzenleyin.'])
                    ->extraInputAttributes(['data-test' => 'takvim-gunu']),
                Select::make('verse_id')
                    ->label('Günün Âyeti')
                    ->relationship('verse', 'surah_name')
                    ->getOptionLabelFromRecordUsing(static fn (Verse $record): string => self::label($record, $record->source_label.' — '.str($record->text)->limit(70)))
                    ->searchable(['text', 'surah_name', 'ayah'])
                    ->preload()
                    ->helperText('Boş bırakılırsa önceki günün âyeti sürer.')
                    ->extraAttributes(['data-test' => 'takvim-ayet']),
                Select::make('hadith_id')
                    ->label('Günün Hadîs-i Şerîfi')
                    ->relationship('hadith', 'source')
                    ->getOptionLabelFromRecordUsing(static fn (Hadith $record): string => self::label($record, str($record->text)->limit(70).' ('.$record->source.')'))
                    ->searchable(['text', 'source', 'intro'])
                    ->preload()
                    ->helperText('Boş bırakılırsa önceki günün hadisi sürer.')
                    ->extraAttributes(['data-test' => 'takvim-hadis']),
                Select::make('saying_id')
                    ->label('Günün Sözü')
                    ->relationship('saying', 'text')
                    ->getOptionLabelFromRecordUsing(static fn (Saying $record): string => self::label($record, str($record->text)->limit(90)->toString()))
                    ->searchable(['text'])
                    ->preload()
                    ->helperText('Boş bırakılırsa sözler havuzundan her gün farklı bir söz seçilir.')
                    ->extraAttributes(['data-test' => 'takvim-soz']),
                TextInput::make('note')->label('Not')->maxLength(255)->helperText('Yalnızca panelde görünür (ör. "Kandil gecesi").'),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['verse', 'hadith', 'saying']))
            ->columns([
                TextColumn::make('date')
                    ->label('Gün')
                    ->date('d.m.Y l')
                    ->sortable()
                    ->description(static fn (DailyWisdomEntry $record): ?string => $record->dateString() === app(DailyWisdom::class)->today() ? 'Bugün' : null),
                TextColumn::make('verse.surah_name')
                    ->label('Âyet')
                    ->state(static fn (DailyWisdomEntry $record): ?string => $record->verse?->source_label)
                    ->description(static fn (DailyWisdomEntry $record): ?string => $record->verse === null ? null : str($record->verse->text)->limit(60)->toString())
                    ->placeholder('— önceki sürer')
                    ->wrap(),
                TextColumn::make('hadith.source')
                    ->label('Hadis')
                    ->state(static fn (DailyWisdomEntry $record): ?string => $record->hadith === null ? null : str($record->hadith->text)->limit(70)->toString())
                    ->placeholder('— önceki sürer')
                    ->wrap(),
                TextColumn::make('saying.text')
                    ->label('Söz')
                    ->state(static fn (DailyWisdomEntry $record): ?string => $record->saying === null ? null : str($record->saying->text)->limit(90)->toString())
                    ->placeholder('— havuzdan')
                    ->wrap(),
                TextColumn::make('note')->label('Not')->placeholder('')->toggleable(),
            ])
            ->filters([
                Filter::make('range')
                    ->label('Tarih aralığı')
                    ->schema([
                        DatePicker::make('from')->label('Başlangıç')->native(false)->displayFormat('d.m.Y')
                            ->default(static fn (): string => app(DailyWisdom::class)->today()),
                        DatePicker::make('until')->label('Bitiş')->native(false)->displayFormat('d.m.Y'),
                    ])
                    ->query(static function (Builder $query, array $data): void {
                        if (filled($data['from'] ?? null)) {
                            $query->whereDate('date', '>=', Carbon::parse((string) $data['from'])->format(WisdomDate::FORMAT));
                        }

                        if (filled($data['until'] ?? null)) {
                            $query->whereDate('date', '<=', Carbon::parse((string) $data['until'])->format(WisdomDate::FORMAT));
                        }
                    })
                    ->indicateUsing(static function (array $data): ?string {
                        $from = filled($data['from'] ?? null) ? Carbon::parse((string) $data['from'])->format('d.m.Y') : null;
                        $until = filled($data['until'] ?? null) ? Carbon::parse((string) $data['until'])->format('d.m.Y') : null;

                        return match (true) {
                            $from !== null && $until !== null => $from.' – '.$until,
                            $from !== null => $from.' ve sonrası',
                            $until !== null => $until.' ve öncesi',
                            default => null,
                        };
                    }),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('date')
            ->emptyStateHeading('Bu aralıkta planlanmış gün yok')
            ->emptyStateDescription('Atama olmayan günlerde ana sayfa önceki âyet/hadisi ve sözler havuzundan bir sözü gösterir.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDailyWisdomEntries::route('/'),
            'create' => CreateDailyWisdomEntry::route('/create'),
            'edit' => EditDailyWisdomEntry::route('/{record}/edit'),
        ];
    }

    private static function label(Model $record, string $label): string
    {
        $status = method_exists($record, 'effectiveStatus') ? $record->effectiveStatus() : null;

        return $status instanceof ContentStatus && $status !== ContentStatus::Published ? $label.' ['.$status->getLabel().']' : $label;
    }
}
