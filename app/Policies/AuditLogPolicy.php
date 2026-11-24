<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Denetim kaydı (TG-SEC-06): yalnızca etkin Yönetici görür. Kayıtlar yalnızca eklenir (TG-DB-09); panelden
 * ekleme, düzenleme veya silme yoktur.
 */
final class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function view(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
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
