<?php

declare(strict_types=1);

namespace App\Filament\Content;

use App\Domain\Text\TurkishNormalizer;
use App\Filament\Support\GlobalSearchInMenuOrder;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;

/**
 * İçerik kaynaklarının tabanı (K-C0-04): çöp kutusundaki kayıt da düzenleme sayfasında açılır (geri yükle /
 * kalıcı sil oradan da yapılabilsin). Liste sorgusu Filament'in varsayılanıdır; silinenler TrashedFilter ile.
 *
 * Panelin genel araması (K-CD2-01): içerik, sitedeki aramayla aynı Türkçe normalleştirilmiş search_text kolonunda
 * aranır (HasSearchText::scopeSearch; "İRFÂN" = "irfan"). Kayıt başlığı ($recordTitleAttribute) bir erişimci
 * olabilir; yalnızca sonuç başlığında kullanılır, sorguya girmez. Çöp kutusundakiler sonuçlarda yoktur.
 */
abstract class ContentResource extends Resource
{
    use GlobalSearchInMenuOrder;

    #[\Override]
    protected static int $globalSearchResultsLimit = 10;

    /**
     * @return Builder<Model>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public static function getGloballySearchableAttributes(): array
    {
        return [self::searchTextColumn()];
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! method_exists($record, 'effectiveStatus')) {
            return [];
        }

        return ['Durum' => $record->effectiveStatus()->getLabel()];
    }

    /**
     * @param  Builder<Model>  $query
     */
    #[\Override]
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $query->reorder()->orderByDesc($query->qualifyColumn('updated_at'))->orderByDesc($query->qualifyColumn('id'));
    }

    /**
     * @param  Builder<Model>  $query
     */
    #[\Override]
    protected static function applyGlobalSearchAttributeConstraints(Builder $query, string $search): void
    {
        // Yalnızca noktalama gibi aranacak kelimesi olmayan sorgu hiçbir kaydı getirmez (scopeSearch hepsini verirdi).
        if (TurkishNormalizer::tokens($search) === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->scopes(['search' => [$search]]);
    }

    private static function searchTextColumn(): string
    {
        $instance = new (static::getModel());

        if (! method_exists($instance, 'searchTextColumn')) {
            throw new LogicException($instance::class.' HasSearchText kullanmalı: içerik kaynakları genel aramada search_text ile aranır.');
        }

        return (string) $instance->searchTextColumn();
    }
}
