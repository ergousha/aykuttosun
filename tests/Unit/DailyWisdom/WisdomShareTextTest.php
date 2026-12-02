<?php

declare(strict_types=1);

use App\Domain\DailyWisdom\WisdomShareText;

test('âyet paylaşım metni Arapça metin varsa üstte ayrı paragraf, ardından meal ve kaynağı içerir', function (): void {
    $text = WisdomShareText::verse(
        'De ki: “Hiç bilenlerle bilmeyenler bir olur mu?”',
        'Zümer Sûresi, 39/9',
        'قُلْ هَلْ يَسْتَوِي الَّذِينَ يَعْلَمُونَ وَالَّذِينَ لَا يَعْلَمُونَ',
    );

    expect($text)->toBe(
        "قُلْ هَلْ يَسْتَوِي الَّذِينَ يَعْلَمُونَ وَالَّذِينَ لَا يَعْلَمُونَ\n\n"
        ."De ki: “Hiç bilenlerle bilmeyenler bir olur mu?”\n"
        .'— Zümer Sûresi, 39/9'
    );
})->group('TG-APP-06');

test('âyet paylaşım metni Arapça metin veya kaynak yoksa boş satır eklemez', function (): void {
    expect(WisdomShareText::verse('  Şüphesiz Allah her şeyi bilendir.  ', 'Bakara Sûresi, 282'))
        ->toBe("Şüphesiz Allah her şeyi bilendir.\n— Bakara Sûresi, 282")
        ->and(WisdomShareText::verse('Şüphesiz Allah her şeyi bilendir.', '', '   '))
        ->toBe('Şüphesiz Allah her şeyi bilendir.')
        ->and(WisdomShareText::verse('', 'İhlâs Sûresi, 1', 'قُلْ هُوَ اللَّهُ أَحَدٌ'))
        ->toBe("قُلْ هُوَ اللَّهُ أَحَدٌ\n— İhlâs Sûresi, 1")
        ->and(WisdomShareText::verse('', 'Bakara Sûresi, 255'))
        ->toBe('Bakara Sûresi, 255');
})->group('TG-APP-06');

test('hadis paylaşım metni giriş, metin ve kaynağı sırayla birleştirir', function (): void {
    $withIntro = WisdomShareText::hadith(
        '“Ameller niyetlere göredir.”',
        'Buhârî, Bed’ü’l-vahy, 1',
        'Resûlullah (sav) şöyle buyurmuştur:',
    );

    expect($withIntro)->toBe(
        "Resûlullah (sav) şöyle buyurmuştur:\n"
        ."“Ameller niyetlere göredir.”\n"
        .'— Buhârî, Bed’ü’l-vahy, 1'
    )
        ->and(WisdomShareText::hadith('“Ameller niyetlere göredir.”', 'Buhârî, Bed’ü’l-vahy, 1'))
        ->toBe("“Ameller niyetlere göredir.”\n— Buhârî, Bed’ü’l-vahy, 1")
        ->and(WisdomShareText::hadith('“Ameller niyetlere göredir.”', ''))
        ->toBe('“Ameller niyetlere göredir.”')
        ->and(WisdomShareText::hadith('', '', 'Giriş cümlesi'))
        ->toBe('Giriş cümlesi');
})->group('TG-APP-06');
