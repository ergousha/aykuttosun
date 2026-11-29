<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Etkinlikler › Mesaj Şablonları (İG §4.7.4, §6; docs/kararlar.md K-D2-07). Şablon Meta'da onaylı adla birebir eşleşmeli
 * ve her mesaj ücretlidir (TG §12): şablonları yalnızca etkin Admin ekler, değiştirir ve siler ("Meta şablon onayları
 * Admin'in sorumluluğunda"). Etkin Editör listeyi görür, gönderirken seçer ve önizler.
 */
final class MessageTemplatePolicy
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
        return $this->admin($user);
    }

    public function update(User $user): bool
    {
        return $this->admin($user);
    }

    public function delete(User $user): bool
    {
        return $this->admin($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->admin($user);
    }

    private function admin(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }
}
