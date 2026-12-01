<?php

declare(strict_types=1);

namespace App\Filament\Resources\SitePages\Pages;

use App\Domain\Pages\PageTemplate;
use App\Filament\Resources\SitePages\PageResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPages extends ListRecords
{
    #[\Override]
    protected static string $resource = PageResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'tumu' => Tab::make('Tümü'),
            'tefekkurilik' => Tab::make('Tefekkürîlik')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->whereIn('template', [
                    PageTemplate::Tefekkurilik->value,
                    PageTemplate::TefekkurilikAlt->value,
                ])),
            'genel' => Tab::make('Genel sayfalar')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->where('template', PageTemplate::General->value)),
            'sistem' => Tab::make('Sistem sayfaları')
                ->modifyQueryUsing(static fn (Builder $query): Builder => $query->whereIn('template', array_map(
                    static fn (PageTemplate $template): string => $template->value,
                    PageTemplate::systemCases(),
                ))),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createTefekkurilikTab')
                ->label('Yeni Tefekkürîlik sekmesi')
                ->url(PageResource::getUrl('create', ['sablon' => PageTemplate::TefekkurilikAlt->value]))
                ->color('gray')
                ->extraAttributes(['data-test' => 'tefekkurilik-sekme-ekle']),
            CreateAction::make()->label('Yeni sayfa')->extraAttributes(['data-test' => 'sayfa-ekle']),
        ];
    }
}
