<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\RegistrationStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Sadeleştirilmiş başvuru onay servisi (#65, TG-APP-16; kontenjan ve yedek liste kaldırılmıştır).
 * Onaylanan her başvuru için EventRegistration::saved kancası üzerinden EventRegistrationApprovedMail otomatik kuyruğa alınır.
 */
final readonly class RegistrationApprover
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Tek başvuruyu onaylar. Zaten onaylı veya anonimleştirilmişse false döner.
     */
    public function approve(EventRegistration $registration, ?User $by = null, ?string $note = null): bool
    {
        $summary = $this->approveMany($registration->event_id, [$registration->id], $by, $note);
        $registration->refresh();

        return $summary['approved'] > 0;
    }

    /**
     * Verilen başvuruları başvuru sırasıyla (created_at, id) onaylar.
     *
     * @param  iterable<EventRegistration|int>  $registrations
     * @return array{approved: int, unchanged: int}
     */
    public function approveMany(Event|int $event, iterable $registrations, ?User $by = null, ?string $note = null): array
    {
        $eventId = $event instanceof Event ? $event->id : $event;
        $ids = [];

        foreach ($registrations as $registration) {
            $ids[] = $registration instanceof EventRegistration ? $registration->id : $registration;
        }

        if ($ids === []) {
            return ['approved' => 0, 'unchanged' => 0];
        }

        /** @var array{approved: int, unchanged: int} */
        return $this->db->transaction(static function () use ($eventId, $ids, $by, $note): array {
            $candidates = EventRegistration::query()
                ->where('event_id', $eventId)
                ->whereKey($ids)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $approved = 0;
            $unchanged = 0;
            $trimmedNote = $note !== null && trim($note) !== '' ? trim($note) : null;

            foreach ($candidates as $registration) {
                if ($registration->isAnonymized() || $registration->status === RegistrationStatus::Approved) {
                    $unchanged++;

                    continue;
                }

                $registration->status = RegistrationStatus::Approved;
                $registration->decided_at = Carbon::now()->toImmutable();
                $registration->decided_by = $by?->id;

                if ($trimmedNote !== null) {
                    $registration->decision_note = $trimmedNote;
                }

                $registration->save();
                $approved++;
            }

            return ['approved' => $approved, 'unchanged' => $unchanged];
        });
    }
}
