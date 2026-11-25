<?php

declare(strict_types=1);

namespace App\Support\Backups;

use RuntimeException;

/**
 * Sonuna eklenerek büyüyen POSIX ustar arşivi (saf PHP; exec/ZipArchive gerekmez; docs/kararlar.md K-D3-04).
 *
 * - Dosyalar parça parça (stream_copy_to_stream) kopyalanır: bellek kullanımı dosya boyutundan bağımsızdır.
 * - Arşiv her kayıttan sonra geçerli bir ara hâldedir; yarıda kalan yazma, son tam kaydın bayt konumuna kesilerek
 *   (truncate) sürdürülür. Böylece yedek dakikalık zamanlayıcı adımlarına bölünebilir.
 * - 100 karakterden uzun adlar ustar "prefix" alanıyla, sığmazsa GNU uzun ad kaydıyla yazılır.
 */
final class TarWriter
{
    public const int BLOCK = 512;

    /** @var resource */
    private $handle;

    private function __construct(string $path, private int $size)
    {
        $handle = fopen($path, 'c+b');

        if ($handle === false) {
            throw new RuntimeException('Arşiv dosyası açılamadı: '.basename($path));
        }

        $this->handle = $handle;

        // Son tam kayıttan sonrası (yarıda kalmış yazma) atılır.
        $this->size = max(0, $this->size);
        ftruncate($this->handle, max(0, $this->size));
        fseek($this->handle, $this->size);
    }

    /**
     * Arşivi verilen bayt konumundan sürdürür (yeni arşiv için 0).
     */
    public static function resume(string $path, int $size): self
    {
        return new self($path, max(0, $size));
    }

    public function size(): int
    {
        return $this->size;
    }

    public function addFile(string $name, string $source, ?int $mtime = null): void
    {
        $input = fopen($source, 'rb');

        if ($input === false) {
            throw new RuntimeException('Dosya okunamadı: '.$name);
        }

        try {
            $length = fstat($input)['size'] ?? 0;
            $this->writeHeader($name, $length, $mtime ?? (int) (filemtime($source) ?: time()));
            $copied = stream_copy_to_stream($input, $this->handle);

            if ($copied !== $length) {
                throw new RuntimeException('Dosya arşive eksik kopyalandı: '.$name);
            }

            $this->pad($length);
        } finally {
            fclose($input);
        }

        $this->commit();
    }

    public function addString(string $name, string $contents, ?int $mtime = null): void
    {
        $this->writeHeader($name, strlen($contents), $mtime ?? time());
        $this->write($contents);
        $this->pad(strlen($contents));
        $this->commit();
    }

    /**
     * Arşiv sonu (iki boş blok) yazılır ve dosya kapanır.
     */
    public function finish(): void
    {
        $this->write(str_repeat("\0", self::BLOCK * 2));
        $this->commit();
        $this->close();
    }

    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    private function writeHeader(string $name, int $size, int $mtime): void
    {
        $name = ltrim(str_replace('\\', '/', $name), '/');
        [$prefix, $short] = $this->split($name);

        if ($short === null) {
            // GNU uzun ad: "././@LongLink" kaydı, ardından kısaltılmış adla asıl başlık.
            $this->write($this->header('././@LongLink', strlen($name) + 1, 0, 'L', ''));
            $this->write($name."\0");
            $this->pad(strlen($name) + 1);
            $prefix = '';
            $short = substr($name, 0, 100);
        }

        $this->write($this->header($short, $size, $mtime, '0', $prefix));
    }

    private function header(string $name, int $size, int $mtime, string $type, string $prefix): string
    {
        $header = str_pad($name, 100, "\0")
            .$this->octal(0o644, 8)
            .$this->octal(0, 8)
            .$this->octal(0, 8)
            .$this->octal($size, 12)
            .$this->octal(max(0, $mtime), 12)
            .str_repeat(' ', 8)
            .$type
            .str_repeat("\0", 100)
            ."ustar\0".'00'
            .str_pad('', 32, "\0")
            .str_pad('', 32, "\0")
            .$this->octal(0, 8)
            .$this->octal(0, 8)
            .str_pad($prefix, 155, "\0")
            .str_repeat("\0", 12);

        $checksum = array_sum(array_map(ord(...), str_split($header)));

        return substr_replace($header, sprintf('%06o', $checksum)."\0 ", 148, 8);
    }

    private function octal(int $value, int $length): string
    {
        $digits = $length - 1;
        $octal = sprintf('%0'.$digits.'o', $value);

        if (strlen($octal) > $digits) {
            throw new RuntimeException('Dosya arşiv biçimi için çok büyük.');
        }

        return $octal."\0";
    }

    /**
     * @return array{0: string, 1: string|null} [prefix, ad]; ad null ise uzun ad kaydı gerekir
     */
    private function split(string $name): array
    {
        if (strlen($name) <= 100) {
            return ['', $name];
        }

        $position = strrpos(substr($name, 0, 156), '/');

        while ($position !== false && $position > 0) {
            $prefix = substr($name, 0, $position);
            $short = substr($name, $position + 1);

            if (strlen($prefix) <= 155 && strlen($short) <= 100 && $short !== '') {
                return [$prefix, $short];
            }

            $position = strrpos(substr($name, 0, $position), '/');
        }

        return ['', null];
    }

    private function pad(int $length): void
    {
        $remainder = $length % self::BLOCK;

        if ($remainder !== 0) {
            $this->write(str_repeat("\0", self::BLOCK - $remainder));
        }
    }

    private function write(string $bytes): void
    {
        if ($bytes === '') {
            return;
        }

        if (fwrite($this->handle, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Arşive yazılamadı (disk dolu olabilir).');
        }
    }

    private function commit(): void
    {
        fflush($this->handle);
        $position = ftell($this->handle);
        $this->size = $position === false ? $this->size : $position;
    }
}
