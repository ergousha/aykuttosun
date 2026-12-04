<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmailDelivery;
use App\Models\User;

/**
 * E-posta gönderim günlüğü yetkisi (#65): etkin Editör ve Admin görür ve yeniden gönderir; silme/doğrudan oluşturma kapalıdır.
 */
class EmailDeliveryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function view(User $user, EmailDelivery $delivery): bool
    {
        return $user->canManageContent();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, EmailDelivery $delivery): bool
    {
        return $user->canManageContent();
    }

    public function delete(User $user, EmailDelivery $delivery): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
