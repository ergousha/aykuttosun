<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Etkinlikler › Engellenenler (İG §4.7.3, plan §6). Başvuru yönetiminin parçasıdır; etkin Editör ve Admin ekler,
 * düzenler ve kaldırır (plan §4.9: Editör kullanıcı/ayar/menü/yedek/iletişim kanalı/logolar dışında her şeyi yapar).
 */
final class BlockedNumberPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function view(User $user): bool
    {
        return $user->canManageContent();
    }

    public function create(User $user): bool
    {
        return $user->canManageContent();
    }

    public function update(User $user): bool
    {
        return $user->canManageContent();
    }

    public function delete(User $user): bool
    {
        return $user->canManageContent();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canManageContent();
    }
}
