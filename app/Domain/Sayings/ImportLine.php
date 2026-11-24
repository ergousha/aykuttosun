<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

/**
 * Toplu içe aktarma önizlemesinin bir satırı: metin, kaynak satır numarası ve mükerrer bulguları.
 */
final readonly class ImportLine
{
    /**
     * @param  list<SimilarSaying>  $existing  havuzdaki benzer sözler
     * @param  string|null  $duplicateOf  aynı içe aktarmada tekrarladığı önceki satırın adı ("3. satır", "CSV 2. satır")
     * @param  string|null  $source  satırın kaynağı (yapıştırılan metin için null, CSV için "CSV")
     */
    public function __construct(
        public int $line,
        public string $text,
        public array $existing = [],
        public ?string $duplicateOf = null,
        public ?string $source = null,
    ) {}

    public function isDuplicate(): bool
    {
        return $this->existing !== [] || $this->duplicateOf !== null;
    }

    /**
     * "3. satır" veya "CSV 3. satır".
     */
    public function label(): string
    {
        return ($this->source === null ? '' : $this->source.' ').$this->line.'. satır';
    }

    /**
     * Önizlemede gösterilen uyarı ("Havuzda %95 benzer: #12 …", "3. satırın tekrarı", "CSV 2. satırın tekrarı").
     */
    public function warning(): ?string
    {
        $parts = [];

        if ($this->duplicateOf !== null) {
            $parts[] = $this->duplicateOf.'ın tekrarı';
        }

        foreach ($this->existing as $match) {
            $parts[] = ($match->exact ? 'Aynısı var' : '%'.$match->percent().' benzer').': #'.$match->id;
        }

        return $parts === [] ? null : implode('; ', $parts);
    }
}
