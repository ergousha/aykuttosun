<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Site › Sayfalar (plan §4.9): sayfalar içeriktir; etkin Editör ve Admin yönetir, kalıcı silme yalnızca Admin
 * (ContentPolicy). Sistem sayfaları (biyografi, iletişim, uygulama rehberi) kimse tarafından silinemez: eski
 * adresler bu kayıtlara bağlıdır (K-C7-03). İletişim kanalları ayrı ve yalnızca Admin'dir (ContactChannelPolicy).
 */
final class PagePolicy extends ContentPolicy
{
    #[\Override]
    public function delete(User $user, Model $model): bool
    {
        return parent::delete($user, $model) && ! self::isSystemPage($model);
    }

    #[\Override]
    public function forceDelete(User $user, Model $model): bool
    {
        return parent::forceDelete($user, $model) && ! self::isSystemPage($model);
    }

    private static function isSystemPage(Model $model): bool
    {
        return $model instanceof Page && $model->isSystem();
    }
}
