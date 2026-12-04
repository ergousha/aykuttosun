<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Etkinlik/pencere/başvuru/Zoom hazır olmama nedeniyle oturum başlatılamadığında fırlatılır (#66).
 */
final class JoinPassUnavailableException extends RuntimeException
{
    public function __construct(string $message, public readonly int $statusCode = 422)
    {
        parent::__construct($message);
    }
}
