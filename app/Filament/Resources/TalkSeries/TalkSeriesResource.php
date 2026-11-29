<?php

declare(strict_types=1);

namespace App\Filament\Resources\TalkSeries;

use App\Filament\Content\ContentResource;
use App\Filament\NavigationGroup;
use App\Filament\Resources\TalkSeries\Pages\CreateTalkSeries;
use App\Filament\Resources\TalkSeries\Pages\EditTalkSeries;
use App\Filament\Resources\TalkSeries\Pages\ListTalkSeries;
use App\Filament\Resources\TalkSeries\Schemas\TalkSeriesForm;
use App\Filament\Resources\TalkSeries\Tables\TalkSeriesTable;
use App\Models\TalkSeries;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Sohbetler › Seriler (İG 4.6, TG-APP-13). Editör ve Admin yönetir; kalıcı silme yalnızca Admin
 * (TalkSeriesPolicy). Podcastler sayfası için ayrı ekran yoktur: Spotify/Apple bağlantısı girilen seri orada
 * kendiliğinden listelenir.
 */
class TalkSeriesResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = TalkSeries::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlayCircle;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Talks;

    #[\Override]
    protected static ?string $navigationLabel = 'Seriler';

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $modelLabel = 'Sohbet serisi';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Sohbet serileri';

    #[\Override]
    protected static ?string $slug = 'sohbet-serileri';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return TalkSeriesForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TalkSeriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTalkSeries::route('/'),
            'create' => CreateTalkSeries::route('/create'),
            'edit' => EditTalkSeries::route('/{record}/edit'),
        ];
    }
}
