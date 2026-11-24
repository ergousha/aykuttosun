<?php

declare(strict_types=1);

namespace App\Domain\Pages;

/**
 * Panelden gelen (veya eski) dizi değerlerini tipli alanlara çeviren yardımcılar.
 */
final class FieldValues
{
    /**
     * @param  array<mixed>  $values
     */
    public static function text(array $values, string $key): string
    {
        $value = $values[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Dizgi listesi: boş öğeler atılır, sıra korunur. Filament'in basit tekrarlayıcısının durumu
     * ({uuid: metin} veya {uuid: {alan: metin}}) da kabul edilir.
     *
     * @param  array<mixed>  $values
     * @return list<string>
     */
    public static function lines(array $values, string $key): array
    {
        $items = $values[$key] ?? null;

        if (! is_array($items)) {
            return [];
        }

        $lines = [];

        foreach ($items as $item) {
            if (is_array($item) && count($item) === 1) {
                $item = reset($item);
            }

            if (is_scalar($item) && trim((string) $item) !== '') {
                $lines[] = trim((string) $item);
            }
        }

        return $lines;
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    public static function map(array $values, string $key): array
    {
        $value = $values[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * Arama metni: dolu parçalar satır satır.
     *
     * @param  list<string|list<string>>  $parts
     */
    public static function join(array $parts): string
    {
        $lines = [];

        foreach ($parts as $part) {
            foreach (is_array($part) ? $part : [$part] as $line) {
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }

        return implode("\n", $lines);
    }
}
