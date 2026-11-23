<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;

test('dört yayın durumu Türkçe etiket, renk ve simge taşır', function (): void {
    expect(ContentStatus::options())->toBe([
        'draft' => 'Taslak',
        'scheduled' => 'Zamanlanmış',
        'published' => 'Yayında',
        'archived' => 'Arşiv',
    ]);

    foreach (ContentStatus::cases() as $status) {
        expect($status->getColor())->not->toBe('')
            ->and($status->getIcon())->toStartWith('heroicon-');
    }
})->group('TG-APP-02', 'TG-DB-04');

test('ziyaretçiye görünebilen durumlar yayında ve zamanlanmıştır', function (): void {
    expect(ContentStatus::visibleValues())->toBe(['published', 'scheduled']);
})->group('TG-DB-04');
