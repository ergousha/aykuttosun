<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContactChannels\Tables;

use App\Domain\Site\ContactGroup;
use App\Filament\Tables\AuditedReordering;
use App\Models\ContactChannel;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class ContactChannelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            // Sıralama model olaylarını tetiklemez: denetim kaydı ve sayfa önbelleği elle (K-BD-04).
            ->afterReordering(AuditedReordering::for(ContactChannel::class))
            ->defaultSort('sort_order')
            ->defaultGroup(Group::make('group')->label('Sütun')->collapsible())
            ->groupingSettingsHidden()
            ->paginated(false)
            ->columns([
                TextColumn::make('label')->label('Başlık')->searchable(),
                TextColumn::make('type')->label('Tür')->badge(),
                TextColumn::make('handle')->label('Kısa metin')->placeholder('—'),
                ToggleColumn::make('show_in_footer')->label('Sayfa altında'),
                ToggleColumn::make('is_active')->label('Yayında'),
            ])
            ->filters([
                SelectFilter::make('group')->label('Sütun')->options(ContactGroup::class),
            ])
            ->recordActions([
                EditAction::make()->extraAttributes(['data-test' => 'contact-channel-edit']),
                DeleteAction::make()->extraAttributes(['data-test' => 'contact-channel-delete']),
            ]);
    }
}
