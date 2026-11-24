<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

/**
 * @property User $record
 */
class EditUser extends EditRecord
{
    #[\Override]
    protected static string $resource = UserResource::class;

    /**
     * Rol ve etkinlik alanları formda kilitli olsa da sunucuda da denetlenir: Yönetici kendi rolünü
     * değiştiremez ve kendini devre dışı bırakamaz (UserPolicy::changeRole/deactivate).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $actor = Auth::user();

        if (! $actor instanceof User || ! $actor->can('changeRole', $this->record)) {
            unset($data['role_id']);
        }

        if (! $actor instanceof User || ! $actor->can('deactivate', $this->record)) {
            unset($data['is_active']);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
