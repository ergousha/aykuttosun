<?php

declare(strict_types=1);

namespace App\Filament\Resources\Writings\Pages;

use App\Domain\Content\ContentOrder;
use App\Domain\Writings\WritingOrder;
use App\Filament\Content\CreateDraftFromPdfAction;
use App\Filament\Content\SiteOrderAction;
use App\Filament\Resources\Writings\WritingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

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
            SiteOrderAction::make(
                enumClass: WritingOrder::class,
                current: static fn (): WritingOrder => $model::listOrder(),
                save: static function (ContentOrder|WritingOrder $order) use ($model): void {
                    if ($order instanceof WritingOrder) {
                        $model::setListOrder($order);
                    }
                },
                settingKey: $model::orderSettingKey(),
                modalDescription: 'Ziyaretçi listesindeki ve okuma sayfasındaki önceki/sonraki sırası. Elle sıra için tablodaki "Sırala" düğmesiyle yazıları sürükleyip bırakın.',
                buttonTest: 'yazi-siralama',
                submitTest: 'yazi-siralama-kaydet',
            ),
        ];
    }
}
