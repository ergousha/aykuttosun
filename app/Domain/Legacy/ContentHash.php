<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use BackedEnum;
use DateTimeInterface;
use DateTimeZone;
use JsonSerializable;
use Stringable;
use UnitEnum;

/**
 * Aktarılan alanların özeti (SHA-256). Aktarımın tekrarında "kayıt panelde değişti mi?" sorusunun cevabı: kayıt
 * aktarıldığında alanlarının özeti saklanır; sonraki çalıştırmada aynı alanların özeti farklıysa kayda panelden
 * dokunulmuştur ve --force olmadan üzerine yazılmaz (docs/kararlar.md K-D4-03).
 *
 * Değerler kanonik biçime getirilir: tarih → UTC ISO 8601, enum → değeri, ilişkisel dizi → anahtar sırasıyla,
 * liste → sırası korunarak, tam sayı gibi yazılmış ondalık değil; böylece aynı veri her zaman aynı özeti verir.
 */
final class ContentHash
{
    /**
     * @param  array<array-key, mixed>  $values
     */
    public static function of(array $values): string
    {
        return hash('sha256', (string) json_encode(self::canonical($values), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
    }

    public static function canonical(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => self::date($value),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof JsonSerializable => self::canonical($value->jsonSerialize()),
            $value instanceof Stringable => (string) $value,
            is_array($value) => self::array($value),
            is_object($value) => self::canonical(get_object_vars($value)),
            default => $value,
        };
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function array(array $value): array
    {
        $result = array_map(self::canonical(...), $value);

        if (! array_is_list($result)) {
            ksort($result, SORT_STRING);
        }

        return $result;
    }

    private static function date(DateTimeInterface $value): string
    {
        $utc = \DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));

        return $utc->format('Y-m-d\TH:i:s\Z');
    }
}
