<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Etkinlikler › Engellenen E-postalar (#64): etkin Editör ve Admin yönetir.
 */
final class BlockedEmailPolicy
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
