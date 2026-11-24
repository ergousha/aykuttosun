<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Kullanıcı yönetimi (TG-APP-01, docs/uygulama-plani.md §4.9): yalnızca etkin Yönetici. Kullanıcılar silinmez,
 * devre dışı bırakılır (içerik ve denetim kayıtları kullanıcıya bağlı kalır). Yönetici kendi rolünü değiştiremez
 * ve kendini devre dışı bırakamaz; böylece panelde her zaman en az bir etkin Yönetici kalır.
 */
final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function view(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function update(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    /**
     * Rol değiştirme ve devre dışı bırakma: yalnızca başka bir kullanıcı için.
     */
    public function changeRole(User $user, User $model): bool
    {
        return $user->isActiveAdmin() && ! $user->is($model);
    }

    public function deactivate(User $user, User $model): bool
    {
        return $user->isActiveAdmin() && ! $user->is($model);
    }

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }

    public function restore(): bool
    {
        return false;
    }

    public function forceDelete(): bool
    {
        return false;
    }

    public function forceDeleteAny(): bool
    {
        return false;
    }
}
