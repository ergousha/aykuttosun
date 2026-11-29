<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use SensitiveParameter;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Ad Soyad')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-posta')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role.label')
                    ->label('Rol')
                    ->badge(),
                IconColumn::make('is_active')
                    ->label('Etkin')
                    ->boolean(),
                IconColumn::make('two_factor')
                    ->label('İki adımlı doğrulama')
                    ->state(fn (User $record): bool => $record->hasAppAuthentication())
                    ->boolean(),
                TextColumn::make('last_login_at')
                    ->label('Son giriş')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('Hiç giriş yapmadı')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Eklenme')
                    ->dateTime('d.m.Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('role')
                    ->label('Rol')
                    ->relationship('role', 'label'),
                TernaryFilter::make('is_active')
                    ->label('Etkin'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('deactivate')
                    ->label('Devre dışı bırak')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Kullanıcı panele giremez ve açık oturumları hemen kapatılır.')
                    ->visible(fn (User $record): bool => $record->is_active && self::actorCan('deactivate', $record))
                    ->action(fn (User $record) => $record->update(['is_active' => false]))
                    ->successNotificationTitle('Kullanıcı devre dışı bırakıldı.'),
                Action::make('activate')
                    ->label('Etkinleştir')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => ! $record->is_active && self::actorCan('deactivate', $record))
                    ->action(fn (User $record) => $record->update(['is_active' => true]))
                    ->successNotificationTitle('Kullanıcı etkinleştirildi.'),
                Action::make('sendPasswordResetLink')
                    ->label('Parola sıfırlama bağlantısı gönder')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->requiresConfirmation()
                    ->modalDescription('Kullanıcının e-posta adresine 60 dakika geçerli, tek kullanımlık bir bağlantı gönderilir.')
                    ->visible(fn (User $record): bool => $record->is_active && self::actorCan('update', $record))
                    ->action(fn (User $record) => self::sendPasswordResetLink($record)),
            ]);
    }

    private static function sendPasswordResetLink(User $user): void
    {
        $status = Password::broker(Filament::getAuthPasswordBroker())->sendResetLink(
            ['email' => $user->email],
            function (CanResetPassword $user, #[SensitiveParameter] string $token): void {
                if (! $user instanceof User) {
                    return;
                }

                $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                $notification->url = Filament::getResetPasswordUrl($token, $user);

                $user->notify($notification);
            },
        );

        $sent = $status === Password::RESET_LINK_SENT;

        Notification::make()
            ->title($sent ? 'Parola sıfırlama bağlantısı gönderildi.' : 'Bağlantı gönderilemedi. Bir dakika sonra tekrar deneyin.')
            ->status($sent ? 'success' : 'danger')
            ->send();
    }

    private static function actorCan(string $ability, User $record): bool
    {
        $actor = Auth::user();

        return $actor instanceof User && $actor->can($ability, $record);
    }
}
