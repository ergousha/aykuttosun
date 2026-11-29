<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Başvurular (İG §4.7.3, plan §4.9). Etkin Editör ve Admin listeler, elle ekler, durumunu değiştirir (onay,
 * red, yedek, iptal; onay CapacityGuard ile), aktarır ve listeyi dışa aktarır (CSV/XLSX). Başvuruyu SİLMEK kişisel
 * verinin silinmesidir ve yalnızca Admin'indir (TG-SEC-15); editör "İptal Edildi" durumunu kullanır. Anonimleştirilmiş
 * başvuru düzenlenemez.
 */
final class EventRegistrationPolicy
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

    public function update(User $user, Model $registration): bool
    {
        return $user->canManageContent() && (! $registration instanceof EventRegistration || ! $registration->isAnonymized());
    }

    /** Toplu onay, aktarma ("Seçilenleri Onayla", "Önceki haftadan aktar"). */
    public function updateAny(User $user): bool
    {
        return $user->canManageContent();
    }

    /** Katılımcı listesini CSV/XLSX olarak dışa aktarma (İG §4.7.3). */
    public function export(User $user): bool
    {
        return $user->canManageContent();
    }

    public function delete(User $user): bool
    {
        return $user->canManageContent() && $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canManageContent() && $user->isAdmin();
    }
}
