<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ApprovalOutcome;
use App\Domain\Events\RegistrationStateMachine;
use App\Domain\Events\RegistrationStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Başvuru onayının TEK yolu (TG-APP-16: "kontenjan kontrolü veritabanı işlemi içinde satır kilidiyle").
 *
 * Her çağrı bir veritabanı işlemi açar, etkinlik satırını SELECT … FOR UPDATE ile kilitler, onaylı sayısını kilit
 * altında sayar ve yer varsa Onaylandı, yoksa Yedek Liste yazar. Aynı etkinliğe aynı anda gelen iki onay (iki editör,
 * otomatik onay + editör, toplu onay) sırayla işlenir; kontenjan hiçbir zaman aşılmaz.
 *
 *   app(CapacityGuard::class)->approve($registration, $editor);           // tek başvuru (otomatik onayda $by null)
 *   app(CapacityGuard::class)->approveMany($event, [$id1, $id2], $editor); // "Seçilenleri Onayla": başvuru sırasıyla
 *
 * Kontenjanı aşmak isteyen editör önce etkinliğin kontenjanını artırır. Yedek listeden yer açılınca otomatik terfi
 * yoktur; editör yedektekini onaylar (yine bu sınıfla).
 */
final readonly class CapacityGuard
{
    public function __construct(private ConnectionInterface $db) {}

    public function approve(EventRegistration $registration, ?User $by = null, ?string $note = null): ApprovalOutcome
    {
        $summary = $this->approveMany($registration->event_id, [$registration->id], $by, $note);
        $registration->refresh();

        return $summary->outcomeFor($registration->id) ?? ApprovalOutcome::Unchanged;
    }

    /**
     * Başvuruları başvuru sırasıyla (created_at, id) onaylar; yer bitince kalanlar Yedek Liste'ye alınır.
     * Başka etkinliğe ait kimlikler yok sayılır.
     *
     * @param  iterable<EventRegistration|int>  $registrations
     */
    public function approveMany(Event|int $event, iterable $registrations, ?User $by = null, ?string $note = null): ApprovalSummary
    {
        $eventId = $event instanceof Event ? $event->id : $event;
        $ids = [];

        foreach ($registrations as $registration) {
            $ids[] = $registration instanceof EventRegistration ? $registration->id : $registration;
        }

        if ($ids === []) {
            return new ApprovalSummary([]);
        }

        /** @var ApprovalSummary */
        return $this->db->transaction(function () use ($eventId, $ids, $by, $note): ApprovalSummary {
            /** @var Event $locked */
            $locked = Event::query()->withTrashed()->whereKey($eventId)->lockForUpdate()->firstOrFail();

            $approved = EventRegistration::query()->where('event_id', $eventId)->approved()->count();

            $candidates = EventRegistration::query()
                ->where('event_id', $eventId)
                ->whereKey($ids)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $outcomes = [];

            foreach ($candidates as $registration) {
                $outcome = $this->decide($registration, $locked->capacity, $approved, $by, $note);
                $outcomes[$registration->id] = $outcome;

                if ($outcome === ApprovalOutcome::Approved) {
                    $approved++;
                }
            }

            return new ApprovalSummary($outcomes);
        });
    }

    private function decide(EventRegistration $registration, ?int $capacity, int $approved, ?User $by, ?string $note): ApprovalOutcome
    {
        if ($registration->status === RegistrationStatus::Approved) {
            return ApprovalOutcome::Unchanged;
        }

        $target = RegistrationStateMachine::approvalTarget($capacity, $approved);

        if ($target === $registration->status) {
            return ApprovalOutcome::Unchanged;
        }

        $registration->status = $target;
        $registration->decided_at = Carbon::now()->toImmutable();
        $registration->decided_by = $by?->id;

        if ($note !== null && trim($note) !== '') {
            $registration->decision_note = trim($note);
        }

        EventRegistration::underCapacityLock(static fn (): bool => $registration->save());

        return $target === RegistrationStatus::Approved ? ApprovalOutcome::Approved : ApprovalOutcome::Waitlisted;
    }
}
