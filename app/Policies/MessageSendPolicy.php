<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * WhatsApp gönderim emirleri (İG §4.7.4): etkin Editör ve Admin gönderir, zamanlar ve zamanlanmış emri iptal eder
 * (başvuru yönetiminin parçası; plan §4.9).
 */
final class MessageSendPolicy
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

    /** Zamanlanmış emri iptal etme. */
    public function update(User $user): bool
    {
        return $user->canManageContent();
    }

    public function delete(): bool
    {
        return false;
    }
}
