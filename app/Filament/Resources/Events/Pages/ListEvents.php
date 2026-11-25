<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * Etkinlik listesi: "Yaklaşan" (varsayılan), "Geçmiş (arşiv)" ve "Tümü" sekmeleri (İG §4.7.1: tarihi geçen etkinlik
 * sitedeki listeden kalkar, katılımcı kayıtlarıyla panelde geçmiş arşivi olarak kalır).
 */
class ListEvents extends ListRecords
{
    #[\Override]
    protected static string $resource = EventResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'yaklasan' => Tab::make('Yaklaşan')->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['upcoming'])),
            'gecmis' => Tab::make('Geçmiş (arşiv)')->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['past'])->reorder('starts_at', 'desc')),
            'tumu' => Tab::make('Tümü'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->extraAttributes(['data-test' => 'etkinlik-yeni'])];
    }
}
