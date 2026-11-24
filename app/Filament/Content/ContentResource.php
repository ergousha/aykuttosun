<?php

declare(strict_types=1);

namespace App\Filament\Content;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * İçerik kaynaklarının tabanı (K-C0-04): çöp kutusundaki kayıt da düzenleme sayfasında açılır (geri yükle /
 * kalıcı sil oradan da yapılabilsin). Liste sorgusu Filament'in varsayılanıdır; silinenler TrashedFilter ile.
 */
abstract class ContentResource extends Resource
{
    /**
     * @return Builder<Model>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
