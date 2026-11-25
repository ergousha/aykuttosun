<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

/**
 * "Bağlantıyı sına" sonucu (Site › WhatsApp Ayarları).
 */
final readonly class ConnectionCheck
{
    private function __construct(
        public bool $ok,
        public string $message,
        public ?string $displayPhoneNumber = null,
        public ?string $verifiedName = null,
        public ?string $qualityRating = null,
    ) {}

    public static function succeeded(?string $phone, ?string $name, ?string $quality): self
    {
        $parts = array_filter([$name, $phone, $quality === null ? null : 'kalite: '.$quality]);

        return new self(true, 'Bağlantı başarılı'.($parts === [] ? '.' : ': '.implode(' · ', $parts)), $phone, $name, $quality);
    }

    public static function failed(string $message): self
    {
        return new self(false, $message);
    }
}
