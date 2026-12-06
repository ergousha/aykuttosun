<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Katılım erişimi yönetici tarafından iptal edildiğinde (409 Conflict) fırlatılır (#66, #75).
 */
final class JoinPassConflictException extends RuntimeException
{
    public static function revoked(): self
    {
        return new self('Bu etkinlik için oda erişiminiz iptal edilmiştir.');
    }
}
