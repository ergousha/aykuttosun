<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * İzin listesinde olmayan bir adrese giden HTTP isteği engellendi (TG-SEC-16).
 */
final class OutboundRequestBlocked extends RuntimeException
{
    public static function for(string $url): self
    {
        return new self(sprintf('Dış HTTP isteği engellendi: %s izinli adresler arasında değil (config/services.php outbound_allowlist).', $url));
    }
}
