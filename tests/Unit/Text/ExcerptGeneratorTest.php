<?php

declare(strict_types=1);

use App\Domain\Text\ExcerptGenerator;

test('kısa metin olduğu gibi döner', function (): void {
    expect(ExcerptGenerator::generate("Kısa  bir\n\nmetin."))->toBe('Kısa bir metin.');
})->group('TG-APP-08');

test('biçim işaretleri ve başlık işaretleri atılır', function (): void {
    expect(ExcerptGenerator::plainText("## Giriş\n\n**İhlâs** ve *samimiyet*\n### Alt"))
        ->toBe("Giriş\n\nİhlâs ve samimiyet\nAlt");
})->group('TG-APP-08');

test('uzun metin kelime sınırında kesilir ve üç nokta eklenir', function (): void {
    $text = 'Kalp, insanın en kıymetli hazinesidir. Onu korumak, her türlü gafletten uzak tutmak gerekir.';

    $excerpt = ExcerptGenerator::generate($text, 40);

    expect($excerpt)->toBe('Kalp, insanın en kıymetli hazinesidir…')
        ->and(mb_strlen($excerpt))->toBeLessThanOrEqual(41);
})->group('TG-APP-08');

test('boşluksuz uzun metin karakter sınırında kesilir', function (): void {
    expect(ExcerptGenerator::generate(str_repeat('a', 50), 10))->toBe('aaaaaaaaaa…');
})->group('TG-APP-08');
