<?php

declare(strict_types=1);

namespace App\Filament\Resources\Verses;

use App\Domain\DailyWisdom\VerseReference;
use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Text\ExcerptGenerator;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\DailyWisdom\AssignToCalendarAction;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Verses\Pages\CreateVerse;
use App\Filament\Resources\Verses\Pages\EditVerse;
use App\Filament\Resources\Verses\Pages\ListVerses;
use App\Models\Verse;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Günlük Hikmet › Âyetler (C1, İG §4.1): meal metni, isteğe bağlı Arapça metin ve kaynak (sûre adı, sûre no,
 * âyet no ayrı alanlar). Yayın, sürüm geçmişi, önizleme ve çöp kutusu panel içerik kitinden (K-C0-04).
 */
class VerseResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = Verse::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::DailyWisdom;

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $modelLabel = 'Âyet';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Âyetler';

    #[\Override]
    protected static ?string $slug = 'ayetler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'source_label';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Âyet')->schema([
                Textarea::make('text')
                    ->label('Meal')
                    ->required()
                    ->rows(4)
                    ->maxLength(5000)
                    ->extraInputAttributes(['data-test' => 'ayet-meal']),
                Textarea::make('arabic_text')
                    ->label('Arapça metin')
                    ->helperText('İsteğe bağlı; sağdan sola gösterilir.')
                    ->rows(2)
                    ->maxLength(5000)
                    ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
                Grid::make(3)->schema([
                    TextInput::make('surah_name')
                        ->label('Sûre adı')
                        ->required()
                        ->maxLength(120)
                        ->placeholder('Bakara Sûresi')
                        ->live(onBlur: true)
                        ->extraInputAttributes(['data-test' => 'ayet-sure']),
                    TextInput::make('surah_number')
                        ->label('Sûre no')
                        ->helperText('İsteğe bağlı; yazılırsa kaynak "39/9" biçiminde gösterilir.')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(VerseReference::SURAH_COUNT)
                        ->live(onBlur: true),
                    TextInput::make('ayah')
                        ->label('Âyet no')
                        ->required()
                        ->maxLength(32)
                        ->regex('/^\d{1,3}(\s*[-–]\s*\d{1,3})?$/u')
                        ->validationMessages(['regex' => 'Âyet numarası "255" veya "190-191" biçiminde olmalıdır.'])
                        ->live(onBlur: true)
                        ->extraInputAttributes(['data-test' => 'ayet-no']),
                ]),
                Text::make(static fn (Get $get): string => 'Sitede görünecek kaynak: '.self::previewSource($get)),
                Text::make(static fn (?Verse $record): string => 'Eski sitedeki kaynak: '.$record?->legacy_source)
                    ->visible(static fn (?Verse $record): bool => filled($record?->legacy_source)),
            ]),
            PublicationFields::section(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table)
            ->columns([
                TextColumn::make('source_label')
                    ->label('Kaynak')
                    ->state(static fn (Verse $record): string => $record->source_label)
                    ->searchable(['surah_name', 'ayah']),
                TextColumn::make('text')->label('Meal')->limit(90)->wrap()->searchable(),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ])
            ->recordActions([AssignToCalendarAction::make(WisdomKind::Verse), ...ContentTable::recordActions()])
            ->defaultSort('published_at', 'desc');
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Verse
            ? ['Meal' => ExcerptGenerator::generate($record->text, 60), ...parent::getGlobalSearchResultDetails($record)]
            : parent::getGlobalSearchResultDetails($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVerses::route('/'),
            'create' => CreateVerse::route('/create'),
            'edit' => EditVerse::route('/{record}/edit'),
        ];
    }

    private static function previewSource(Get $get): string
    {
        $number = $get('surah_number');

        return new VerseReference(
            (string) $get('surah_name'),
            is_numeric($number) ? (int) $number : null,
            (string) $get('ayah'),
        )->format() ?: '—';
    }
}
