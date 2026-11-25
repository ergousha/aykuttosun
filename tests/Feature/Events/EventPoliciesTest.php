<?php

declare(strict_types=1);

use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Participant;
use App\Models\User;
use App\Support\Events\ParticipantAnonymizer;
use Illuminate\Support\Facades\Gate;

/*
| Yetkiler (TG-APP-01, plan §4.9): etkinlik ve başvuruları Editör + Admin yönetir; başvuruyu silmek, katılımcının
| verisini dışa aktarmak ve silmek yalnızca Admin (TG-SEC-15); onay metni sürümü yalnızca Admin açar.
*/

test('etkinlik içeriktir: editör yönetir, kalıcı silme yalnızca Admin', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $event = Event::factory()->create();

    expect(Gate::forUser($editor)->allows('update', $event))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('delete', $event))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('forceDelete', $event))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('forceDelete', $event))->toBeTrue();
})->group('TG-APP-01');

test('başvurular: editör listeler, ekler, karar verir ve dışa aktarır; silme yalnızca Admin', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $inactive = User::factory()->admin()->create(['is_active' => false]);
    $registration = EventRegistration::factory()->create();
    $anonymized = EventRegistration::factory()->phone(5)->create();
    $anonymized->forceFill(['anonymized_at' => now(), 'phone_e164' => null, 'full_name' => null])->save();

    foreach (['viewAny', 'create', 'updateAny', 'export'] as $ability) {
        expect(Gate::forUser($editor)->allows($ability, EventRegistration::class))->toBeTrue();
    }

    expect(Gate::forUser($editor)->allows('view', $registration))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('update', $registration))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('update', $anonymized))->toBeFalse()
        ->and(Gate::forUser($editor)->allows('delete', $registration))->toBeFalse()
        ->and(Gate::forUser($editor)->allows('deleteAny', EventRegistration::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $registration))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('deleteAny', EventRegistration::class))->toBeTrue()
        ->and(Gate::forUser($inactive)->allows('viewAny', EventRegistration::class))->toBeFalse();
})->group('TG-APP-01', 'TG-SEC-15');

test('katılımcının verisini dışa aktarmak ve silmek yalnızca etkin Admin; anonimleştirilmişte yok', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $participant = EventRegistration::factory()->create()->participant;

    expect(Gate::forUser($editor)->allows('view', $participant))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('exportData', $participant))->toBeFalse()
        ->and(Gate::forUser($editor)->allows('erase', $participant))->toBeFalse()
        ->and(Gate::forUser($editor)->allows('delete', $participant))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('exportData', $participant))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('erase', $participant))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', Participant::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $participant))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('deleteAny', Participant::class))->toBeFalse();

    app(ParticipantAnonymizer::class)->anonymize($participant);

    expect(Gate::forUser($admin)->allows('erase', $participant->refresh()))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('exportData', $participant))->toBeFalse();
})->group('TG-SEC-15');

test('engellenenleri editör yönetir; onay metni sürümünü yalnızca Admin açar, kimse değiştiremez', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $blocked = BlockedNumber::factory()->create();
    $text = ConsentText::query()->create(['version' => 'v1', 'checkbox_text' => 'Metin.']);

    foreach (['view', 'update', 'delete'] as $ability) {
        expect(Gate::forUser($editor)->allows($ability, $blocked))->toBeTrue();
    }

    expect(Gate::forUser($editor)->allows('create', BlockedNumber::class))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('viewAny', BlockedNumber::class))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('deleteAny', BlockedNumber::class))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('view', $text))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('viewAny', ConsentText::class))->toBeTrue()
        ->and(Gate::forUser($editor)->allows('create', ConsentText::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('create', ConsentText::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $text))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $text))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('deleteAny', ConsentText::class))->toBeFalse();
})->group('TG-APP-01', 'TG-SEC-14');
