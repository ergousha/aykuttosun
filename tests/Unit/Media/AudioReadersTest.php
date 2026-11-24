<?php

declare(strict_types=1);

use App\Domain\Media\AudioInfo;
use App\Domain\Media\Mp3Reader;
use App\Domain\Media\Mp4AudioReader;
use Tests\Support\Media\MediaFixtures;

beforeEach(function (): void {
    $this->fixtures = new MediaFixtures;
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

test('MP3 süresi sabit bit hızından hesaplanır; ID3v2 etiketi atlanır', function (): void {
    $info = Mp3Reader::read($this->fixtures->mp3(seconds: 3.0));

    expect($info)->toBeInstanceOf(AudioInfo::class)
        ->and($info?->seconds())->toBe(3)
        ->and($info?->hasVideo)->toBeFalse();

    expect(Mp3Reader::read($this->fixtures->mp3(seconds: 2.0, id3: false, name: 'etiketsiz.mp3'))?->seconds())->toBe(2);
})->group('TG-APP-19');

test('MP3 süresi Xing başlığındaki çerçeve sayısından okunur', function (): void {
    $info = Mp3Reader::read($this->fixtures->mp3(seconds: 7.0, xing: true));

    expect($info?->duration)->toEqualWithDelta(7.0, 0.05);
})->group('TG-APP-19');

test('MP3 çerçevesi olmayan dosya MP3 sayılmaz', function (string $contents): void {
    expect(Mp3Reader::read($this->fixtures->write('sahte.mp3', $contents)))->toBeNull();
})->with([
    'yalnızca ID3 etiketi' => "ID3\x03\x00\x00\x00\x00\x00\x00<?php echo 1; ?>",
    'tek sahte senkron' => "\xFF\xFB\x90\x00".str_repeat('A', 100),
    'boş' => '',
]);

test('olmayan dosya okunamaz', function (): void {
    expect(Mp3Reader::read('/yok/ses.mp3'))->toBeNull()
        ->and(Mp4AudioReader::read('/yok/ses.m4a'))->toBeNull();
});

test('M4A süresi mvhd kutusundan, iz türleri hdlr kutusundan okunur', function (): void {
    $audio = Mp4AudioReader::read($this->fixtures->m4a(seconds: 12.5));
    $video = Mp4AudioReader::read($this->fixtures->m4a(seconds: 4.0, video: true, name: 'video.m4a'));

    expect($audio?->duration)->toBe(12.5)
        ->and($audio?->seconds())->toBe(13)
        ->and($audio?->hasAudio)->toBeTrue()
        ->and($audio?->hasVideo)->toBeFalse()
        ->and($video?->hasVideo)->toBeTrue();
})->group('TG-APP-19');

test('M4A: ftyp ile başlamayan veya moov içermeyen dosya okunmaz', function (): void {
    $noFtyp = $this->fixtures->write('a.m4a', pack('N', 16).'free'.str_repeat("\x00", 8));
    $noMoov = $this->fixtures->write('b.m4a', pack('N', 16).'ftypM4A '.pack('N', 0));
    $broken = $this->fixtures->write('c.m4a', pack('N', 16).'ftypM4A '.pack('N', 0).pack('N', 4000).'moov');

    expect(Mp4AudioReader::read($noFtyp))->toBeNull()
        ->and(Mp4AudioReader::read($noMoov))->toBeNull()
        ->and(Mp4AudioReader::read($broken))->toBeNull();
});

test('M4A: 64 bit kutu boyutu ve sürüm 1 mvhd desteklenir', function (): void {
    $box = static fn (string $type, string $data): string => pack('N', 8 + strlen($data)).$type.$data;
    $mvhd = $box('mvhd', "\x01\x00\x00\x00".pack('J', 0).pack('J', 0).pack('N', 600).pack('J', 600 * 90).str_repeat("\x00", 80));
    $hdlr = $box('hdlr', "\x00\x00\x00\x00".pack('N', 0).'soun'.str_repeat("\x00", 13));
    $moovBody = $mvhd.$box('trak', $box('mdia', $hdlr));
    $moov = pack('N', 1).'moov'.pack('J', 16 + strlen($moovBody)).$moovBody;
    $file = $this->fixtures->write('genis.m4a', $box('ftyp', 'M4A '.pack('N', 0)).$moov);

    expect(Mp4AudioReader::read($file)?->duration)->toBe(90.0);
});

test('MP3: MPEG-2 mono, Layer I, VBRI başlığı, ID3v1 ve altbilgili ID3v2 desteklenir', function (): void {
    // MPEG-2 Layer III, 64 kbps, 22,05 kHz, mono: çerçeve 208 bayt, 1 sn ≈ 38,3 çerçeve.
    $mpeg2 = "\xFF\xF3\x80\xC0".str_repeat("\x00", 204);
    $mpeg2File = $this->fixtures->write('mpeg2.mp3', str_repeat($mpeg2, 100).'TAG'.str_repeat("\x00", 125));

    // MPEG-1 Layer I, 32 kbps, 44,1 kHz: çerçeve 32 bayt.
    $layer1 = "\xFF\xFF\x10\x00".str_repeat("\x00", 28);
    $layer1File = $this->fixtures->write('layer1.mp3', str_repeat($layer1, 200));

    // VBRI başlığı (çerçeve başından 36 bayt sonra), 383 çerçeve × 1152 / 44100 ≈ 10 sn.
    $vbri = "\xFF\xFB\x90\x00".str_repeat("\x00", 32).'VBRI'.str_repeat("\x00", 10).pack('N', 383);
    $vbriFile = $this->fixtures->write('vbri.mp3', $vbri.str_repeat("\x00", 417 - strlen($vbri)).str_repeat("\xFF\xFB\x90\x00".str_repeat("\x00", 413), 5));

    // Çerçeve sayısı bayrağı olmayan Xing başlığı: sabit bit hızına düşülür.
    $xingNoFrames = "\xFF\xFB\x90\x00".str_repeat("\x00", 32).'Info'.pack('N', 0);
    $frame = "\xFF\xFB\x90\x00".str_repeat("\x00", 413);
    $xingFile = $this->fixtures->write('xing.mp3', $xingNoFrames.str_repeat("\x00", 417 - strlen($xingNoFrames)).str_repeat($frame, 76));

    // Altbilgi bayraklı ID3v2.4 ve ardından ikinci bir ID3 etiketi.
    $tag = "ID3\x04\x00\x10\x00\x00\x00\x04".'ABCD'.str_repeat("\x00", 10)."ID3\x03\x00\x00\x00\x00\x00\x00";
    $footerFile = $this->fixtures->write('footer.mp3', $tag.str_repeat($frame, 106));

    expect(Mp3Reader::read($mpeg2File)?->duration)->toEqualWithDelta(100 * 208 * 8 / 64000, 0.01)
        ->and(Mp3Reader::read($layer1File)?->duration)->toEqualWithDelta(200 * 32 * 8 / 32000, 0.01)
        ->and(Mp3Reader::read($vbriFile)?->seconds())->toBe(10)
        ->and(Mp3Reader::read($xingFile)?->seconds())->toBe(2)
        ->and(Mp3Reader::read($footerFile)?->seconds())->toBe(3);
})->group('TG-APP-19');
