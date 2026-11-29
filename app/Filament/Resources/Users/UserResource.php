<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users;

use App\Filament\NavigationGroup;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Kullanıcılar (TG-APP-01, docs/uygulama-plani.md §4.9): yalnızca Yönetici (App\Policies\UserPolicy).
 * Kullanıcı ekleme, düzenleme, rol atama, devre dışı bırakma ve parola sıfırlama bağlantısı gönderme.
 * Rol ve etkinlik değişiklikleri denetim kaydına yazılır (User modeli Auditable).
 */
class UserResource extends Resource
{
    #[\Override]
    protected static ?string $model = User::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Administration;

    #[\Override]
    protected static ?int $navigationSort = 10;

    /** Kullanıcılar genel aramada yok (kişisel veri; liste ekranında aranır, K-CD2-01). */
    #[\Override]
    protected static bool $isGloballySearchable = false;

    #[\Override]
    protected static ?string $modelLabel = 'kullanıcı';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Kullanıcılar';

    #[\Override]
    protected static ?string $navigationLabel = 'Kullanıcılar';

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
