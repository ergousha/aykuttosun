<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContactChannels;

use App\Filament\NavigationGroup;
use App\Filament\Resources\ContactChannels\Pages\CreateContactChannel;
use App\Filament\Resources\ContactChannels\Pages\EditContactChannel;
use App\Filament\Resources\ContactChannels\Pages\ListContactChannels;
use App\Filament\Resources\ContactChannels\Schemas\ContactChannelForm;
use App\Filament\Resources\ContactChannels\Tables\ContactChannelsTable;
use App\Filament\Support\GlobalSearchInMenuOrder;
use App\Models\ContactChannel;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Site › İletişim Kanalları (TG-APP-20, İG 4.8). Yalnızca Admin (ContactChannelPolicy).
 */
class ContactChannelResource extends Resource
{
    use GlobalSearchInMenuOrder;

    #[\Override]
    protected static ?string $model = ContactChannel::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Site;

    #[\Override]
    protected static ?int $navigationSort = 30;

    #[\Override]
    protected static ?string $modelLabel = 'İletişim kanalı';

    #[\Override]
    protected static ?string $pluralModelLabel = 'İletişim Kanalları';

    #[\Override]
    protected static ?string $slug = 'iletisim-kanallari';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return ContactChannelForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContactChannelsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContactChannels::route('/'),
            'create' => CreateContactChannel::route('/create'),
            'edit' => EditContactChannel::route('/{record}/edit'),
        ];
    }
}
