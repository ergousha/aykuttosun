<?php

declare(strict_types=1);

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\MessagingBlock;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Page;
use App\Models\User;
use App\Support\Events\ConsentRecorder;
use App\Support\Events\MessagingGate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/*
| Açık rıza kaydı (TG-SEC-14) ve mesaj kapısı: rızasız veya engelli numaraya mesaj gönderilemez
| (docs/kararlar.md K-D0-04).
*/

test('rıza onay metninin sürümü ve zaman damgasıyla saklanır; sürümler yalnızca eklenir', function (): void {
    $recorder = app(ConsentRecorder::class);
    $page = Page::factory()->published()->create(['title' => 'Aydınlatma Metni']);
    $v1 = $recorder->publishText('  Zoom bağlantısının WhatsApp ile gönderilmesini kabul ediyorum.  ', $page);

    Carbon::setTestNow(Carbon::parse('2026-11-25 12:00:00', 'UTC'));
    $registration = EventRegistration::factory()->for(Event::factory()->published())->make();
    $recorder->record($registration, $v1);
    $registration->save();
    Carbon::setTestNow();

    expect($v1->version)->toBe('v1')
        ->and($v1->checkbox_text)->toBe('Zoom bağlantısının WhatsApp ile gönderilmesini kabul ediyorum.')
        ->and($v1->privacy_page_id)->toBe($page->id)
        ->and($v1->privacy_page_revision)->toBe(1)
        ->and($v1->privacyPage?->is($page))->toBeTrue()
        ->and($registration->refresh()->consent_version)->toBe('v1')
        ->and($registration->consent_method)->toBe(ConsentMethod::Form)
        ->and($registration->consented_at?->toDateTimeString())->toBe('2026-11-25 12:00:00')
        ->and($registration->consentText?->is($v1))->toBeTrue()
        ->and($registration->hasConsent())->toBeTrue();

    $v2 = $recorder->publishText('Yeni metin.');

    expect($v2->version)->toBe('v2')
        ->and($recorder->current()->is($v2))->toBeTrue()
        ->and(ConsentRecorder::nextVersion(['v1', 'v9', 'eski', 'v10']))->toBe('v11')
        ->and(fn () => $v1->update(['checkbox_text' => 'Değişti']))->toThrow(LogicException::class)
        ->and(fn () => $v1->delete())->toThrow(LogicException::class)
        ->and(fn () => $recorder->publishText('   '))->toThrow(RuntimeException::class);
})->group('TG-SEC-14');

test('olmayan sürüme rıza yazılamaz (yabancı anahtar)', function (): void {
    $registration = EventRegistration::factory()->for(Event::factory()->published())->make();
    $registration->forceFill(['consent_version' => 'v99', 'consented_at' => now()]);

    expect(fn () => $registration->save())->toThrow(QueryException::class);
})->group('TG-SEC-14');

test('onay metni yoksa geçerli sürüm istenince açık hata', function (): void {
    expect(ConsentText::current())->toBeNull()
        ->and(fn () => app(ConsentRecorder::class)->current())->toThrow(RuntimeException::class, 'Açık rıza onay metni tanımlı değil.');
})->group('TG-SEC-14');

test('elle eklenen kişide editör beyanı kaydedilir; var olan başvuruda kayıt hemen yazılır', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $registration = EventRegistration::factory()->for(Event::factory()->published())->create();
    $text = app(ConsentRecorder::class)->publishText('Metin.');

    app(ConsentRecorder::class)->record($registration, method: ConsentMethod::Attested);

    expect($registration->refresh()->consent_method)->toBe(ConsentMethod::Attested)
        ->and($registration->consent_version)->toBe($text->version);
})->group('TG-SEC-14');

test('rızasız, rızasını geri almış, engelli veya anonim kişiye mesaj gönderilemez', function (): void {
    $event = Event::factory()->published()->create();
    $ok = EventRegistration::factory()->for($event)->phone(1)->consented()->create();
    $noConsent = EventRegistration::factory()->for($event)->phone(2)->create();
    $withdrawn = EventRegistration::factory()->for($event)->phone(3)->consented()->create();
    $blocked = EventRegistration::factory()->for($event)->phone(4)->consented()->create();
    $anonymized = EventRegistration::factory()->for($event)->phone(5)->consented()->create();

    app(ConsentRecorder::class)->withdraw($withdrawn);
    BlockedNumber::query()->create(['phone_e164' => '0555 000 00 04', 'reason' => 'Kurallara uymayan mesajlar.']);
    $anonymized->forceFill(['anonymized_at' => now(), 'phone_e164' => null, 'full_name' => null])->save();

    $gate = app(MessagingGate::class);

    expect($gate->canMessage($ok))->toBeTrue()
        ->and($gate->reason($noConsent))->toBe(MessagingBlock::NoConsent)
        ->and($gate->reason($withdrawn->refresh()))->toBe(MessagingBlock::ConsentWithdrawn)
        ->and($gate->reason($blocked))->toBe(MessagingBlock::Blocked)
        ->and($gate->canMessage($blocked))->toBeFalse()
        ->and($gate->reason($anonymized->refresh()))->toBe(MessagingBlock::Anonymized)
        ->and($gate->reasonsFor([$ok, $noConsent, $withdrawn, $blocked, $anonymized]))->toBe([
            $ok->id => null,
            $noConsent->id => MessagingBlock::NoConsent,
            $withdrawn->id => MessagingBlock::ConsentWithdrawn,
            $blocked->id => MessagingBlock::Blocked,
            $anonymized->id => MessagingBlock::Anonymized,
        ])
        ->and($gate->reasonsFor([]))->toBe([]);
})->group('TG-SEC-14');

test('engellenen numara her yazımda E.164 saklanır, tekildir ve geçersiz numara reddedilir', function (): void {
    $editor = User::factory()->editor()->create();
    $this->actingAs($editor);

    $blocked = BlockedNumber::factory()->create(['phone_e164' => '0555 000 00 09', 'reason' => '  ']);

    expect($blocked->phone_e164)->toBe('+905550000009')
        ->and($blocked->reason)->toBeNull()
        ->and($blocked->blocked_by)->toBe($editor->id)
        ->and($blocked->blocker?->is($editor))->toBeTrue()
        ->and($blocked->phone()?->masked())->toBe('+90********09')
        ->and(BlockedNumber::isBlocked('+90 555 000 00 09'))->toBeTrue()
        ->and(BlockedNumber::isBlocked('+90 555 000 00 08'))->toBeFalse()
        ->and(BlockedNumber::isBlocked('çöp'))->toBeFalse()
        ->and(BlockedNumber::isBlocked(null))->toBeFalse()
        ->and(fn () => BlockedNumber::query()->create(['phone_e164' => '+905550000009']))->toThrow(QueryException::class)
        ->and(fn () => BlockedNumber::query()->create(['phone_e164' => '12345']))->toThrow(ValidationException::class);
});
