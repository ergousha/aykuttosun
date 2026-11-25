<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Katılımcılar (müdavim tanıma, TG-SEC-15). Etkin Editör ve Admin görür (başvuruyu değerlendirirken geçmiş
 * katılımı). Kişinin TÜM verisini dışa aktarmak ve silmek (anonimleştirmek) yalnızca Admin'dir (TG-SEC-15).
 * Katılımcı satırı elle eklenmez/düzenlenmez: başvurulardan türer (EventRegistration).
 */
final class ParticipantPolicy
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

    /** Kişinin tüm verisini dışa aktarma (TG-SEC-15). */
    public function exportData(User $user, Model $participant): bool
    {
        return $user->isActiveAdmin() && (! $participant instanceof Participant || ! $participant->isAnonymized());
    }

    /** Kişinin verisini silme = hemen anonimleştirme (ParticipantAnonymizer, TG-SEC-15). */
    public function erase(User $user, Model $participant): bool
    {
        return $user->isActiveAdmin() && (! $participant instanceof Participant || ! $participant->isAnonymized());
    }

    public function delete(User $user, Model $participant): bool
    {
        return $this->erase($user, $participant);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
