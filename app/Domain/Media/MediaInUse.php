<?php

declare(strict_types=1);

namespace App\Domain\Media;

use RuntimeException;

/**
 * Kullanımdaki medya silinmek istendi. Mesaj Türkçedir ve kullanıcıya gösterilir.
 */
final class MediaInUse extends RuntimeException
{
    public static function make(string $name, int $usages): self
    {
        return new self(sprintf(
            '"%s" %d içerikte kullanılıyor; silmeden önce bu içeriklerden kaldırın.',
            $name,
            $usages,
        ));
    }
}
