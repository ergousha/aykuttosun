<?php

declare(strict_types=1);

use App\Domain\Events\ApprovalMode;
use App\Domain\Events\ConsentMethod;
use App\Domain\Events\InvalidRegistrationTransition;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStateMachine;
use App\Domain\Events\RegistrationStatus;

/*
| Başvuru durumları ve geçişleri (TG-APP-16, İG §4.7.3; docs/kararlar.md K-D0-02).
*/

test('beş başvuru durumu Türkçe etiket, renk ve simgeyle', function (): void {
    expect(RegistrationStatus::options())->toBe([
        'pending' => 'Onay Bekliyor',
        'approved' => 'Onaylandı',
        'rejected' => 'Reddedildi',
        'waitlisted' => 'Yedek Liste',
        'cancelled' => 'İptal Edildi',
    ])
        ->and(array_map(static fn (RegistrationStatus $s): string => $s->getColor(), RegistrationStatus::cases()))
        ->toBe(['warning', 'success', 'danger', 'info', 'gray'])
        ->and(array_map(static fn (RegistrationStatus $s): string => $s->getIcon(), RegistrationStatus::cases()))
        ->each->toStartWith('heroicon-o-');
})->group('TG-APP-16');

test('yalnızca onaylı başvuru kontenjandan yer tutar; etkin durumlar', function (): void {
    expect(array_map(static fn (RegistrationStatus $s): bool => $s->occupiesSeat(), RegistrationStatus::cases()))
        ->toBe([false, true, false, false, false])
        ->and(array_map(static fn (RegistrationStatus $s): bool => $s->isActive(), RegistrationStatus::cases()))
        ->toBe([true, true, false, true, false]);
})->group('TG-APP-16');

test('izinli geçişler', function (RegistrationStatus $from, RegistrationStatus $to, bool $allowed): void {
    expect(RegistrationStateMachine::canTransition($from, $to))->toBe($allowed);
})->with([
    'bekliyor → onay' => [RegistrationStatus::Pending, RegistrationStatus::Approved, true],
    'bekliyor → red' => [RegistrationStatus::Pending, RegistrationStatus::Rejected, true],
    'bekliyor → yedek' => [RegistrationStatus::Pending, RegistrationStatus::Waitlisted, true],
    'bekliyor → iptal' => [RegistrationStatus::Pending, RegistrationStatus::Cancelled, true],
    'yedek → onay' => [RegistrationStatus::Waitlisted, RegistrationStatus::Approved, true],
    'yedek → bekliyor' => [RegistrationStatus::Waitlisted, RegistrationStatus::Pending, true],
    'onay → iptal' => [RegistrationStatus::Approved, RegistrationStatus::Cancelled, true],
    'onay → red' => [RegistrationStatus::Approved, RegistrationStatus::Rejected, true],
    'onay → yedek' => [RegistrationStatus::Approved, RegistrationStatus::Waitlisted, true],
    'onay → bekliyor' => [RegistrationStatus::Approved, RegistrationStatus::Pending, false],
    'red → bekliyor' => [RegistrationStatus::Rejected, RegistrationStatus::Pending, true],
    'red → onay' => [RegistrationStatus::Rejected, RegistrationStatus::Approved, true],
    'red → iptal' => [RegistrationStatus::Rejected, RegistrationStatus::Cancelled, false],
    'iptal → onay' => [RegistrationStatus::Cancelled, RegistrationStatus::Approved, true],
    'iptal → red' => [RegistrationStatus::Cancelled, RegistrationStatus::Rejected, false],
    'aynı durum' => [RegistrationStatus::Cancelled, RegistrationStatus::Cancelled, true],
])->group('TG-APP-16');

test('izinsiz geçiş Türkçe iletiyle reddedilir; hedef listesi mevcut durumu içerir', function (): void {
    expect(fn () => RegistrationStateMachine::assertCanTransition(RegistrationStatus::Approved, RegistrationStatus::Pending))
        ->toThrow(InvalidRegistrationTransition::class, '“Onaylandı” durumundaki başvuru “Onay Bekliyor” durumuna alınamaz.')
        ->and(RegistrationStateMachine::allowedTargets(RegistrationStatus::Approved))
        ->toBe([RegistrationStatus::Approved, RegistrationStatus::Cancelled, RegistrationStatus::Rejected, RegistrationStatus::Waitlisted]);

    RegistrationStateMachine::assertCanTransition(RegistrationStatus::Pending, RegistrationStatus::Approved);
})->group('TG-APP-16');

test('yeni başvuru bekler, engelli numara reddedilir; onay hedefi kontenjana göre', function (): void {
    expect(RegistrationStateMachine::initialStatus(blocked: false))->toBe(RegistrationStatus::Pending)
        ->and(RegistrationStateMachine::initialStatus(blocked: true))->toBe(RegistrationStatus::Rejected)
        ->and(RegistrationStateMachine::approvalTarget(null, 500))->toBe(RegistrationStatus::Approved)
        ->and(RegistrationStateMachine::approvalTarget(2, 1))->toBe(RegistrationStatus::Approved)
        ->and(RegistrationStateMachine::approvalTarget(2, 2))->toBe(RegistrationStatus::Waitlisted)
        ->and(RegistrationStateMachine::approvalTarget(0, 0))->toBe(RegistrationStatus::Waitlisted);
})->group('TG-APP-16');

test('onay biçimi, kaynak ve rıza yolu Türkçe etiketlidir', function (): void {
    expect(ApprovalMode::Manual->getLabel())->toBe('Editör onaylar')
        ->and(ApprovalMode::Automatic->getLabel())->toBe('Gelen başvuruları otomatik onayla')
        ->and(array_map(static fn (RegistrationSource $s): string => $s->getLabel(), RegistrationSource::cases()))
        ->toBe(['Site formu', 'Elle eklendi', 'Önceki etkinlikten aktarıldı', 'İçe aktarıldı'])
        ->and(ConsentMethod::Form->getLabel())->toBe('Başvuru formundaki onay kutusu')
        ->and(ConsentMethod::Attested->getLabel())->toBe('Editör beyanı (telefon / yüz yüze)');
})->group('TG-APP-16', 'TG-SEC-14');
