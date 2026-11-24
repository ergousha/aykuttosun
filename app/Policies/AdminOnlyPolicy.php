<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Yalnızca etkin Admin'in yönettiği kayıtların policy tabanı (docs/uygulama-plani.md §4.9): menüler, iletişim
 * kanalları, ayarlar, logolar … Editör bu kayıtları panelde görmez ve değiştiremez.
 */
abstract class AdminOnlyPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allowed($user);
    }

    public function view(User $user, Model $model): bool
    {
        return $this->allowed($user);
    }

    public function create(User $user): bool
    {
        return $this->allowed($user);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->allowed($user);
    }

    public function reorder(User $user): bool
    {
        return $this->allowed($user);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->allowed($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->allowed($user);
    }

    protected function allowed(User $user): bool
    {
        return $user->is_active && $user->isAdmin();
    }
}
