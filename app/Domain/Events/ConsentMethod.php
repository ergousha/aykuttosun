<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasLabel;

/**
 * Açık rızanın nasıl alındığı (TG-SEC-14). Her iki yolda da onay metninin sürümü ve zaman damgası saklanır.
 */
enum ConsentMethod: string implements HasLabel
{
    /** Ziyaretçi başvuru formundaki onay kutusunu işaretledi. */
    case Form = 'form';

    /** Editör, telefonla veya yüz yüze ulaşan kişinin aynı metne onay verdiğini beyan etti (elle kayıt). */
    case Attested = 'attested';

    public function getLabel(): string
    {
        return match ($this) {
            self::Form => 'Başvuru formundaki onay kutusu',
            self::Attested => 'Editör beyanı (telefon / yüz yüze)',
        };
    }
}
