<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Site üyeleri (#64, TG-SEC-15): Etkin Editör ve Admin listeyi görür ve üyeyi engelleyip açabilir;
 * KVKK dışa aktarma (JSON) ve anonimleştirme (verisini sil) yalnızca etkin Admin'in yetkisindedir.
 */
final class MemberPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function view(User $user): bool
    {
        return $user->canManageContent();
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function toggleBlock(User $user, Model $member): bool
    {
        return $user->canManageContent() && (! $member instanceof Member || ! $member->isAnonymized());
    }

    public function exportData(User $user, Model $member): bool
    {
        return $user->isActiveAdmin() && (! $member instanceof Member || ! $member->isAnonymized());
    }

    public function erase(User $user, Model $member): bool
    {
        return $user->isActiveAdmin() && (! $member instanceof Member || ! $member->isAnonymized());
    }

    public function delete(User $user, Model $member): bool
    {
        return $this->erase($user, $member);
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
