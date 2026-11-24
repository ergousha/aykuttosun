<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\InvalidPublicationException;
use App\Domain\Publishing\PublicationStateMachine;

beforeEach(function (): void {
    $this->machine = new PublicationStateMachine;
    $this->now = new DateTimeImmutable('2026-11-23 12:00:00', new DateTimeZone('UTC'));
});

test('izinli geçişler', function (ContentStatus $from, ContentStatus $to, bool $allowed): void {
    expect($this->machine->canTransition($from, $to))->toBe($allowed);
})->with([
    'taslak → zamanlanmış' => [ContentStatus::Draft, ContentStatus::Scheduled, true],
    'taslak → yayında' => [ContentStatus::Draft, ContentStatus::Published, true],
    'taslak → arşiv' => [ContentStatus::Draft, ContentStatus::Archived, true],
    'zamanlanmış → taslak' => [ContentStatus::Scheduled, ContentStatus::Draft, true],
    'zamanlanmış → yayında' => [ContentStatus::Scheduled, ContentStatus::Published, true],
    'zamanlanmış → arşiv' => [ContentStatus::Scheduled, ContentStatus::Archived, true],
    'yayında → taslak' => [ContentStatus::Published, ContentStatus::Draft, true],
    'yayında → zamanlanmış' => [ContentStatus::Published, ContentStatus::Scheduled, true],
    'yayında → arşiv' => [ContentStatus::Published, ContentStatus::Archived, true],
    'arşiv → taslak' => [ContentStatus::Archived, ContentStatus::Draft, true],
    'arşiv → yayında' => [ContentStatus::Archived, ContentStatus::Published, true],
    'arşiv → zamanlanmış' => [ContentStatus::Archived, ContentStatus::Scheduled, false],
    'aynı durum' => [ContentStatus::Archived, ContentStatus::Archived, true],
])->group('TG-APP-02');

test('izinsiz geçiş Türkçe mesajla reddedilir', function (): void {
    expect(fn () => $this->machine->transition(ContentStatus::Archived, ContentStatus::Scheduled, $this->now->modify('+1 day'), $this->now))
        ->toThrow(InvalidPublicationException::class, '"Arşiv" durumundaki içerik "Zamanlanmış" durumuna alınamaz.');
})->group('TG-APP-02');

test('allowedTargets mevcut durumu da içerir', function (): void {
    expect($this->machine->allowedTargets(ContentStatus::Archived))
        ->toBe([ContentStatus::Archived, ContentStatus::Draft, ContentStatus::Published]);
})->group('TG-APP-02');

test('tarihsiz yayın şimdiki zamanla yayına girer', function (): void {
    $state = $this->machine->transition(ContentStatus::Draft, ContentStatus::Published, null, $this->now);

    expect($state->status)->toBe(ContentStatus::Published)
        ->and($state->publishedAt?->format('Y-m-d H:i:s'))->toBe('2026-11-23 12:00:00');
})->group('TG-APP-02');

test('geçmiş tarihli yayın tarihini korur', function (): void {
    $state = $this->machine->transition(ContentStatus::Draft, ContentStatus::Published, new DateTimeImmutable('2024-05-01 08:00:00'), $this->now);

    expect($state->status)->toBe(ContentStatus::Published)
        ->and($state->publishedAt?->format('Y-m-d'))->toBe('2024-05-01');
})->group('TG-APP-02');

test('ileri tarihli yayın zamanlanmış olur', function (): void {
    $state = $this->machine->transition(ContentStatus::Draft, ContentStatus::Published, $this->now->modify('+1 day'), $this->now);

    expect($state->status)->toBe(ContentStatus::Scheduled);
})->group('TG-APP-02');

test('zamanlamak için tarih gerekir', function (): void {
    $exception = null;

    try {
        $this->machine->transition(ContentStatus::Draft, ContentStatus::Scheduled, null, $this->now);
    } catch (InvalidPublicationException $caught) {
        $exception = $caught;
    }

    expect($exception?->getMessage())->toBe('Zamanlanmış yayın için yayın tarihi girilmelidir.')
        ->and($exception?->field())->toBe('published_at');
})->group('TG-APP-02');

test('geçmiş tarihe zamanlama reddedilir', function (): void {
    expect(fn () => $this->machine->transition(ContentStatus::Draft, ContentStatus::Scheduled, $this->now->modify('-1 minute'), $this->now))
        ->toThrow(InvalidPublicationException::class, 'Zamanlanmış yayının tarihi ileri bir tarih olmalıdır.');
})->group('TG-APP-02');

test('tarihi gelmiş zamanlanmış içerik tarihi değişmeden yeniden kaydedilebilir', function (): void {
    $state = $this->machine->transition(
        ContentStatus::Scheduled,
        ContentStatus::Scheduled,
        $this->now->modify('-1 hour'),
        $this->now,
        dateChanged: false,
    );

    expect($state->status)->toBe(ContentStatus::Scheduled);
})->group('TG-APP-02', 'TG-DB-04');

test('taslak ve arşiv tarihi olduğu gibi korur', function (ContentStatus $to): void {
    $date = new DateTimeImmutable('2025-01-01 00:00:00');

    $state = $this->machine->transition(ContentStatus::Published, $to, $date, $this->now);

    expect($state->status)->toBe($to)
        ->and($state->publishedAt?->format('Y-m-d'))->toBe('2025-01-01');
})->with([ContentStatus::Draft, ContentStatus::Archived])->group('TG-APP-02');

test('görünürlük: yayında veya zamanlanmış ve tarihi gelmiş', function (ContentStatus $status, ?string $date, bool $visible): void {
    $publishedAt = $date === null ? null : new DateTimeImmutable($date);

    expect($this->machine->isVisible($status, $publishedAt, $this->now))->toBe($visible);
})->with([
    'yayında, geçmiş' => [ContentStatus::Published, '2026-11-23 11:59:59', true],
    'yayında, tam şimdi' => [ContentStatus::Published, '2026-11-23 12:00:00', true],
    'yayında, tarihsiz' => [ContentStatus::Published, null, false],
    'zamanlanmış, gelmiş' => [ContentStatus::Scheduled, '2026-11-23 11:00:00', true],
    'zamanlanmış, gelmemiş' => [ContentStatus::Scheduled, '2026-11-24 09:00:00', false],
    'taslak' => [ContentStatus::Draft, '2026-11-01 00:00:00', false],
    'arşiv' => [ContentStatus::Archived, '2026-11-01 00:00:00', false],
])->group('TG-DB-04', 'TG-APP-02');

test('tarihi gelmiş zamanlanmış içerik panelde yayında görünür', function (): void {
    expect($this->machine->effectiveStatus(ContentStatus::Scheduled, $this->now->modify('-1 second'), $this->now))->toBe(ContentStatus::Published)
        ->and($this->machine->effectiveStatus(ContentStatus::Scheduled, $this->now->modify('+1 second'), $this->now))->toBe(ContentStatus::Scheduled)
        ->and($this->machine->effectiveStatus(ContentStatus::Draft, null, $this->now))->toBe(ContentStatus::Draft);
})->group('TG-APP-02');

test('arşivdeki içerik Yayında + ileri tarihle de zamanlanamaz; geçmiş tarihle veya tarihsiz yayına girer', function (): void {
    expect(fn () => $this->machine->transition(ContentStatus::Archived, ContentStatus::Published, $this->now->modify('+3 days'), $this->now))
        ->toThrow(InvalidPublicationException::class, '"Arşiv" durumundaki içerik ileri bir tarihe zamanlanamaz; önce Taslak\'a alın ya da yayın tarihini bugün veya geçmiş bir tarih yapın.');

    try {
        $this->machine->transition(ContentStatus::Archived, ContentStatus::Published, $this->now->modify('+3 days'), $this->now);
    } catch (InvalidPublicationException $exception) {
        expect($exception->field())->toBe('published_at');
    }

    expect($this->machine->transition(ContentStatus::Archived, ContentStatus::Published, $this->now->modify('-3 days'), $this->now)->status)->toBe(ContentStatus::Published)
        ->and($this->machine->transition(ContentStatus::Archived, ContentStatus::Published, null, $this->now)->status)->toBe(ContentStatus::Published)
        ->and($this->machine->transition(ContentStatus::Published, ContentStatus::Published, $this->now->modify('+3 days'), $this->now)->status)->toBe(ContentStatus::Scheduled);
})->group('TG-APP-02', 'TG-TST-10');
