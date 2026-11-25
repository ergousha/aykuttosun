<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Aktarım raporunun bir satırı (TG-DB-12): bir türün kaynak ve hedef sayıları, yapılan işler, biçim denetimi.
 *
 * Başarı: kaynak = hedef ve hata yok. Uyarılar (panelde düzenlendiği için dokunulmayan kayıt, kaynakta tekrar eden
 * öğe …) başarıyı bozmaz ama raporda görünür.
 */
final class TypeResult
{
    public int $source = 0;

    public int $target = 0;

    public int $created = 0;

    public int $updated = 0;

    public int $unchanged = 0;

    public int $skipped = 0;

    /** Biçim denetiminden geçen öğe sayısı. */
    public int $formatChecked = 0;

    /** @var list<string> */
    public array $failures = [];

    /** @var list<string> */
    public array $warnings = [];

    public function __construct(public readonly LegacyType $type) {}

    public function fail(string $message): void
    {
        if (! in_array($message, $this->failures, true)) {
            $this->failures[] = $message;
        }
    }

    /**
     * Aynı uyarı (ör. aktarımda ve denetimde) bir kez yazılır.
     */
    public function warn(string $message): void
    {
        if (! in_array($message, $this->warnings, true)) {
            $this->warnings[] = $message;
        }
    }

    public function ok(): bool
    {
        return $this->source === $this->target && $this->failures === [];
    }

    public function countsMatch(): bool
    {
        return $this->source === $this->target;
    }
}
