<?php

declare(strict_types=1);

namespace App\Filament\Resources\Media\Pages;

use App\Filament\Resources\Media\MediaResource;
use App\Filament\Resources\Media\Tables\MediaTable;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

/**
 * @property Media $record
 */
final class EditMedia extends EditRecord
{
    #[\Override]
    protected static string $resource = MediaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label('Dosyayı aç')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): ?string => $this->record->url(), shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->record->url() !== null),
            MediaTable::deleteAction(),
            MediaTable::forceDeleteAction(),
            RestoreAction::make(),
        ];
    }
}
