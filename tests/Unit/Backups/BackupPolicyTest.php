<?php

declare(strict_types=1);

use App\Domain\Backups\BackupPolicy;
use Carbon\CarbonImmutable;

/*
| Yedek kuralları (TG-DB-11, docs/kararlar.md K-D3-04): adlandırma, günlük zamanlama, 14 günlük saklama ve 7 günlük
| indirme uyarısı.
*/

test('yedek adı İstanbul saatiyle; geçersiz ad yol olamaz', function (): void {
    $name = BackupPolicy::name(CarbonImmutable::parse('2026-11-25 00:00:05', 'UTC'));

    expect($name)->toBe('aykuttosun-yedek-2026-11-25-030005')
        ->and(BackupPolicy::isValidName($name))->toBeTrue()
        ->and(BackupPolicy::isValidName($name.'-2'))->toBeTrue()
        ->and(BackupPolicy::isValidName('../.env'))->toBeFalse()
        ->and(BackupPolicy::isValidName($name.'/../x'))->toBeFalse()
        ->and(BackupPolicy::isValidName('aykuttosun-yedek-2026-11-25'))->toBeFalse();
})->group('TG-DB-11');

test('zamanlanmış yedek günde bir kez, İstanbul saatiyle 03:00ten sonra başlar', function (string $now, ?string $lastDay, bool $due): void {
    expect(BackupPolicy::isScheduledRunDue(CarbonImmutable::parse($now, 'UTC'), $lastDay))->toBe($due);
})->with([
    'gece 02:59' => ['2026-11-24 23:59:00', null, false],
    'gece 03:00' => ['2026-11-25 00:00:00', null, true],
    'öğlen, bugün alınmamış' => ['2026-11-25 09:00:00', '2026-11-24', true],
    'bugün alınmış' => ['2026-11-25 09:00:00', '2026-11-25', false],
    'ertesi gün' => ['2026-11-26 00:30:00', '2026-11-25', true],
])->group('TG-DB-11');

test('son 14 günün yedekleri tutulur; en yeni yedek eski de olsa silinmez', function (): void {
    $now = CarbonImmutable::parse('2026-11-25 03:00:00', 'Europe/Istanbul');
    $backups = [
        'a' => $now->subDays(20),
        'b' => $now->subDays(15),
        'c' => $now->subDays(14)->addMinute(),
        'd' => $now->subDay(),
    ];

    expect(BackupPolicy::expired($backups, $now))->toBe(['a', 'b'])
        ->and(BackupPolicy::expired(['eski' => $now->subDays(40)], $now))->toBe([])
        ->and(BackupPolicy::expired([], $now))->toBe([]);
})->group('TG-DB-11');

test('son indirme 7 günden eskiyse veya hiç indirilmediyse uyarı gösterilir', function (?string $downloaded, bool $due): void {
    $now = CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC');

    expect(BackupPolicy::downloadReminderDue($downloaded === null ? null : CarbonImmutable::parse($downloaded, 'UTC'), $now))->toBe($due);
})->with([
    'hiç' => [null, true],
    'dün' => ['2026-11-24 12:00:00', false],
    'tam 7 gün' => ['2026-11-18 12:00:00', false],
    '7 günden fazla' => ['2026-11-18 11:59:00', true],
])->group('TG-DB-11');
