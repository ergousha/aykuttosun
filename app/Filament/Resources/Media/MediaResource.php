<?php

declare(strict_types=1);

namespace App\Filament\Resources\Media;

use App\Filament\NavigationGroup;
use App\Filament\Resources\Media\Pages\EditMedia;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Resources\Media\Schemas\MediaForm;
use App\Filament\Resources\Media\Tables\MediaTable;
use App\Filament\Support\GlobalSearchInMenuOrder;
use App\Models\Media;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Medya kütüphanesi (TG-APP-19): ızgara/liste görünümü, sürükle-bırak çoklu yükleme, önizleme, başlık,
 * alternatif metin ve kaynak alanları, "bu dosya nerede kullanılıyor" listesi. Yetki: MediaPolicy.
 * Yükleme liste sayfasındaki "Dosya yükle" işlemiyle yapılır (ayrı oluşturma sayfası yoktur).
 */
final class MediaResource extends Resource
{
    use GlobalSearchInMenuOrder;

    #[\Override]
    protected static ?string $model = Media::class;

    #[\Override]
    protected static ?string $slug = 'medya';

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Media;

    #[\Override]
    protected static ?string $navigationLabel = 'Medya Kütüphanesi';

    #[\Override]
    protected static ?string $modelLabel = 'medya dosyası';

    #[\Override]
    protected static ?string $pluralModelLabel = 'medya dosyaları';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    #[\Override]
    protected static int $globalSearchResultsLimit = 10;

    public static function form(Schema $schema): Schema
    {
        return MediaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MediaTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMedia::route('/'),
            'edit' => EditMedia::route('/{record}/edit'),
        ];
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('variants')->withCount('usages');
    }

    /**
     * @return Builder<Model>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'original_name', 'alt'];
    }

    /**
     * Başlığı boş dosya genel aramada özgün adıyla görünür (K-CD2-01).
     */
    #[\Override]
    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record instanceof Media ? ($record->title ?: $record->original_name) : self::getModelLabel();
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof Media ? ['Tür' => $record->type->label(), 'Dosya' => $record->original_name] : [];
    }

    /**
     * @param  Builder<Model>  $query
     */
    #[\Override]
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $query->reorder()->orderByDesc($query->qualifyColumn('updated_at'))->orderByDesc($query->qualifyColumn('id'));
    }
}
