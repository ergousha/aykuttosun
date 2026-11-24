<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use App\Domain\Access\RoleName;
use App\Models\Role;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use SensitiveParameter;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Hesap')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Ad Soyad')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('E-posta')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Select::make('role_id')
                            ->label('Rol')
                            ->relationship('role', 'label')
                            ->default(fn (): int => Role::idFor(RoleName::Editor))
                            ->required()
                            ->disabled(fn (?User $record): bool => ! self::actorCan('changeRole', $record))
                            ->helperText(fn (?User $record): string => self::actorCan('changeRole', $record)
                                ? 'Editör içerikleri yönetir; Yönetici ek olarak kullanıcıları, ayarları ve yedekleri yönetir.'
                                : 'Kendi rolünüzü değiştiremezsiniz.'),
                        Toggle::make('is_active')
                            ->label('Etkin')
                            ->default(true)
                            ->disabled(fn (?User $record): bool => ! self::actorCan('deactivate', $record))
                            ->helperText('Devre dışı kullanıcı panele giremez; açık oturumları kapatılır.'),
                    ]),
                Section::make(fn (string $operation): string => $operation === 'create' ? 'Parola' : 'Parola değiştir')
                    ->description(fn (string $operation): string => $operation === 'create'
                        ? 'En az 12 karakter; bilinen sızıntılarda yer alan parolalar kabul edilmez. Kullanıcıya listeden parola sıfırlama bağlantısı da gönderebilirsiniz.'
                        : 'Boş bırakılırsa parola değişmez. Değişirse kullanıcının açık oturumları kapatılır.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('password')
                            ->label(fn (string $operation): string => $operation === 'create' ? 'Parola' : 'Yeni parola')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->rule(Password::default())
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (#[SensitiveParameter] ?string $state): bool => filled($state))
                            ->same('passwordConfirmation'),
                        TextInput::make('passwordConfirmation')
                            ->label('Parola tekrarı')
                            ->password()
                            ->autocomplete('new-password')
                            ->required(fn (Get $get): bool => filled($get('password')))
                            ->dehydrated(false),
                    ]),
            ]);
    }

    /**
     * Yeni kayıtta (record yok) rol ve etkinlik serbesttir; mevcut kayıtta policy karar verir.
     */
    private static function actorCan(string $ability, ?User $record): bool
    {
        $actor = Auth::user();

        return ! $record instanceof User || ($actor instanceof User && $actor->can($ability, $record));
    }
}
