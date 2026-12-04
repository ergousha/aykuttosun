<?php

declare(strict_types=1);

namespace App\Support\Events;

/**
 * RegistrationTransfer sonucu: panel bildirimi için sayılar (#65; yedek liste kaldırılmıştır).
 * Kişisel veri içermez.
 */
final readonly class TransferSummary
{
    /**
     * @param  list<int>  $createdIds  hedef etkinlikte açılan başvuruların kimlikleri
     */
    public function __construct(
        public array $createdIds = [],
        public int $approved = 0,
        public int $duplicates = 0,
        public int $blocked = 0,
        public int $skipped = 0,
    ) {}

    public function created(): int
    {
        return count($this->createdIds);
    }

    public function message(): string
    {
        $parts = [$this->created().' kişi aktarıldı'];

        if ($this->approved > 0) {
            $parts[] = $this->approved.' kişi onaylandı';
        }

        if ($this->duplicates > 0) {
            $parts[] = $this->duplicates.' kişi bu etkinliğe zaten başvurmuştu';
        }

        if ($this->blocked > 0) {
            $parts[] = $this->blocked.' engelli veya pasif üye atlandı';
        }

        if ($this->skipped > 0) {
            $parts[] = $this->skipped.' kayıt atlandı (anonimleştirilmiş, e-postasız veya aynı etkinlik)';
        }

        return implode(' · ', $parts).'.';
    }
}
