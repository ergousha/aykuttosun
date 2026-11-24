<?php

declare(strict_types=1);

namespace App\Filament\Resources\SitePages\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\SitePages\PageResource;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Sayfa düzenleme: önizleme (her şablon), sitede aç, sürüm geçmişi ve (sistem sayfası değilse) çöp kutusu
 * işlemleri (EditContentRecord; silme düğmeleri PagePolicy ile sistem sayfalarında görünmez).
 */
class EditPage extends EditContentRecord
{
    /** Sürüm geçmişinde alan adları. */
    public const array FIELD_LABELS = [
        'title' => 'Başlık',
        'nav_label' => 'Kısa ad',
        'subtitle' => 'Alt başlık / giriş metni',
        'meta_title' => 'Sekme ve paylaşım başlığı',
        'meta_description' => 'Arama motoru açıklaması',
        'fields' => 'Sayfa alanları',
        'body' => 'İçerik',
    ];

    #[\Override]
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        $actions = parent::getHeaderActions();

        foreach ($actions as $index => $action) {
            if ($action instanceof RevisionHistoryAction) {
                $actions[$index] = $action->fieldLabels(self::FIELD_LABELS);
            }
        }

        return [
            PreviewAction::make()->previewType(ContentType::Sayfa),
            Action::make('openOnSite')
                ->label('Sitede aç')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (Page $record): string => $record->path(), shouldOpenInNewTab: true)
                ->visible(fn (Page $record): bool => $record->isVisible() && ! $record->trashed())
                ->extraAttributes(['data-test' => 'sayfa-sitede-ac']),
            ...$actions,
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->extraAttributes(['data-test' => 'sayfa-kaydet']);
    }
}
