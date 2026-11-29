<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * İçerik modüllerinin policy tabanı (docs/uygulama-plani.md §4.9). Etkin Editör ve Admin içerikleri
 * görür, ekler, düzenler, çöp kutusuna atar ve geri yükler; kalıcı silme yalnızca Admin'dir.
 *
 * Modül policy'si: final class ArticlePolicy extends ContentPolicy {} — Laravel model adından otomatik bulur.
 * Filament toplu işlemleri için *Any metotları da tanımlıdır.
 */
abstract class ContentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function view(User $user, Model $model): bool
    {
        return $user->canManageContent();
    }

    public function create(User $user): bool
    {
        return $user->canManageContent();
    }

    public function update(User $user, Model $model): bool
    {
        return $user->canManageContent();
    }

    public function reorder(User $user): bool
    {
        return $user->canManageContent();
    }

    public function delete(User $user, Model $model): bool
    {
        return $user->canManageContent();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function restore(User $user, Model $model): bool
    {
        return $user->canManageContent();
    }

    public function restoreAny(User $user): bool
    {
        return $user->canManageContent();
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return $user->canManageContent() && $user->isAdmin();
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->canManageContent() && $user->isAdmin();
    }
}
