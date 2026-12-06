<?php

declare(strict_types=1);

namespace App\Filament\Resources\Poems\Pages;

use App\Domain\Content\ContentOrder;
use App\Domain\Poetry\PoemCategory;
use App\Domain\Writings\WritingOrder;
use App\Filament\Content\SiteOrderAction;
use App\Filament\Resources\Poems\PoemResource;
use App\Models\Poem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPoems extends ListRecords
{
    #[\Override]
    protected static string $resource = PoemResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'tumu' => Tab::make('Tümü'),
            PoemCategory::Siir->value => Tab::make('Şiirler')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['inCategory' => [PoemCategory::Siir]])),
            PoemCategory::Nutuk->value => Tab::make('Nutuklar')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['inCategory' => [PoemCategory::Nutuk]])),
            PoemCategory::Hikmet->value => Tab::make('Hikmetler')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['inCategory' => [PoemCategory::Hikmet]])),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Yeni şiir')->extraAttributes(['data-test' => 'siir-ekle']),
            SiteOrderAction::make(
                enumClass: ContentOrder::class,
                current: static fn (): ContentOrder => Poem::listOrder(),
                save: static function (ContentOrder|WritingOrder $order): void {
                    if ($order instanceof ContentOrder) {
                        Poem::setListOrder($order);
                    }
                },
                settingKey: Poem::orderSettingKey(),
                modalDescription: 'Ziyaretçi listesindeki, okuma sayfasındaki önceki/sonraki bağlantılarındaki ve yönetim panelindeki varsayılan sıra. Elle sıra için tablodaki "Sırala" düğmesiyle şiirleri sürükleyip bırakın.',
                buttonTest: 'siir-siralama',
                submitTest: 'siir-siralama-kaydet',
            ),
        ];
    }
}
