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
     */
    public function __construct(
        public int $line,
        public string $text,
        public array $existing = [],
        public ?int $duplicateOfLine = null,
    ) {}

    public function isDuplicate(): bool
    {
        return $this->existing !== [] || $this->duplicateOfLine !== null;
    }

    /**
     * Önizlemede gösterilen uyarı ("Havuzda %95 benzer: #12 …", "3. satırın tekrarı").
     */
    public function warning(): ?string
    {
        $parts = [];

        if ($this->duplicateOfLine !== null) {
            $parts[] = $this->duplicateOfLine.'. satırın tekrarı';
        }

        foreach ($this->existing as $match) {
            $parts[] = ($match->exact ? 'Aynısı var' : '%'.$match->percent().' benzer').': #'.$match->id;
        }

        return $parts === [] ? null : implode('; ', $parts);
    }
}
