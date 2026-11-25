<?php

declare(strict_types=1);

namespace App\Domain\Events;

use DomainException;

/**
 * İzin verilmeyen başvuru durumu geçişi. İleti Türkçedir ve panelde alanın altında gösterilebilir.
 */
final class InvalidRegistrationTransition extends DomainException
{
    public static function between(RegistrationStatus $from, RegistrationStatus $to): self
    {
        return new self(sprintf('“%s” durumundaki başvuru “%s” durumuna alınamaz.', $from->getLabel(), $to->getLabel()));
    }
}
