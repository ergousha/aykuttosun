<?php

declare(strict_types=1);

namespace App\Filament\Content;

use App\Domain\Publishing\ContentStatus;
use App\Filament\Tables\AuditedReordering;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * İçerik tablolarının ortak parçaları (K-C0-04): yayın durumu rozeti (TG-APP-02, effectiveStatus), yayın
 * tarihi, durum ve çöp kutusu süzgeçleri, düzenle / çöp kutusuna at / geri yükle / kalıcı sil işlemleri ve toplu
 * karşılıkları. İşlemler policy'den geçer (TG-APP-01): kalıcı silme yalnızca Admin (ContentPolicy).
 *
 *     return ContentTable::configure($table, reorderModel: Saying::class)   // sıralanabilir: K-BD-04
 *         ->columns([
 *             TextColumn::make('title')->label('Başlık')->searchable(),
 *             ContentTable::statusColumn(),
 *             ContentTable::publishedAtColumn(),
 *         ]);
 *
 * Ek süzgeç/işlem gerekiyorsa listeyi genişletin: ->filters([...ContentTable::filters(), $ozel]).
 */
final class ContentTable
{
    /**
     * @param  class-string<Model>|null  $reorderModel  verilirse tablo sort_order ile sıralanabilir olur
     */
    public static function configure(Table $table, ?string $reorderModel = null): Table
    {
        $table->filters(self::filters())
            ->recordActions(self::recordActions())
            ->toolbarActions(self::bulkActions());

        return $reorderModel === null ? $table : self::reorderable($table, $reorderModel);
    }

    /**
     * Sıralanabilir tablo; sıralama denetim kaydı ve tam sayfa önbelleği yenilemesi yazar (K-BD-04).
     *
     * @param  class-string<Model>  $model
     */
    public static function reorderable(Table $table, string $model, string $column = 'sort_order'): Table
    {
        return $table->reorderable($column)
            ->afterReordering(AuditedReordering::for($model))
            ->defaultSort($column);
    }

    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('status')
            ->label('Durum')
            ->badge()
            ->state(static fn (Model $record): mixed => method_exists($record, 'effectiveStatus') ? $record->effectiveStatus() : $record->getAttribute('status'))
            ->sortable();
    }

    public static function publishedAtColumn(): TextColumn
    {
        return TextColumn::make('published_at')
            ->label('Yayın tarihi')
            ->dateTime('d.m.Y H:i')
            ->placeholder('—')
            ->sortable();
    }

    /**
     * @return list<BaseFilter>
     */
    public static function filters(): array
    {
        return [self::statusFilter(), self::trashedFilter()];
    }

    /**
     * Durum süzgeci panelde görünen durumla (effectiveStatus) aynı sonucu verir: tarihi gelmiş Zamanlanmış
     * kayıt "Yayında"dadır.
     */
    public static function statusFilter(): SelectFilter
    {
        return SelectFilter::make('status')
            ->label('Durum')
            ->options(ContentStatus::options())
            ->query(static function (Builder $query, array $data): void {
                $status = ContentStatus::tryFrom(is_string($data['value'] ?? null) ? $data['value'] : '');

                if (! $status instanceof ContentStatus) {
                    return;
                }

                $column = $query->qualifyColumn('status');
                $date = $query->qualifyColumn('published_at');

                match ($status) {
                    ContentStatus::Published => $query->whereIn($column, ContentStatus::visibleValues())
                        ->whereNotNull($date)
                        ->where($date, '<=', Carbon::now()),
                    ContentStatus::Scheduled => $query->where($column, ContentStatus::Scheduled->value)
                        ->where(static fn (Builder $inner): Builder => $inner->whereNull($date)->orWhere($date, '>', Carbon::now())),
                    default => $query->where($column, $status->value),
                };
            });
    }

    public static function trashedFilter(): TrashedFilter
    {
        return TrashedFilter::make()->label('Çöp kutusu');
    }

    /**
     * @return list<Action>
     */
    public static function recordActions(): array
    {
        return [
            EditAction::make(),
            DeleteAction::make(),
            RestoreAction::make(),
            ForceDeleteAction::make(),
        ];
    }

    /**
     * @return list<BulkActionGroup>
     */
    public static function bulkActions(): array
    {
        return [
            BulkActionGroup::make([
                DeleteBulkAction::make(),
                RestoreBulkAction::make(),
                ForceDeleteBulkAction::make(),
            ]),
        ];
    }
}
