<?php

declare(strict_types=1);

namespace App\Filament\Resources\Writings\Pages;

use App\Domain\Writings\WritingOrder;
use App\Filament\Content\CreateDraftFromPdfAction;
use App\Filament\Resources\Writings\WritingResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/**
 * Makale/deneme listesi: yeni yazı, PDF'ten taslak (TG-APP-09; kaynak PDF yazıya bağlanır, "PDF olarak indir") ve
 * sitedeki liste sırası (tarih / elle sıra). Elle sıra tablodaki "Sırala" düğmesiyle sürükle-bırak yapılır
 * (AuditedReordering, K-BD-04).
 */
abstract class ListWritings extends ListRecords
{
    protected function getHeaderActions(): array
    {
        /** @var class-string<WritingResource> $resource */
        $resource = static::getResource();
        $model = $resource::writingModel();

        return [
            CreateAction::make()->extraAttributes(['data-test' => 'yazi-yeni']),
            CreateDraftFromPdfAction::make()->contentType($resource::contentType())->attachPdf(),
            Action::make('listOrder')
                ->label(static fn (): string => 'Sitede sıralama: '.($model::listOrder() === WritingOrder::Manual ? 'elle' : 'tarih'))
                ->icon(Heroicon::OutlinedArrowsUpDown)
                ->color('gray')
                ->authorize('reorder')
                ->modalHeading('Sitede sıralama')
                ->modalDescription('Ziyaretçi listesindeki ve okuma sayfasındaki önceki/sonraki sırası. Elle sıra için tablodaki "Sırala" düğmesiyle yazıları sürükleyip bırakın.')
                ->fillForm(static fn (): array => ['order' => $model::listOrder()->value])
                ->schema([
                    Radio::make('order')
                        ->label('Liste sırası')
                        ->options(WritingOrder::class)
                        ->required(),
                ])
                ->modalSubmitActionLabel('Kaydet')
                ->modalSubmitAction(static fn (Action $action): Action => $action->extraAttributes(['data-test' => 'yazi-siralama-kaydet']))
                ->action(static function (array $data) use ($model): void {
                    $order = $data['order'] ?? null;
                    $order = $order instanceof WritingOrder ? $order : WritingOrder::tryFrom(is_string($order) ? $order : '');

                    if (! $order instanceof WritingOrder) {
                        return;
                    }

                    $model::setListOrder($order);

                    Notification::make()->success()->title('Sıralama kaydedildi')->body($order->getLabel())->send();
                })
                ->extraAttributes(['data-test' => 'yazi-siralama']),
        ];
    }
}
