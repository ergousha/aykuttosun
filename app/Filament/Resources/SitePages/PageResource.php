<?php

declare(strict_types=1);

namespace App\Filament\Resources\SitePages;

use App\Domain\Pages\PageTemplate;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\NavigationGroup;
use App\Filament\Resources\SitePages\Pages\CreatePage;
use App\Filament\Resources\SitePages\Pages\EditPage;
use App\Filament\Resources\SitePages\Pages\ListPages;
use App\Filament\Resources\SitePages\Schemas\PageForm;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Site › Sayfalar (plan §6, İG §4.8): biyografi, iletişim, uygulama rehberi ve genel sayfalar. Etkin Editör ve
 * Admin yönetir; kalıcı silme yalnızca Admin; sistem sayfaları silinemez (PagePolicy). İletişim kanallarının
 * kendisi Site › İletişim Kanalları'ndadır (yalnızca Admin).
 */
class PageResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = Page::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Site;

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $modelLabel = 'Sayfa';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Sayfalar';

    #[\Override]
    protected static ?string $slug = 'sayfalar';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return PageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table)
            ->columns([
                TextColumn::make('title')
                    ->label('Başlık')
                    ->description(static fn (Page $record): string => $record->path())
                    ->searchable()
                    ->sortable(),
                TextColumn::make('template')->label('Şablon')->badge()->sortable(),
                TextColumn::make('sort_order')->label('Sıra')->sortable()->toggleable(),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
                TextColumn::make('updated_at')->label('Son düzenleme')->dateTime('d.m.Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ...ContentTable::filters(),
                SelectFilter::make('template')->label('Şablon')->options(PageTemplate::class),
            ])
            // Sistem sayfaları silinemez: toplu silmede seçilemez, her kayıt ayrıca policy'den geçer.
            ->checkIfRecordIsSelectableUsing(static fn (Page $record): bool => ! $record->isSystem())
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make()->authorizeIndividualRecords('forceDelete'),
                ]),
            ])
            ->defaultSort('title');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
