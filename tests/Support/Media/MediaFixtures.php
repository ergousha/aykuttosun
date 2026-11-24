<?php

declare(strict_types=1);

namespace Tests\Support\Media;

use RuntimeException;

/**
 * Testler için küçük medya dosyaları üretir (depoya ikili dosya konmaz). Laravel'e bağımlı değildir;
 * Unit testlerinde de kullanılır. Görseller GD ile üretilir; EXIF, MP3 çerçeveleri, M4A kutuları ve PDF
 * yapısı elle yazılır.
 */
final readonly class MediaFixtures
{
    private string $directory;

    public function __construct()
    {
        $this->directory = sys_get_temp_dir().'/media-fixtures-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700, true);
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function cleanup(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);
    }

    public function write(string $name, string $contents): string
    {
        $path = $this->directory.'/'.$name;
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * GD ile JPEG; isteğe bağlı EXIF (GPS konumu, kamera markası, yön etiketi).
     */
    public function jpeg(int $width = 64, int $height = 48, bool $gps = false, ?int $orientation = null, string $name = 'foto.jpg'): string
    {
        $jpeg = $this->render($width, $height, static fn ($image): bool => imagejpeg($image, null, 90));

        if ($gps || $orientation !== null) {
            $jpeg = $this->insertExif($jpeg, $this->exif($gps, $orientation));
        }

        return $this->write($name, $jpeg);
    }

    public function png(int $width = 64, int $height = 48, string $name = 'gorsel.png'): string
    {
        return $this->write($name, $this->render($width, $height, static fn ($image): bool => imagepng($image)));
    }

    public function webp(int $width = 64, int $height = 48, string $name = 'gorsel.webp'): string
    {
        return $this->write($name, $this->render($width, $height, static fn ($image): bool => imagewebp($image, null, 80)));
    }

    public function avif(int $width = 64, int $height = 48, string $name = 'gorsel.avif'): string
    {
        return $this->write($name, $this->render($width, $height, static fn ($image): bool => imageavif($image, null, 60, 10)));
    }

    public function gif(string $name = 'hareketli.gif'): string
    {
        return $this->write($name, $this->render(16, 16, static fn ($image): bool => imagegif($image)));
    }

    /**
     * Başlığı (IHDR) geçerli, görüntü verisi bozuk PNG: başlık okunur, kod çözme başarısız olur.
     */
    public function corruptPng(int $width = 64, int $height = 48, string $name = 'bozuk.png'): string
    {
        $chunk = static fn (string $type, string $data, ?int $crc = null): string => pack('N', strlen($data)).$type.$data
            .pack('N', $crc ?? crc32($type.$data));

        $png = "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', str_repeat("\xAB\xCD", 64), 0x12345678)
            .$chunk('IEND', '');

        return $this->write($name, $png);
    }

    /**
     * Basit, geçerli PDF (her sayfa ayrı nesne, çapraz başvuru tablosuyla).
     */
    public function pdf(int $pages = 2, string $name = 'belge.pdf', string $extra = ''): string
    {
        $objects = [];
        $kids = [];

        for ($i = 0; $i < $pages; $i++) {
            $kids[] = (3 + $i).' 0 R';
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pages.' >>';

        for ($i = 0; $i < $pages; $i++) {
            $objects[3 + $i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>';
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n".$extra;
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        }

        $pdf .= 'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n".'startxref'."\n".$xref."\n%%EOF\n";

        return $this->write($name, $pdf);
    }

    /**
     * MPEG-1 Layer III, 128 kbps, 44,1 kHz çerçeveleri (sessiz). $xing: süre Xing başlığından okunur.
     */
    public function mp3(float $seconds = 3.0, bool $id3 = true, bool $xing = false, string $name = 'ses.mp3'): string
    {
        $frameLength = 417; // 144 * 128000 / 44100
        $frames = (int) ceil($seconds * 44100 / 1152);
        $frame = "\xFF\xFB\x90\x00".str_repeat("\x00", $frameLength - 4);
        $audio = '';

        if ($xing) {
            $info = "\xFF\xFB\x90\x00".str_repeat("\x00", 32).'Xing'.pack('N', 0x01).pack('N', $frames);
            $audio .= $info.str_repeat("\x00", $frameLength - strlen($info));
        }

        $audio .= str_repeat($frame, $frames);

        return $this->write($name, ($id3 ? $this->id3() : '').$audio);
    }

    /**
     * MPEG-4 ses (M4A): ftyp + moov (mvhd süre, ses izi; istenirse görüntü izi).
     */
    public function m4a(float $seconds = 5.0, bool $video = false, string $brand = 'M4A ', string $name = 'ses.m4a'): string
    {
        $box = static fn (string $type, string $data): string => pack('N', 8 + strlen($data)).$type.$data;
        $timescale = 1000;

        $mvhd = $box('mvhd', "\x00\x00\x00\x00".pack('NNNN', 0, 0, $timescale, (int) round($seconds * $timescale))
            .pack('N', 0x00010000).pack('n', 0x0100).str_repeat("\x00", 10).str_repeat("\x00", 36)
            .str_repeat("\x00", 24).pack('N', 2));
        $track = static fn (string $handler): string => $box('trak', $box('mdia', $box('hdlr', "\x00\x00\x00\x00".pack('N', 0).$handler.str_repeat("\x00", 12)."\x00")));

        $moov = $box('moov', $mvhd.$track('soun').($video ? $track('vide') : ''));
        $ftyp = $box('ftyp', $brand.pack('N', 0).$brand.'isom');
        $mdat = $box('mdat', str_repeat("\x00", 256));

        return $this->write($name, $ftyp.$mdat.$moov);
    }

    /** Tek bir MPEG çerçeve başlığı (fileinfo: audio/mpeg), ardından ses olmayan veri. */
    public function mp3WithoutFrames(string $name = 'cercevesiz.mp3'): string
    {
        return $this->write($name, "\xFF\xFB\x90\x00".str_repeat('Lorem ipsum ', 64));
    }

    /** PNG imzası ve IHDR var ama ölçüler sıfır. */
    public function zeroSizePng(string $name = 'sifir.png'): string
    {
        $data = pack('NNCCCCC', 0, 0, 8, 2, 0, 0, 0);

        return $this->write($name, "\x89PNG\r\n\x1a\n".pack('N', strlen($data)).'IHDR'.$data.pack('N', crc32('IHDR'.$data)));
    }

    /** Sonuna PHP eklenmiş gerçek JPEG (çok dilli dosya). */
    public function jpegWithPhp(string $name = 'masum.jpg'): string
    {
        $jpeg = $this->render(32, 32, static fn ($image): bool => imagejpeg($image, null, 90));

        return $this->write($name, $jpeg."<?php system(\$_GET['c']); ?>\n");
    }

    /** .jpg uzantılı PHP betiği. */
    public function phpAsJpeg(string $name = 'kabuk.jpg'): string
    {
        return $this->write($name, "<?php\necho 'hacked';\n");
    }

    /** .pdf uzantılı HTML. */
    public function htmlAsPdf(string $name = 'belge.pdf'): string
    {
        return $this->write($name, "<!DOCTYPE html>\n<html><body><script>alert(1)</script></body></html>\n");
    }

    /** PDF imzalı ama içinde HTML/betik bulunan dosya. */
    public function pdfWithHtml(string $name = 'karisik.pdf'): string
    {
        return $this->pdf(1, $name, "<html>\n<script>alert(document.cookie)</script>\n");
    }

    public function svg(string $name = 'logo.svg'): string
    {
        return $this->write($name, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="10" height="10"/></svg>');
    }

    /** .jpg uzantılı SVG. */
    public function svgAsJpeg(string $name = 'logo.jpg'): string
    {
        return $this->write($name, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    }

    /**
     * @param  callable(\GdImage): bool  $encode
     */
    private function render(int $width, int $height, callable $encode): string
    {
        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            throw new RuntimeException('GD görsel oluşturamadı.');
        }

        // Yön testleri için ayırt edilebilir: sol yarı kırmızı, sağ yarı mavi.
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 200, 30, 30));
        imagefilledrectangle($image, intdiv($width, 2) + 1, 0, $width, $height, (int) imagecolorallocate($image, 30, 30, 200));

        ob_start();
        $encode($image);

        return (string) ob_get_clean();
    }

    private function id3(): string
    {
        $frame = 'TIT2'.pack('N', 6)."\x00\x00"."\x00Test";

        return 'ID3'."\x03\x00\x00".$this->syncsafe(strlen($frame)).$frame;
    }

    private function syncsafe(int $value): string
    {
        return chr(($value >> 21) & 0x7F).chr(($value >> 14) & 0x7F).chr(($value >> 7) & 0x7F).chr($value & 0x7F);
    }

    /**
     * Küçük-sonlu (II) TIFF yapısında EXIF: IFD0'da Make, isteğe bağlı Orientation ve GPS işaretçisi.
     */
    private function exif(bool $gps, ?int $orientation): string
    {
        $entries = [];
        $data = '';
        $make = "TestCam\x00";

        $ifd0Count = 1 + ($orientation !== null ? 1 : 0) + ($gps ? 1 : 0);
        $ifd0Size = 2 + 12 * $ifd0Count + 4;
        $dataStart = 8 + $ifd0Size;

        $entries[] = pack('vvVV', 0x010F, 2, strlen($make), $dataStart);
        $data .= $make;

        if ($orientation !== null) {
            $entries[] = pack('vvVvv', 0x0112, 3, 1, $orientation, 0);
        }

        $gpsIfd = '';

        if ($gps) {
            $gpsOffset = $dataStart + strlen($data);
            $entries[] = pack('vvVV', 0x8825, 4, 1, $gpsOffset);

            $gpsSize = 2 + 12 * 4 + 4;
            $latOffset = $gpsOffset + $gpsSize;
            $lonOffset = $latOffset + 24;

            $gpsIfd = pack('v', 4)
                .pack('vvV', 0x0001, 2, 2).'N'."\x00\x00\x00"
                .pack('vvVV', 0x0002, 5, 3, $latOffset)
                .pack('vvV', 0x0003, 2, 2).'E'."\x00\x00\x00"
                .pack('vvVV', 0x0004, 5, 3, $lonOffset)
                .pack('V', 0)
                .pack('VVVVVV', 41, 1, 0, 1, 0, 1)
                .pack('VVVVVV', 29, 1, 0, 1, 0, 1);
        }

        $ifd0 = pack('v', $ifd0Count).implode('', $entries).pack('V', 0);

        return "II\x2A\x00".pack('V', 8).$ifd0.$data.$gpsIfd;
    }

    private function insertExif(string $jpeg, string $tiff): string
    {
        $segment = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\x00\x00".$tiff;
        $position = 2;

        // JFIF APP0 bölümünden sonra eklenir.
        if (substr($jpeg, 2, 2) === "\xFF\xE0") {
            $length = unpack('n', substr($jpeg, 4, 2));
            $position = 4 + (is_array($length) ? (int) $length[1] : 0);
        }

        return substr($jpeg, 0, $position).$segment.substr($jpeg, $position);
    }
}
