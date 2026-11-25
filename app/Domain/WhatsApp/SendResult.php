<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Bir şablon gönderiminin sonucu: Meta kabul etti (wamid) veya hata.
 */
final readonly class SendResult
{
    private function __construct(
        public ?string $wamid,
        public ?GraphError $error,
    ) {}

    public static function accepted(string $wamid): self
    {
        return new self($wamid, null);
    }

    public static function failed(GraphError $error): self
    {
        return new self(null, $error);
    }

    public function isAccepted(): bool
    {
        return $this->wamid !== null;
    }
}
