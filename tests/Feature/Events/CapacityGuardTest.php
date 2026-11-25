<?php

declare(strict_types=1);

use App\Domain\Events\ApprovalOutcome;
use App\Domain\Events\RegistrationStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\Events\CapacityGuard;
use Database\Factories\EventRegistrationFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Kontenjan kontrolü veritabanı işlemi içinde satır kilidiyle (TG-APP-16; docs/kararlar.md K-D0-05).
*/

/**
 * @return list<EventRegistration>
 */
function pendingRegistrations(Event $event, int $count): array
{
    $registrations = [];

    foreach (range(0, $count - 1) as $index) {
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC')->addMinutes($index));
        $registrations[] = EventRegistration::factory()->for($event)->phone($index)->create();
    }

    Carbon::setTestNow();

    return $registrations;
}

test('yer varsa onaylar, kontenjan dolunca yedek listeye alır; zaten onaylıya dokunmaz', function (): void {
    $editor = User::factory()->editor()->create();
    $event = Event::factory()->published()->capacity(1)->create();
    [$first, $second] = pendingRegistrations($event, 2);
    $guard = app(CapacityGuard::class);

    expect($guard->approve($first, $editor))->toBe(ApprovalOutcome::Approved)
        ->and($first->status)->toBe(RegistrationStatus::Approved)
        ->and($first->decided_by)->toBe($editor->id)
        ->and($guard->approve($second, $editor, 'Kontenjan dolu.'))->toBe(ApprovalOutcome::Waitlisted)
        ->and($second->status)->toBe(RegistrationStatus::Waitlisted)
        ->and($second->decision_note)->toBe('Kontenjan dolu.')
        ->and($guard->approve($first))->toBe(ApprovalOutcome::Unchanged)
        ->and($guard->approve($second))->toBe(ApprovalOutcome::Unchanged)
        ->and(EventRegistration::query()->approved()->count())->toBe(1);
})->group('TG-APP-16');

test('toplu onay başvuru sırasıyla yer verir, kalanı yedeğe alır; başka etkinliğin başvurusu yok sayılır', function (): void {
    $event = Event::factory()->published()->capacity(2)->create();
    $registrations = pendingRegistrations($event, 4);
    $other = EventRegistration::factory()->phone(9)->create();

    $summary = app(CapacityGuard::class)->approveMany($event, [...array_reverse($registrations), $other->id]);

    expect($summary->approved())->toBe(2)
        ->and($summary->waitlisted())->toBe(2)
        ->and($summary->unchanged())->toBe(0)
        ->and($summary->idsWith(ApprovalOutcome::Approved))->toBe([$registrations[0]->id, $registrations[1]->id])
        ->and($summary->outcomeFor($other->id))->toBeNull()
        ->and($other->refresh()->status)->toBe(RegistrationStatus::Pending)
        ->and(app(CapacityGuard::class)->approveMany($event, [])->outcomes)->toBe([]);
})->group('TG-APP-16');

test('kontenjan artırılınca yedekteki onaylanabilir; iptal edilen yeniden onaylanabilir; sınırsızda hepsi onaylı', function (): void {
    $event = Event::factory()->published()->capacity(1)->create();
    [$first, $second] = pendingRegistrations($event, 2);
    $guard = app(CapacityGuard::class);
    $guard->approveMany($event, [$first, $second]);

    $event->update(['capacity' => 2]);

    expect($guard->approve($second->refresh()))->toBe(ApprovalOutcome::Approved);

    $first->refresh()->transitionTo(RegistrationStatus::Cancelled)->save();

    expect($guard->approve($first))->toBe(ApprovalOutcome::Approved);

    $unlimited = Event::factory()->published()->capacity(null)->create();

    expect($guard->approveMany($unlimited, pendingRegistrations($unlimited, 5))->approved())->toBe(5);
})->group('TG-APP-16');

test('onay etkinlik satırını SELECT … FOR UPDATE ile kilitler', function (): void {
    $event = Event::factory()->published()->capacity(1)->create();
    [$registration] = pendingRegistrations($event, 1);

    DB::enableQueryLog();
    app(CapacityGuard::class)->approve($registration);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->first(fn (string $sql): bool => str_starts_with($sql, 'select * from `events`')))->toEndWith('for update');
})->group('TG-APP-16');

describe('eşzamanlılık (iki bağlantı, işlenmiş veri)', function (): void {
    beforeEach(function (): void {
        // Kilit ancak işlenmiş (commit) satırlarda iki bağlantı arasında görülür: RefreshDatabase işlemi kapatılır.
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }

        config(['database.connections.ikinci' => config('database.connections.'.config('database.default'))]);

        $this->beforeApplicationDestroyed(static function (): void {
            DB::connection('ikinci')->disconnect();
            Schema::withoutForeignKeyConstraints(static function (): void {
                foreach (['event_registrations', 'participants', 'events', 'revisions', 'audit_logs'] as $table) {
                    DB::table($table)->truncate();
                }
            });
        });
    });

    test('başka işlem etkinliği kilitliyken onay bekler; kilit açılınca güncel sayıyla karar verir', function (): void {
        $event = Event::factory()->published()->capacity(1)->create();
        [$mine, $theirs] = pendingRegistrations($event, 2);
        $other = DB::connection('ikinci');

        // İkinci bağlantı (başka bir editörün isteği) etkinliği kilitler ve son yeri alır, henüz işlemi bitirmez.
        $other->beginTransaction();
        $other->select('select id from events where id = ? for update', [$event->id]);
        $other->update('update event_registrations set status = ? where id = ?', [RegistrationStatus::Approved->value, $theirs->id]);

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            app(CapacityGuard::class)->approve($mine);
            $this->fail('Onay kilidi beklemeliydi.');
        } catch (QueryException $exception) {
            // 1205: Lock wait timeout exceeded — onay, diğer işlemin kilidi açılmadan ilerleyemedi.
            expect($exception->errorInfo[1] ?? null)->toBe(1205);
        }

        $other->commit();

        expect(app(CapacityGuard::class)->approve($mine->refresh()))->toBe(ApprovalOutcome::Waitlisted)
            ->and(EventRegistration::query()->where('event_id', $event->id)->approved()->count())->toBe(1)
            ->and(EventRegistrationFactory::testPhone(0))->toBe($mine->phone_e164);
    })->group('TG-APP-16');
});
