<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Mesaj iletim kayıtları (İG §4.7.5): etkin Editör ve Admin görür; kayıtlar yalnızca gönderim modülünce yazılır
 * (panelden oluşturma, düzenleme ve silme yok).
 */
final class MessageDeliveryPolicy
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

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
