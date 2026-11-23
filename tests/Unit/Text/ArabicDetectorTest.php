<?php

declare(strict_types=1);

use App\Domain\Text\ArabicDetector;

test('çoğunluğu Arap harfli metin Arapça sayılır', function (string $text, bool $expected): void {
    expect(ArabicDetector::isArabic($text))->toBe($expected);
})->with([
    'âyet' => ['بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّح۪يمِ', true],
    'numaralı âyet' => ['إِنَّ اللّٰهَ مَعَ الصَّابِر۪ينَ (2:153)', true],
    'Türkçe' => ['Allah sabredenlerle beraberdir.', false],
    'içinde bir Arapça kelime geçen Türkçe' => ['Besmele, yani بسم ile başlarız ve devam ederiz.', false],
    'boş' => ['', false],
])->group('TG-APP-06');
