<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Açık rıza onay metni sürümleri (TG-SEC-14). Hukuki metin bir ayardır: yeni sürümü yalnızca etkin Admin açar
 * (plan §4.9). Editör sürümleri görebilir (başvurunun hangi metne onay verdiği). Sürümler değiştirilemez ve
 * silinemez (yalnızca eklenir).
 */
final class ConsentTextPolicy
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
        return $user->isActiveAdmin();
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
