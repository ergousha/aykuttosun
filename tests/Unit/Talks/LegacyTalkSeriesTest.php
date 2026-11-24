<?php

declare(strict_types=1);

use App\Domain\Talks\LegacyTalkSeries;
use App\Domain\Talks\Paragraphs;

function legacyDataJs(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/data.js');
}

test('paragraflar boş satırla ayrılır; tek satır sonu paragraf içinde kalır', function (): void {
    expect(Paragraphs::fromText("Birinci paragraf.\r\n\r\nİkinci\nsatırı.\n \n\n\nÜçüncü.  "))
        ->toBe(['Birinci paragraf.', "İkinci\nsatırı.", 'Üçüncü.'])
        ->and(Paragraphs::toText(['Bir', '  ', 'İki', 5]))->toBe("Bir\n\nİki")
        ->and(Paragraphs::fromText(null))->toBe([])
        ->and(Paragraphs::toText(null))->toBe('')
        ->and(Paragraphs::normalize("A\n\nB"))->toBe(['A', 'B'])
        ->and(Paragraphs::normalize([' A ', '', "B\r\nC"]))->toBe(['A', "B\nC"])
        ->and(Paragraphs::normalize(42))->toBe([]);
});

test('eski verinin açıklama paragrafları metin alanına gidip kayıpsız döner', function (): void {
    foreach (LegacyTalkSeries::fromDataJs(legacyDataJs()) as $item) {
        expect(Paragraphs::fromText(Paragraphs::toText($item['text'])))->toBe($item['text']);
    }
});

test('eski sohbet serileri talk_series özniteliklerine kayıpsız eşlenir ve geri döner', function (): void {
    $legacy = LegacyTalkSeries::fromDataJs(legacyDataJs());

    expect(array_column($legacy, 'slug'))->toBe(['mesnevi', 'irfan', 'nutuklar', 'kelam-i-kadim']);

    foreach ($legacy as $position => $item) {
        $attributes = LegacyTalkSeries::toAttributes($item, $position);
        $roundTrip = LegacyTalkSeries::toLegacy($attributes);

        ksort($item);
        ksort($roundTrip);

        expect($roundTrip)->toBe($item)
            ->and($attributes['sort_order'])->toBe($position + 1);
    }

    $mesnevi = LegacyTalkSeries::toAttributes($legacy[0], 0);

    expect($mesnevi)->toMatchArray([
        'title' => 'Mesnevî-i Şerîf Sohbetleri',
        'summary' => 'Mesnevî’nin hikmet dolu beyitleriyle insanın kendi hakikatine yolculuğu.',
        'youtube_playlist_id' => 'PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht',
        'youtube_channel_url' => null,
        'spotify_url' => 'https://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL',
    ])->and(LegacyTalkSeries::toAttributes($legacy[2], 2)['spotify_url'])->toBeNull();
});

test('eski veride liste adresi kimliğe çevrilir; geçersiz liste ya da bağlantı aktarılmaz', function (): void {
    $base = ['slug' => 'deneme', 'title' => 'Deneme', 'text' => ['Bir.']];

    expect(LegacyTalkSeries::toAttributes([...$base, 'playlist' => 'https://youtu.be/x?list=PLdf2b279aOWQ'], 0)['youtube_playlist_id'])->toBe('PLdf2b279aOWQ')
        ->and(fn (): array => LegacyTalkSeries::toAttributes([...$base, 'playlist' => 'gecersiz'], 0))->toThrow(InvalidArgumentException::class, 'oynatma listesi')
        ->and(fn (): array => LegacyTalkSeries::toAttributes([...$base, 'spotify' => 'http://open.spotify.com/show/x'], 0))->toThrow(InvalidArgumentException::class, 'Spotify')
        ->and(fn (): array => LegacyTalkSeries::toAttributes(['title' => 'Slug yok'], 0))->toThrow(InvalidArgumentException::class)
        ->and(LegacyTalkSeries::fromDataJs('geçersiz'))->toBe([])
        ->and(LegacyTalkSeries::fromDataJs('window.TD = {"site": {}};'))->toBe([]);
});
