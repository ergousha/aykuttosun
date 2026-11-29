<?php

declare(strict_types=1);

namespace App\Support\Logging;

use App\Domain\Events\PhoneMasker;
use Monolog\Formatter\FormatterInterface;
use Monolog\LogRecord;

/**
 * Kanalın biçimleyicisini sarar ve biçimlenmiş çıktıdaki telefon numaralarını maskeler (TG-SEC-13). Çıktı
 * düzeyinde çalıştığı için ileti, bağlam, ek alanlar ve istisna iletileri / yığın izleri (ör. benzersiz indeks
 * ihlalinin SQL bağları) hep kapsanır.
 */
final readonly class PhoneMaskingFormatter implements FormatterInterface
{
    public function __construct(private FormatterInterface $inner) {}

    public function inner(): FormatterInterface
    {
        return $this->inner;
    }

    public function format(LogRecord $record): mixed
    {
        return self::mask($this->inner->format($record));
    }

    /**
     * @param  array<LogRecord>  $records
     */
    public function formatBatch(array $records): mixed
    {
        return self::mask($this->inner->formatBatch($records));
    }

    private static function mask(mixed $value): mixed
    {
        if (is_string($value)) {
            return PhoneMasker::maskText($value);
        }

        if (is_array($value)) {
            return array_map(self::mask(...), $value);
        }

        return $value;
    }
}
