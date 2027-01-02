<?php

declare(strict_types=1);

namespace App\Filament\Resources\PressPublications\Pages;

use App\Domain\Content\ContentOrder;
use App\Domain\Press\PressMedium;
use App\Domain\Writings\WritingOrder;
use App\Filament\Content\SiteOrderAction;
use App\Filament\Resources\PressPublications\PressPublicationResource;
use App\Models\PressPublication;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPressPublications extends ListRecords
{
    #[\Override]
    protected static string $resource = PressPublicationResource::class;

    #[\Override]
    public function getSubheading(): string
    {
        return PressMedium::ALL_SUBTITLE;
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'tumu' => Tab::make('Tümü'),
            PressMedium::Magazine->value => Tab::make(PressMedium::Magazine->pluralLabel())
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['inMedium' => [PressMedium::Magazine]])),
            PressMedium::Newspaper->value => Tab::make(PressMedium::Newspaper->pluralLabel())
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['inMedium' => [PressMedium::Newspaper]])),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Yeni Kayıt Ekle')
                ->url(fn (): string => $this->createUrl())
                ->extraAttributes(['data-test' => 'basinda-ekle']),
            SiteOrderAction::make(
                enumClass: ContentOrder::class,
                current: static fn (): ContentOrder => PressPublication::listOrder(),
                save: static function (ContentOrder|WritingOrder $order): void {
                    if ($order instanceof ContentOrder) {
                        PressPublication::setListOrder($order);
                    }
                },
                settingKey: PressPublication::orderSettingKey(),
                modalDescription: 'Ziyaretçi listesindeki, ayrıntı sayfasındaki önceki/sonraki bağlantılarındaki ve yönetim panelindeki varsayılan sıra. Elle sıra için tablodaki "Sırala" düğmesiyle kayıtları sürükleyip bırakın.',
                buttonTest: 'basinda-siralama',
                submitTest: 'basinda-siralama-kaydet',
            ),
        ];
    }

    private function createUrl(): string
    {
        $medium = PressMedium::tryFrom((string) $this->activeTab);

        return $medium instanceof PressMedium
            ? PressPublicationResource::getUrl('create', ['medium' => $medium->value])
            : PressPublicationResource::getUrl('create');
    }
}
