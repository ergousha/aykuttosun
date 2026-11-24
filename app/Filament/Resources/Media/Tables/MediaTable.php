<?php

declare(strict_types=1);

namespace App\Filament\Resources\Media\Tables;

use App\Domain\Media\MediaInUse;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Medya listesi: ızgara (varsayılan) veya liste görünümü, türe/duruma/kullanıma göre süzme.
 * Kullanımdaki dosya silinemez; toplu silmede bu dosyalar atlanır ve bildirilir.
 */
final class MediaTable
{
    public static function configure(Table $table): Table
    {
        $livewire = $table->getLivewire();
        $grid = ! $livewire instanceof ListMedia || $livewire->isGridLayout();

        return $table
            ->columns($grid ? self::gridColumns() : self::listColumns())
            ->contentGrid($grid ? ['default' => 2, 'md' => 3, 'xl' => 5] : null)
            ->defaultSort('created_at', 'desc')
            ->paginated($grid ? [15, 30, 60] : [25, 50, 100])
            ->headerActions([
                Action::make('gridLayout')
                    ->label('Izgara')
                    ->icon(Heroicon::OutlinedSquares2x2)
                    ->color($grid ? 'primary' : 'gray')
                    ->visible($livewire instanceof ListMedia)
                    ->action(static fn (ListMedia $livewire) => $livewire->setLayout(ListMedia::LAYOUT_GRID)),
                Action::make('listLayout')
                    ->label('Liste')
                    ->icon(Heroicon::OutlinedListBullet)
                    ->color($grid ? 'gray' : 'primary')
                    ->visible($livewire instanceof ListMedia)
                    ->action(static fn (ListMedia $livewire) => $livewire->setLayout(ListMedia::LAYOUT_LIST)),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Tür')
                    ->options(MediaType::options()),
                SelectFilter::make('status')
                    ->label('Durum')
                    ->options(self::statusOptions()),
                TernaryFilter::make('in_use')
                    ->label('Kullanım')
                    ->placeholder('Tümü')
                    ->trueLabel('İçeriklerde kullanılanlar')
                    ->falseLabel('Kullanılmayanlar')
                    ->queries(
                        true: static fn (Builder $query): Builder => $query->has('usages'),
                        false: static fn (Builder $query): Builder => $query->doesntHave('usages'),
                    ),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                self::deleteAction(),
                RestoreAction::make(),
                self::forceDeleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->action(static function (Collection $records): void {
                            self::deleteMany($records, force: false);
                        }),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()
                        ->action(static function (Collection $records): void {
                            self::deleteMany($records, force: true);
                        }),
                ]),
            ]);
    }

    public static function deleteAction(): DeleteAction
    {
        $action = DeleteAction::make();
        self::guardInUse($action);

        return $action;
    }

    public static function forceDeleteAction(): ForceDeleteAction
    {
        $action = ForceDeleteAction::make();
        self::guardInUse($action);

        return $action;
    }

    private static function guardInUse(DeleteAction|ForceDeleteAction $action): void
    {
        $action
            ->disabled(static fn (Media $record): bool => self::inUse($record))
            ->tooltip(static fn (Media $record): ?string => self::inUse($record)
                ? 'Bu dosya içeriklerde kullanılıyor; silmeden önce içeriklerden kaldırın.'
                : null)
            ->before(static function (DeleteAction|ForceDeleteAction $action, Media $record): void {
                if ($record->isInUse()) {
                    Notification::make()
                        ->danger()
                        ->title('Dosya silinemedi')
                        ->body(MediaInUse::make($record->displayName(), $record->usageOwners()->count())->getMessage())
                        ->send();

                    $action->cancel();
                }
            });
    }

    private static function inUse(Media $record): bool
    {
        $count = $record->getAttribute('usages_count');

        // Liste sorgusu bağ sayısını getirir; yalnızca bağı olan kayıtta sahipler tek tek denetlenir.
        return (! is_numeric($count) || (int) $count > 0) && $record->isInUse();
    }

    /**
     * @param  Collection<int, Media>  $records
     */
    private static function deleteMany(Collection $records, bool $force): void
    {
        $deleted = 0;
        $blocked = [];

        foreach ($records as $record) {
            try {
                $force ? $record->forceDelete() : $record->delete();
                $deleted++;
            } catch (MediaInUse) {
                $blocked[] = $record->displayName();
            }
        }

        if ($deleted > 0) {
            Notification::make()->success()->title($deleted.' dosya silindi.')->send();
        }

        if ($blocked !== []) {
            Notification::make()
                ->warning()
                ->title(count($blocked).' dosya kullanımda olduğu için silinmedi')
                ->body(implode(', ', $blocked))
                ->persistent()
                ->send();
        }
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];

        foreach (MediaStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    /**
     * @return list<Stack>
     */
    private static function gridColumns(): array
    {
        return [
            Stack::make([
                ViewColumn::make('preview')
                    ->view('filament.media.preview-cell'),
                TextColumn::make('title')
                    ->label('Başlık')
                    ->weight(FontWeight::SemiBold)
                    ->limit(40)
                    ->searchable(['title', 'original_name', 'alt'])
                    ->sortable(),
                TextColumn::make('summary')
                    ->state(static fn (Media $record): string => self::summary($record))
                    ->color('gray')
                    ->size('xs'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(static fn (MediaStatus $state): string => $state->label())
                    ->color(static fn (MediaStatus $state): string => $state->color())
                    ->hidden(static fn (?Media $record): bool => $record instanceof Media && $record->status === MediaStatus::Ready),
            ])->space(2),
        ];
    }

    /**
     * @return list<ViewColumn|TextColumn>
     */
    private static function listColumns(): array
    {
        return [
            ViewColumn::make('preview')
                ->label('Önizleme')
                ->view('filament.media.preview-cell'),
            TextColumn::make('title')
                ->label('Başlık')
                ->description(static fn (Media $record): string => $record->original_name)
                ->weight(FontWeight::SemiBold)
                ->searchable(['title', 'original_name', 'alt'])
                ->sortable(),
            TextColumn::make('type')
                ->label('Tür')
                ->badge()
                ->formatStateUsing(static fn (MediaType $state): string => $state->label()),
            TextColumn::make('status')
                ->label('Durum')
                ->badge()
                ->formatStateUsing(static fn (MediaStatus $state): string => $state->label())
                ->color(static fn (MediaStatus $state): string => $state->color()),
            TextColumn::make('details')
                ->label('Ayrıntı')
                ->state(static fn (Media $record): string => self::summary($record)),
            TextColumn::make('usages_count')
                ->label('Kullanım')
                ->numeric()
                ->sortable(),
            TextColumn::make('created_at')
                ->label('Yüklenme')
                ->dateTime('d.m.Y H:i')
                ->sortable(),
        ];
    }

    private static function summary(Media $record): string
    {
        $parts = [$record->type->label(), $record->humanSize()];

        if ($record->width !== null && $record->height !== null) {
            $parts[] = $record->width.'×'.$record->height;
        }

        $duration = $record->humanDuration();

        if ($duration !== null) {
            $parts[] = $duration;
        }

        if ($record->page_count !== null) {
            $parts[] = $record->page_count.' sayfa';
        }

        return implode(' · ', $parts);
    }
}
