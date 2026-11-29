<?php

declare(strict_types=1);

namespace App\Domain\Events;

use InvalidArgumentException;

/**
 * Ayrıştırılamayan, geçersiz veya (cep telefonu istenirken) cep telefonu olmayan numara. İleti Türkçedir ve
 * ziyaretçiye gösterilir; girilen numarayı İÇERMEZ (günlüğe düşerse bile numara sızmasın, TG-SEC-13).
 */
final class InvalidPhoneNumber extends InvalidArgumentException
{
    public const string MOBILE_MESSAGE = 'Lütfen geçerli bir cep telefonu numarası girin.';

    public const string ANY_MESSAGE = 'Lütfen geçerli bir telefon numarası girin.';

    public static function forMobile(): self
    {
        return new self(self::MOBILE_MESSAGE);
    }

    public static function forAny(): self
    {
        return new self(self::ANY_MESSAGE);
    }
}
